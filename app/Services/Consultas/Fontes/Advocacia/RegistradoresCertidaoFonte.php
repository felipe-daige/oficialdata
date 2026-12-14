<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Models\ProvedorPedidoRepresado;
use App\Services\Admin\ComercialParametroService;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use App\Services\Consultas\Cartorio\ExpedienteCartorio;
use App\Services\Consultas\Cartorio\PrazoTabelaRiDigital;
use App\Services\Consultas\Cartorio\PrecoDocumentoCartorio;
use App\Services\Consultas\Cartorio\RegistroPedidosCartorio;
use App\Services\Consultas\Contracts\FonteBloqueioReembolsavel;
use App\Services\Consultas\Contracts\FonteComDiagnostico;
use App\Services\Consultas\Contracts\FonteContextoPedido;
use App\Services\Consultas\Contracts\FonteDocumentoEntrega;
use App\Services\Consultas\Contracts\FonteDuasEtapas;
use App\Services\Consultas\Contracts\FonteEntregaEmHorasUteis;
use App\Services\Consultas\Contracts\FonteEtapa2FalhaTransitoria;
use App\Services\Consultas\Contracts\FonteEtapa2Processando;
use App\Services\Consultas\Contracts\FonteExigeCodigoNoPdf;
use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Contracts\FontePrecoDinamico;
use App\Services\Consultas\Contracts\FonteProvedorComFila;
use App\Services\Consultas\Contracts\FonteRecusaDefinitiva;
use App\Services\Consultas\Contracts\FonteVendaBloqueada;
use App\Services\Consultas\Fontes\Concerns\CredencialRegistradores;
use App\Services\Consultas\Fontes\Concerns\FalhaTransitoriaEtapa2;
use App\Services\Consultas\Fontes\FonteDadosInfoSimples;
use Carbon\CarbonImmutable;

/**
 * Certidão de inteiro teor de matrícula no RI Digital do ONR — o mesmo conteúdo da visualização,
 * mas **com fé pública**: documento assinado digitalmente pelo cartório, oponível a terceiros.
 *
 * Contrato: docs/provedores/infosimples/registradores-certid.md (autoridade, medido em produção 2026-08-12 no
 * pedido `P26080439871D`). Irmã mais velha: {@see RegistradoresMatriculaFonte}.
 *
 * O que a distingue da visualização, e por que não é "trocar o slug":
 *
 * 1. **`tipo_certidao` é TEXTO SEM ACENTO**, não o inteiro do `<option value>` do portal. Inteiro
 *    teor é literalmente `Matricula - Inteiro Teor`. Mandar a grafia acentuada da tela é `608`
 *    faturado. Enumerado pela própria API.
 * 2. **Não existe `finalidade`.** O `matric/pedido` exige a declaração jurídica 1/2/3; aqui o
 *    parâmetro não existe. Mandar por analogia é `606` faturado.
 * 3. **É assíncrona: ~4 h úteis.** A visualização responde na hora. Aqui o `certid/download`
 *    devolve `612` durante toda a fila do cartório — ver {@see etapa2AindaProcessando()}, que é a
 *    regra mais cara de errar desta classe.
 * 4. **Emolumento 3,3× maior:** R$ 76,98 medido em Taquaritinga 1º RI, contra R$ 23,08 da
 *    visualização. Cada erro custa proporcionalmente mais.
 * 5. **Não há rota de reconciliação.** `matric/lista` NÃO cobre `certid/*` (medido com um pedido
 *    vigente), e `certid/download` exige `numero_pedido`. Perder o protocolo é perder o documento
 *    e o emolumento — só se recupera com login humano no portal.
 *
 * ⚠️ **Ainda não alimenta `certidoes` nem o alerta de vencimento.** A VALIDADE do documento não foi
 * medida: ela está na camada de imagem do PDF e sai só por OCR ou resposta jurídica. Entrar no
 * alerta com prazo chutado avisaria o cliente na data errada sobre um documento de fé pública.
 * Enquanto isso, esta é fonte de DADO que entrega o PDF — igual à irmã.
 */
class RegistradoresCertidaoFonte extends FonteDadosInfoSimples implements FonteBloqueioReembolsavel, FonteComDiagnostico, FonteContextoPedido, FonteDocumentoEntrega, FonteDuasEtapas, FonteEntregaEmHorasUteis, FonteEtapa2FalhaTransitoria, FonteEtapa2Processando, FonteExigeCodigoNoPdf, FonteNaoIdempotente, FontePrecoDinamico, FonteProvedorComFila, FonteRecusaDefinitiva, FonteVendaBloqueada
{
    use CredencialRegistradores;
    use FalhaTransitoriaEtapa2;

    /**
     * 🔴 Grafia EXATA aceita pela API — sem acento, hífen cercado de espaço. Enumerada pelo `608`
     * de 2026-08-12 ("Apenas os tipos de certidão Matricula - Inteiro Teor, Transcricao, ...").
     * Não derivar do rótulo do portal, que vem acentuado.
     */
    public const TIPO_INTEIRO_TEOR = 'Matricula - Inteiro Teor';

    /**
     * O documento traz, NA CAMADA DE TEXTO, o link do validador de assinatura do ONR — único dado
     * estruturado que sai do PDF sem OCR. Formato medido: 4 grupos de 5 caracteres.
     * Ex.: `https://assinador-web.onr.org.br/docs/JEYHQ-AM7UC-JC75G-9VYYL`.
     */
    public const REGEX_VALIDADOR = '~assinador-web\.onr\.org\.br/docs/([A-Z0-9]{4,6}(?:-[A-Z0-9]{4,6}){2,4})~i';

    public function chave(): string
    {
        return 'registradores_certidao';
    }

    public function slug(): string
    {
        return 'registradores/certid/pedido';
    }

    /** O alvo é o imóvel, mas quem pede é uma pessoa — some do catálogo de PF se restringir. */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * Preço-teto de catálogo, para onde o motor precisa de número SEM saber o cartório. Acima do
     * típico de propósito: o motor debita por ele e o card mostra o cotado — teto baixo tira a
     * diferença do nosso bolso, e ato registral não estorna.
     */
    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.registradores_certidao', 130.00);
    }

    /**
     * Preço real: emolumento cotado NAQUELE cartório + margem. `null` = não deu para cotar, e aí a
     * fonte fica indisponível em vez de protocolar por um número que ninguém conferiu.
     *
     * A cotação vem da `ConsultaTaxas`, página pública do portal — e em 2026-08-12 ela bateu **ao
     * centavo** com o cobrado (R$ 76,98), diferente da visualização, onde tabela e cobrança
     * divergiram. Por isso aqui o cotado é confiável o suficiente para fechar venda.
     */
    public function precoPara(array $alvo): ?float
    {
        // Serventia indefinida: nem cotar. Sem esta linha a cotação sairia para a rede com
        // `cartorio = 0` — chamada a terceiro por um pedido que já está recusado.
        if ($this->recusaDefinitiva($alvo) !== null) {
            return null;
        }

        $cartorio = (int) $this->cartorioDe($alvo);

        if ($cartorio <= 0) {
            return null;
        }

        // O prazo publicado sai da MESMA linha da tabela e fica congelado aqui, para a etapa 1
        // prometer o prazo DESTE cartório. `normalizar()` não recebe o alvo — quando ele monta a
        // mensagem e a previsão, este é o único lugar por onde o alvo já passou.
        $this->usarPrazoEntregaMinutos($this->prazoCotadoPara($alvo));

        return app(PrecoDocumentoCartorio::class)->precoDe(
            strtoupper(trim((string) ($alvo['imovel_uf'] ?? ''))),
            trim((string) ($alvo['imovel_municipio'] ?? '')),
            $cartorio,
            CotacaoRiDigital::SERVICO_CERTIDAO,
            self::TIPO_INTEIRO_TEOR,
            alvo: $alvo,
        );
    }

    /**
     * Prazo que a tabela pública publica para ESTE cartório, em minutos úteis. `null` quando a
     * linha não traz prazo ou o cartório não pôde ser cotado — aí vale o publicado em config.
     *
     * Não custa requisição extra: a cotação do preço já trouxe a linha inteira e ficou em cache.
     */
    public function prazoCotadoPara(array $alvo): ?int
    {
        $cartorio = (int) $this->cartorioDe($alvo);

        if ($cartorio <= 0) {
            return null;
        }

        $texto = app(CotacaoRiDigital::class)->prazoTexto(
            strtoupper(trim((string) ($alvo['imovel_uf'] ?? ''))),
            trim((string) ($alvo['imovel_municipio'] ?? '')),
            $cartorio,
            CotacaoRiDigital::SERVICO_CERTIDAO,
            self::TIPO_INTEIRO_TEOR,
        );

        return PrazoTabelaRiDigital::minutosUteis(
            $texto,
            ExpedienteCartorio::de($this->expediente())->minutosPorDiaUtil(),
        );
    }

    /**
     * Piso da vitrine, sempre rotulado "a partir de": o MENOR emolumento de inteiro teor medido no
     * país (`onr:medir-emolumentos`, município a município), pela MESMA fórmula da cobrança.
     *
     * 🔴 Até 2026-09-25 saía de UM cartório medido (Taquaritinga/SP, R$ 76,98 → "a partir de
     * R$ 96,83"), e a mesma certidão custa R$ 55,52 de emolumento em Aparecida do Taboado/MS. Um
     * "a partir de" acima do preço real é tão falso quanto um abaixo — o cliente de MS lia um valor
     * que não ia pagar. Sem medição (arquivo ausente), cai no cartório de config, sem inventar praça.
     */
    /** `$alvo` opcional leva o CANAL ao piso — ver `RegistradoresMatriculaFonte::precoReferencia()`. */
    public function precoReferencia(array $alvo = []): float
    {
        $emolumento = \App\Services\Consultas\Cartorio\EmolumentosOnr::piso('certidao')['valor']
            ?? (float) config('consultas.registradores.emolumento_referencia_certidao', 76.98);

        return \App\Support\Consultas\PrecoOnr::detalhar(
            'registradores_certidao', $emolumento,
            (float) app(ComercialParametroService::class)->valor('custo_api_repasse_cartorio', 0.48),
            array_intersect_key($alvo, array_flip(['canal', 'user_id'])),
        )['total'];
    }

    public function pronta(): bool
    {
        if ($this->chave() === 'registradores_certidao'
            && config('consultas.registradores.direta.protocolo.certidao', false)) {
            return \App\Services\Consultas\CaminhoDiretoResolver::certidaoDiretaDe($this->chave())?->pronta() ?? false;
        }

        return parent::pronta() && $this->temCredencialRegistradores() && $this->validadaParaPublico();
    }

    /**
     * Exige os 4 campos do imóvel, ausência de bloqueio vigente e **cotação bem-sucedida**.
     *
     * A cotação também responde se aquele cartório **atende** inteiro teor: o domínio de tipos varia
     * por cartório (11 em Taquaritinga, 5 em Pernambuco, 17 na Bahia) e a `ConsultaTaxas` marca
     * `INATIVO P/ ESSE CARTÓRIO`. Vender um tipo que o cartório não faz é recusa faturada.
     */
    public function aplicavelPara(array $alvo): bool
    {
        if (\App\Support\Consultas\ExigeDeposito::bloqueada($this->chave(), isset($alvo['user_id']) ? (int) $alvo['user_id'] : null)) {
            return false;
        }

        // Serventia não decidida pelo que o cliente enviou ({@see ResolvedorEnderecoImovel}). Hoje
        // o `imovel_cartorio` vazio já excluiria a fonte, mas a recusa é escrita aqui de propósito:
        // a pergunta é "a qual cartório este pedido se dirige?", e nenhuma mudança futura em
        // `cartorioDe()` pode reabrir em silêncio uma tentativa PAGA sem essa resposta.
        if ($this->recusaDefinitiva($alvo) !== null) {
            return false;
        }

        return $this->temCamposImovel($alvo)
            && $this->pedidoVigente($alvo) === null
            && $this->precoPara($alvo) !== null;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if (\App\Support\Consultas\ExigeDeposito::bloqueada($this->chave(), isset($alvo['user_id']) ? (int) $alvo['user_id'] : null)) {
            return \App\Support\Consultas\ExigeDeposito::MOTIVO;
        }

        // 🔴 ANTES do "falta campo": com a serventia indefinida o `imovel_cartorio` está vazio, e a
        // mensagem genérica ("informe cartório, município, UF") venceria — esconderia o motivo real
        // e os candidatos que o cliente copia, e num alvo de quatro campos preenchidos ainda deixaria
        // a cotação sair para a rede por nada. O motivo do resolvedor já diz o que fazer.
        if (($recusa = $this->recusaDefinitiva($alvo)) !== null) {
            return $recusa;
        }

        if (! $this->temCamposImovel($alvo)) {
            return 'A certidão de inteiro teor é pedida pelo imóvel, não pelo CPF/CNPJ. Informe cartório, '
                .'município, UF e número da matrícula. O município é o do CARTÓRIO onde a matrícula está '
                .'registrada, que pode não ser o do imóvel.';
        }

        if (($vigente = $this->pedidoVigente($alvo)) !== null) {
            return $this->motivoBloqueio($vigente);
        }

        // Antes de culpar o portal, a causa mais comum: município fora do cadastro do ONR. Dizer
        // "tente mais tarde" faria o usuário repetir o mesmo erro de digitação a tarde inteira —
        // foi assim que "Taquatiringa" passou na visualização.
        $uf = strtoupper(trim((string) ($alvo['imovel_uf'] ?? '')));
        $municipio = trim((string) ($alvo['imovel_municipio'] ?? ''));
        $cotacao = app(CotacaoRiDigital::class);
        // Lista da CERTIDÃO, não a da visualização: são 257 municípios (17 UFs) que emitem inteiro
        // teor sem oferecer visualização de matrícula — no Amapá, 14 dos 15, Macapá entre eles.
        // Com a lista errada, esta mensagem negava município que o portal atende.
        $conhecidos = $cotacao->municipios($uf, CotacaoRiDigital::SERVICO_CERTIDAO);

        if ($conhecidos !== [] && ! $this->municipioConhecido($municipio, $conhecidos)) {
            $parecido = $cotacao->municipioParecido($uf, $municipio, CotacaoRiDigital::SERVICO_CERTIDAO);

            return "O município \"{$municipio}\" não existe no cadastro de cartórios do serviço de registro de imóveis em {$uf}."
                .($parecido !== null ? " Você quis dizer \"{$parecido}\"?" : '')
                .' Lembre que o município é o do CARTÓRIO onde a matrícula está registrada, que pode'
                .' não ser o do imóvel.';
        }

        // Município existe e mesmo assim não cotou: ou o portal está fora, ou — o caso próprio da
        // certidão — este cartório **não emite inteiro teor**. O domínio de tipos varia por
        // cartório e a tabela marca `INATIVO P/ ESSE CARTÓRIO`.
        return 'Não foi possível confirmar o valor da certidão de inteiro teor neste cartório. Ou a '
            .'tabela de emolumentos está indisponível no momento, ou este cartório não emite esse tipo '
            .'de certidão, nem todos emitem. Como o emolumento é fixado por lei e não é estornável '
            .'depois de protocolado, não enviamos o pedido sem o preço confirmado.';
    }

    /**
     * {@see \App\Services\Consultas\Contracts\FonteRecusaDefinitiva} — o pedido não tem a quem se
     * dirigir, e o motivo (com os candidatos medidos dentro dele) foi escrito por quem tentou
     * decidir a serventia: {@see \App\Services\Consultas\Cartorio\ResolvedorEnderecoImovel}, que
     * roda no montador de alvo da API pública ({@see \App\Support\Api\CamposDeAlvo}).
     *
     * 🔴 Leitura em UM lugar só. `aplicavelPara()`, `motivoIndisponivel()`,
     * `motivoVendaBloqueada()`, `precoPara()` e a matriz respondem todos daqui — enquanto cada um
     * lia a chave por conta própria, bastava um esquecer para a recusa virar cobrança.
     */
    public function recusaDefinitiva(array $alvo): ?string
    {
        if (($igual = \App\Support\Consultas\MatriculaIgualDocumento::motivo($alvo)) !== null) {
            return $igual;
        }

        $chave = \App\Services\Consultas\Cartorio\ResolvedorEnderecoImovel::CHAVE_INDEFINIDA;

        if (! isset($alvo[$chave])) {
            return null;
        }

        $dados = (array) $alvo[$chave];
        $motivo = trim((string) ($dados['motivo'] ?? ''));

        // Chave presente sem motivo não existe hoje (quem a grava sempre escreve o texto), mas um
        // `null` aqui reabriria a venda em silêncio. Vale dizer menos do que deixar passar.
        return $motivo !== '' ? $motivo : 'Não foi possível decidir a qual serventia este pedido se dirige.';
    }

    /** @param  list<string>  $conhecidos */
    private function municipioConhecido(string $municipio, array $conhecidos): bool
    {
        $alvo = \Illuminate\Support\Str::slug($municipio);

        foreach ($conhecidos as $nome) {
            if (\Illuminate\Support\Str::slug($nome) === $alvo) {
                return true;
            }
        }

        return false;
    }

    /**
     * 🔴 Sem `finalidade`. O irmão `matric/pedido` a exige (1/2/3, declaração jurídica); o
     * `certid/pedido` não tem o parâmetro, e mandar por analogia é `606` faturado.
     *
     * 🔴 Sem `PedidoPor`. A tela do portal tem esse campo obrigatório (a chave de busca) e a API não
     * o expõe — a leitura é que a InfoSimples fixa "Nº de Matrícula/CNM", que é o único compatível
     * com o `matricula` que mandamos. É também o caminho de 4 h úteis; por endereço seriam 5 dias.
     */
    public function params(array $alvo): array
    {
        return $this->credencialRegistradores() + [
            'matricula' => $this->matriculaDe($alvo),
            'cartorio' => $this->cartorioDe($alvo),
            'municipio' => trim((string) ($alvo['imovel_municipio'] ?? '')),
            'uf' => strtoupper(trim((string) ($alvo['imovel_uf'] ?? ''))),
            'tipo_certidao' => self::TIPO_INTEIRO_TEOR,
        ];
    }

    public function motivoSemReteste(): string
    {
        return 'O cartório não respondeu a tempo e o valor foi devolvido ao seu saldo. Não repetimos o '
            .'pedido automaticamente porque cada tentativa gera um emolumento do cartório, que não é '
            .'estornável, se o pedido tiver sido registrado lá, você pagaria duas vezes pela mesma '
            .'certidão. Pode pedir de novo quando quiser.';
    }

    /**
     * O `605` daqui não é "órgão fora do ar" — e aqui a diferença é ainda mais cara que na irmã.
     *
     * Sem este override o card caía no texto global de `status = retry`: *"o órgão está fora do ar...
     * já tentamos algumas vezes automaticamente"*. As duas metades são falsas — o portal responde, e
     * `FonteNaoIdempotente` proíbe o reteste automático justamente porque cada tentativa custa
     * R$ 76,98 de emolumento não estornável. O texto certo já existe em `motivoSemReteste()`.
     *
     * 🔴 **Não há `reconciliado` possível nesta fonte**: `certid/lista` não existe no catálogo, então
     * o pedido de certidão não tem rota de reconciliação (medido 2026-08-12 e reconfirmado
     * 2026-08-21 — o `matric/lista` não enxerga os pedidos de `certid/*`). A incerteza sobre o
     * emolumento é permanente aqui, e o texto nunca pode afirmar que nada foi cobrado.
     */
    public function diagnosticoDe(int $codigo, array $raw = []): ?array
    {
        if ($codigo !== 605) {
            return null;
        }

        return [
            'rotulo' => 'Cartório não respondeu a tempo',
            'texto' => $this->motivoSemReteste(),
            'reconsulta_util' => false,
            'responsavel' => 'origem',
        ];
    }

    /**
     * Mesma regra da irmã: a declaração do ONR de que não houve desconto de créditos marca a recusa
     * que não protocolou nada — e portanto tem que ser estornada, já que o preço é quase todo
     * emolumento repassado. Ver {@see RegistradoresMatriculaFonte::blocoDedupReembolsavel()}.
     *
     * 🔴 Sem-saldo carrega a MESMA frase e tem desfecho oposto (fila de crédito, não estorno) —
     * conferido primeiro.
     */
    public function blocoDedupReembolsavel(array $raw): ?array
    {
        $erros = implode(' ', array_map('strval', (array) ($raw['errors'] ?? [])));

        if (preg_match('/n[ãa]o h[áa] saldo suficiente/iu', $erros)) {
            return null;
        }

        if (! preg_match('/n[ãa]o ocorreu nenhum desconto de cr[ée]ditos/iu', $erros)) {
            return null;
        }

        // Tipo recusado pelo cartório: o `608` enumera os que ele atende. É erro de catálogo nosso,
        // não do cliente — mas o texto do cartório é mais específico que qualquer coisa que
        // possamos escrever, então repassa.
        $motivo = trim((string) (collect((array) ($raw['errors'] ?? []))
            ->first(fn ($e) => ! preg_match('/n[ãa]o ocorreu nenhum desconto/iu', (string) $e)) ?? ''));

        return $this->bloco([
            'status_consulta' => 'INDISPONIVEL',
            'mensagem' => 'O cartório recusou este pedido'.($motivo !== '' ? ': '.rtrim($motivo, '.') : '')
                .'. Nada foi protocolado, nenhum emolumento foi cobrado pelo cartório e o valor voltou '
                .'integralmente para o seu saldo: confira o número da matrícula, o cartório e o '
                .'município antes de tentar de novo.',
        ]);
    }

    // ------------------------------------------------- fila de crédito do provedor

    public function provedorDeCredito(): string
    {
        return ProvedorPedidoRepresado::PROVEDOR_RI_DIGITAL;
    }

    public function descricaoPedidoRepresado(array $alvo): string
    {
        return sprintf(
            'Certidão de inteiro teor: matrícula %s, %sº RI de %s/%s',
            $this->matriculaDe($alvo) ?: '?',
            $this->cartorioDe($alvo) ?: '?',
            trim((string) ($alvo['imovel_municipio'] ?? '')) ?: '?',
            strtoupper(trim((string) ($alvo['imovel_uf'] ?? ''))) ?: '?',
        );
    }

    public function custoEstimadoReais(array $alvo): float
    {
        return (float) config('consultas.registradores.emolumento_estimado_certidao', 80.00);
    }

    public function blocoRepresado(): array
    {
        return [
            'status' => self::STATUS_REPRESADO,
            // 🔴 Sem `status_consulta` o card caía no ramo "sem status": título, nenhum item e a
            // mensagem em cinza itálico — foi o que o teste manual do lote 305 mostrou ("aguardando
            // resultado", sem motivo e sem saída). É este campo que o presenter lê para rotular o
            // estado e pintar o aviso de espera.
            'status_consulta' => 'EM_EMISSAO',
            // 🔴 Diz o MOTIVO, não só o estado. "Aguardando o cartório ser acionado" não explica
            // nada a quem acabou de pagar R$ 98,00 e vê o pedido parado: quem está sem crédito
            // somos nós, no portal do cartório, e é coisa que só nós resolvemos. Esconder isso faz o
            // cliente refazer o pedido achando que foi erro dele — e refazer não acelera nada.
            'mensagem' => 'Seu pedido está registrado e na fila. O cartório é pago por uma conta '
                .'nossa no portal do registro de imóveis, e ela está sendo recarregada agora, é isso '
                .'que está segurando a emissão, não o seu pedido. Assim que o crédito entrar, a '
                .'certidão é protocolada automaticamente e você recebe o documento por e-mail. '
                .'Não refaça: um segundo pedido não acelera e pode ser recusado pelo cartório. '
                .'Nenhum emolumento foi cobrado ainda; se a emissão não sair, o valor volta '
                .'integralmente para o seu saldo.',
        ];
    }

    // ---------------------------------------------------------------- etapa 2

    public function slugObter(array $alvo): string
    {
        return 'registradores/certid/download';
    }

    public function extrairCorrelacao(array $data): array
    {
        $numero = trim((string) ($data['numero_pedido'] ?? ''));

        // 🔴 Aqui isto vale R$ 76,98. Sem protocolo não há etapa 2, e **não existe rota na API** que
        // liste os pedidos de certidão para reencontrá-lo: `matric/lista` não cobre `certid/*` e o
        // `certid/download` exige o número. Devolver vazio faz o motor tratar como falha em vez de
        // abrir um pedido cego que nunca seria resgatado.
        // Exceção: pedido pago esperando crédito nosso no ONR (EsperaCaixaOnr) tem intenção gravada, que
        // o robô retoma; não é pedido cego.
        if ($numero === '' && ($data['_aguardando_caixa'] ?? false) === true && isset($data['_pedido_certidao_id'])) {
            return ['aguardando_caixa' => true, '_pedido_certidao_id' => (int) $data['_pedido_certidao_id']];
        }

        return $numero === '' ? [] : ['numero_pedido' => $numero];
    }

    public function paramsObter(array $alvo, array $correlacao): array
    {
        return $this->credencialRegistradores() + [
            'numero_pedido' => (string) ($correlacao['numero_pedido'] ?? ''),
        ];
    }

    /**
     * 🔴 A regra mais cara desta classe.
     *
     * Durante as ~4 h úteis de fila do cartório, `certid/download` responde **`612`** com
     * *"O pedido ainda está com o status 'Em Aberto'."*. O `612` é classificado como
     * `nao_encontrado`, que o motor trata como TERMINAL — sem este método
     * `CertidaoPedidoService::conferir()` encerraria o pedido como falha e estornaria o cliente,
     * **com o emolumento já gasto e não devolvido pelo cartório**, e ainda descartaria o
     * `numero_pedido`, que é irrecuperável pela API.
     *
     * Casa por MENSAGEM: o mesmo `612` significa "não existe" de verdade em quase todas as outras
     * fontes, e tratá-lo como pendente em geral faria o motor conferir para sempre.
     */
    public function etapa2AindaProcessando(array $raw): bool
    {
        $erros = implode(' ', array_map('strval', (array) ($raw['errors'] ?? [])));

        return preg_match('/status\s*.?em aberto.?|ainda\s+est[áa]\s+com\s+o\s+status/iu', $erros) === 1;
    }

    // `etapa2FalhaTransitoria()` vem do trait {@see FalhaTransitoriaEtapa2}: foi AQUI que o defeito
    // apareceu (pedido #8, `608` de login às 22h37 matou o pedido e estornou R$ 98,00 com o
    // emolumento de R$ 76,98 já gasto), mas a regra é do desenho, não desta origem.

    public function mapearObter(array $data): array
    {
        // `certid/download` não usa saldo do portal: o emolumento saiu no `pedido`. Repetir custa só
        // a chamada da InfoSimples (R$ 0,20), nunca outro emolumento.
        $pronta = $this->urlDocumentoDe($data) !== null;

        return [
            'pronta' => $pronta,
            'bloco' => $pronta ? $this->mapearSucesso($data) : [],
        ];
    }

    /**
     * Janela em que o relógio de entrega anda. Tudo aqui — 1ª conferência, backoff e previsão —
     * é contado em minutos de EXPEDIENTE, nunca de relógio ({@see ExpedienteCartorio}).
     */
    public function expediente(): array
    {
        return (array) config('consultas.registradores.expediente', []);
    }

    /** Quando a origem promete entregar, a partir do momento do protocolo. */
    public function previsaoEntrega(?string $protocoladoEm): ?CarbonImmutable
    {
        $inicio = $protocoladoEm ? CarbonImmutable::parse($protocoladoEm) : CarbonImmutable::now();

        return ExpedienteCartorio::de($this->expediente())
            ->somarMinutosUteis($inicio, $this->prazoEntregaMinutos());
    }

    /**
     * O prazo publicado em palavras, para o texto ao cliente bater com a data calculada.
     *
     * Em dias quando o cartório publica em dias: um `Documento Arquivado` de 5 dias úteis virava
     * "35 horas úteis" contando em hora — número certo que ninguém entende.
     *
     * `ÚTEIS`/`ÚTIL` em caixa alta é deliberado: é a palavra que explica por que um pedido das 18h
     * não chega às 22h. Quem lê "4 horas" e espera 4 horas de relógio conclui que quebrou.
     */
    private function prazoEntregaRotulo(): string
    {
        $rotulo = ExpedienteCartorio::de($this->expediente())->rotuloPrazo($this->prazoEntregaMinutos());

        return str_replace(['úteis', 'útil'], ['ÚTEIS', 'ÚTIL'], $rotulo);
    }

    /** Delegado: o default do fuso mora no relógio, não repetido aqui. */
    private function fusoExpediente(): string
    {
        return ExpedienteCartorio::de($this->expediente())->timezone();
    }

    /**
     * A promessa da origem, em minutos úteis — o COTADO para o cartório do pedido quando existe, e
     * o publicado em config como piso.
     *
     * 🔴 O prazo é por tipo E por cartório: a mesma tabela de Taquaritinga (medida 2026-08-13) diz
     * `4 HORA(S) ÚTIL(EIS)` para o inteiro teor por matrícula e `5 DIA(S) ÚTIL(EIS)` para
     * `Documento Arquivado` e para o inteiro teor por ENDEREÇO. Os 240 minutos fixos de antes eram
     * a leitura de UM cartório virando promessa de tela para todos.
     *
     * O valor cotado é congelado por {@see usarPrazoEntregaMinutos()} — nunca lido aqui, que é o
     * que mantém este método barato o bastante para o presenter chamar em laço.
     */
    public function prazoEntregaMinutos(): int
    {
        return $this->prazoEntregaCotado
            ?? (int) config('consultas.registradores.certidao_prazo_entrega_minutos', 240);
    }

    /**
     * Prazo cotado para o pedido que está em mãos. `null` volta ao publicado em config.
     *
     * 🔴 A fonte é UMA instância no `FonteRegistry`, compartilhada pelo processo do worker. Por
     * isso todo caminho que lê o prazo GRAVA antes: `precoPara()` na etapa 1, o
     * `CertidaoPedidoService` e o presenter a partir do `alvo_contexto` congelado. Ler sem gravar
     * pegaria o prazo do pedido anterior — em pedidos de cartórios diferentes, a previsão de um
     * cliente na tela do outro.
     */
    public function usarPrazoEntregaMinutos(?int $minutos): void
    {
        $this->prazoEntregaCotado = $minutos !== null && $minutos > 0 ? $minutos : null;
    }

    /** Prazo publicado pelo cartório DESTE pedido, em minutos úteis. Ver o setter acima. */
    private ?int $prazoEntregaCotado = null;

    /**
     * 30 minutos ÚTEIS até a 1ª conferência — não os 240 de antes.
     *
     * O valor antigo era a promessa inteira de 4 h úteis, e escondia entrega pronta: o
     * `P26080439871D` estava disponível às 11h34 e a agenda só olharia depois. Baixar ficou barato
     * quando o relógio passou a parar fora do expediente — o teto de gasto continua sendo
     * `maxVerificacoes()` × R$ 0,20, e agora nenhuma dessas chamadas cai com o cartório fechado.
     *
     * 🔴 Continua não sendo "de minuto em minuto" como a irmã: cada conferência é chamada PAGA
     * (R$ 0,20 mesmo no `612` de fila), e a margem da venda é ~R$ 20.
     */
    public function prazoInicialMinutos(): int
    {
        $direta = \App\Services\Consultas\CaminhoDiretoResolver::certidaoDiretaDe($this->chave());
        if ($direta !== null && $direta->pronta()) {
            return $direta->prazoInicialMinutos();
        }

        return (int) config('consultas.registradores.certidao_prazo_inicial_minutos', 30);
    }

    /**
     * Denso enquanto a promessa da origem está de pé, largo depois dela.
     *
     * Com 30 min úteis de degrau, as 8 primeiras conferências cobrem exatamente as 4 h úteis
     * prometidas — é a janela em que o documento normalmente aparece, e é onde o cliente está
     * olhando a tela. Passado o prazo, a origem já está atrasada: espaçar preserva o teto para o
     * caso raro de demorar dias.
     *
     * 🔴 O degrau vem da config, não de `prazoInicialMinutos()`: aquele segue a direta quando ela
     * confere (2 min), e esta janela viraria 240 / 2 = 120 conferências "densas" de 2 min.
     */
    public function intervaloVerificacaoMinutos(int $tentativa): int
    {
        $denso = (int) config('consultas.registradores.certidao_prazo_inicial_minutos', 30);
        $dentroDaPromessa = $this->prazoEntregaMinutos() / max(1, $denso);

        return $tentativa < $dentroDaPromessa
            ? $denso
            : (int) config('consultas.registradores.certidao_intervalo_longo_minutos', 60);
    }

    /**
     * Teto de conferências antes de desistir.
     *
     * 🔴 Se a janela esgotar antes da emissão, o motor falha o pedido e estorna o cliente **com o
     * emolumento de R$ 76,98 já gasto e não devolvido pelo cartório**. O documento chega depois e
     * ninguém busca: prejuízo nosso, não do cliente. Por isso o teto é folgado.
     *
     * O FIM DE SEMANA deixou de ditar o número. Antes, 20 conferências de relógio precisavam
     * atravessar sábado e domingo gastando chamada à toa; agora sábado e domingo não consomem
     * nenhuma. 24 × 30 min úteis = 12 h de expediente ≈ 2 dias úteis, o triplo da promessa de 4 h.
     * Pior caso 24 × R$ 0,20 = R$ 4,80, contra ~R$ 20 de margem e R$ 76,98 de emolumento perdido.
     */
    public function maxVerificacoes(): int
    {
        return (int) config('consultas.registradores.certidao_max_verificacoes', 24);
    }

    // ---------------------------------------------------------------- mapeamento

    /**
     * 🔴 A etapa 1 NÃO entregou nada — ela só protocolou.
     *
     * `FonteDadosInfoSimples::normalizar()` trata `sucesso` chamando `mapearSucesso()` e carimbando
     * `status_consulta = SUCESSO` + `comprovante`. Isso está certo para fonte de uma etapa só, e
     * errado aqui: o `certid/pedido` responde `200` em 8 s, mas a certidão só existe ~4 h depois.
     * Sem este override o cliente veria, durante as quatro horas, um card dizendo **"Consulta
     * concluída"** com a frase "certidão emitida, com fé pública" e um botão de download que
     * entrega o **comprovante do PEDIDO**, não a certidão. Ele baixaria o documento errado achando
     * que é o certo — e num produto cujo valor inteiro é ter fé pública.
     *
     * O discriminador é o `numero_pedido`: ele só vem na etapa 1. A resposta do `certid/download`
     * (medida em 2026-08-12) traz apenas `informacoes_conta` + `site_receipt`.
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $data = (array) ($raw['data'][0] ?? []);
        $protocolo = trim((string) ($data['numero_pedido'] ?? ''));

        if ($status !== 'sucesso') {
            return parent::normalizar($raw, $status);
        }

        if ($protocolo === '' && ($data['_aguardando_caixa'] ?? false) === true) {
            return [$this->chave() => RegistradoresMatriculaFonte::blocoAguardandoCaixa('A certidão')];
        }

        // 🔴 `sucesso` SEM protocolo: delegar ao pai aqui reproduzia exatamente o defeito que este
        // override existe para impedir — ele carimba `SUCESSO` e preenche `comprovante` com o
        // `site_receipt`, que nesta etapa é o recibo da CHAMADA. O card diria "Consulta concluída"
        // com um botão "Baixar certidão (PDF)" servindo o documento errado.
        //
        // O `ProcessarConsultaJob` também reclassifica este caso para `fatal` (estorno), mas as duas
        // camadas são de propósito: se aquele guard for movido ou o bloco for lido por outro
        // caminho, o pior desfecho aqui continua sendo "não entregamos", nunca "entregamos outra
        // coisa". Sem protocolo não há como buscar o documento — não existe `certid/lista`.
        if ($protocolo === '') {
            return $this->blocoFiltrado([
                'status_consulta' => 'INDISPONIVEL',
                'consultado_em' => $raw['header']['requested_at'] ?? null,
                'mensagem' => 'O cartório aceitou o pedido mas não devolveu o número de protocolo, '
                    .'sem o qual não há como acompanhar nem entregar a certidão. O valor volta '
                    .'integralmente para o seu saldo.',
            ]);
        }

        // Previsão CONGELADA aqui, não recalculada na tela: é a promessa da origem contada a partir
        // do protocolo. Recalcular a cada render faria o prazo "andar" junto com o relógio do
        // leitor, que é exatamente a sensação de travado que ela existe para tirar.
        $previsao = $this->previsaoEntrega($raw['header']['requested_at'] ?? null);

        return $this->blocoFiltrado([
            'status_consulta' => 'EM_EMISSAO',
            'identificadores' => ['numero_pedido' => $protocolo],
            // Sem `comprovante`: o `site_receipt` desta etapa é o recibo da CHAMADA, não o
            // documento. Preenchê-lo põe um botão "Baixar certidão (PDF)" que entrega outra coisa.
            'consultado_em' => $raw['header']['requested_at'] ?? null,
            'previsao_entrega_em' => $previsao?->toIso8601String(),
            'mensagem' => 'Pedido protocolado no cartório sob o número '.$protocolo.'. O prazo do '
                // Derivado de `prazoEntregaMinutos()`, que é o COTADO na tabela deste cartório e
                // cai no publicado em config só quando a linha não traz prazo. Cravar "4 horas"
                // mentia em todo cartório e tipo que publica outro prazo — e é ele que calcula a
                // data anexada logo abaixo.
                // Sem concordância presa a uma unidade: o rótulo tanto é "4 horas úteis" quanto
                // "5 dias úteis", e "contadas" só serve para o primeiro.
                .'cartório é de até '.$this->prazoEntregaRotulo().', e corre só no expediente dele'
                .($previsao ? ', previsão de entrega: '.$previsao->setTimezone($this->fusoExpediente())->format('d/m/Y \à\s H\hi').'.' : '.')
                .' Você recebe um e-mail assim que o documento chegar, e ele aparece aqui para '
                .'download. Não é preciso pedir de novo: um segundo pedido da mesma matrícula é '
                .'recusado pelo cartório. Se a emissão falhar, o valor volta integralmente para o '
                .'seu saldo.',
        ]);
    }

    protected function mapearSucesso(array $data): array
    {
        return [
            'identificadores' => array_filter([
                'numero_pedido' => $data['numero_pedido'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
            // A ENTREGA é este PDF, e `comprovante` fica no TOPO do bloco de propósito: é de lá que
            // `CertidaoPedidoService::finalizar()` arquiva os bytes. Medido em 2026-08-12: o `200`
            // do `certid/download` traz só `informacoes_conta` + `site_receipt` — **não existe
            // campo de documento**. Procurar uma chave de conteúdo acha `null` e conclui "veio
            // vazio", que foi o bug do card da matrícula.
            'comprovante' => $this->urlDocumentoDe($data),
            'dados' => [],
            // 🔴 `status` aqui NÃO é veredito de regularidade — inteiro teor é CONTEÚDO, não diz
            // "negativa"/"positiva". É o que faz o `CertidaoRegistro` aceitar o documento no
            // registro canônico (ele recusa bloco sem status) para que o vencimento seja
            // acompanhado. Qualquer valor diferente de 'Positiva' entra no alerta de prazo; um
            // veredito falso aqui pintaria o card de verde/vermelho por um documento que não julga
            // nada.
            'status' => 'Emitida',
            'mensagem' => 'Certidão de inteiro teor emitida pelo registro de imóveis, com fé pública.',
        ];
    }

    /**
     * 🔴 **A URL EXPIRA** (~7 dias). Arquivar os bytes na hora, pelo `ComprovanteArquivador`. Aqui
     * o documento tem fé pública e custou R$ 76,98 não estornáveis: entregar link morto é entregar
     * nada por dinheiro que não volta.
     */
    private function urlDocumentoDe(array $data): ?string
    {
        $url = trim((string) ($data['site_receipt'] ?? ''));

        return $url === '' ? null : $url;
    }

    /**
     * Código do validador de assinatura do ONR, extraído da CAMADA DE TEXTO do PDF.
     *
     * É o único dado estruturado que sai do documento sem OCR — o resto (matrícula, cartório,
     * proprietário, validade) está em imagem escaneada. É como o cliente, um cartório ou um juiz
     * confere que a certidão é autêntica.
     *
     * ✅ **Ligado em 2026-08-13.** O `CertidaoPedidoService`, ao arquivar o PDF, extrai o texto
     * ({@see \App\Support\Pdf\TextoPdf}) e guarda o código em `certidao_codigo` — a mesma coluna que
     * as outras certidões do motor usam — e nos `identificadores` do bloco, que é o que o card
     * mostra. Não depende da decisão de levar a certidão para `certidoes` (travada na validade, que
     * segue sem medição): o código é do PEDIDO, não do registro de vencimento.
     *
     * Recebe o texto já extraído do PDF (quem arquiva tem os bytes), não o caminho — assim a fonte
     * não precisa saber de disco nem de biblioteca de PDF.
     */
    public function codigoValidador(string $textoDoPdf): ?string
    {
        return preg_match(self::REGEX_VALIDADOR, $textoDoPdf, $m) === 1
            ? strtoupper($m[1])
            : null;
    }

    /**
     * Onde conferir o código. Vai junto no card: um identificador sem o endereço de conferência é
     * um número que ninguém sabe usar — e o valor inteiro deste produto é poder ser conferido.
     */
    public function urlValidador(string $codigo): string
    {
        return 'https://assinador-web.onr.org.br/docs/'.strtoupper(trim($codigo));
    }

    // ---------------------------------------------------------------- bloqueio conhecido

    /**
     * Gate de venda, antes de debitar. Vale para a conta PJ inteira — o pedido anterior pode ser de
     * outro cliente.
     *
     * 🔴 Bloqueia por `registradores_certidao`, chave PRÓPRIA: uma visualização vigente da mesma
     * matrícula **não** impede a certidão, porque são módulos separados no portal
     * (`VisualizarMatricula/` × `CertidaoDigital/`) — medido em 2026-08-12, quando a certidão foi
     * protocolada com duas visualizações vigentes da mesma matrícula.
     */
    public function motivoVendaBloqueada(array $alvo): ?string
    {
        // 🔴 Serventia indefinida também é venda impossível, e precisa ser recusada AQUI e não só
        // no job. Quando o alvo traz os quatro campos preenchidos e ainda assim a serventia não
        // fecha (CNM que contradiz o `imovel_cns`), a matriz passava, o lote era aceito, o valor
        // debitado — e quem recusava era o `aplicavelPara()` lá dentro, com estorno. Nenhum
        // emolumento se perdia, mas "vendemos e devolvemos" é o laço dos lotes #298 a #300: é
        // defeito ao lado de "não vendemos".
        if (($recusa = $this->recusaDefinitiva($alvo)) !== null) {
            return $recusa;
        }

        $vigente = $this->pedidoVigente($alvo);

        if ($vigente !== null) {
            return $this->motivoBloqueio($vigente);
        }

        // Caixa do ONR abaixo do emolumento cotado: o pedido espera o crédito (10/12/2026, EsperaCaixaOnr).
        // Com a espera desligada, recusa antes de cobrar (decisão de 2026-09-25).
        if (\App\Services\Consultas\Cartorio\EsperaCaixaOnr::cobre($this->chave())) {
            return null;
        }
        // A cotação vem do cache de 7 dias aquecido pela tela; `null` (sem cotação) não bloqueia.
        $emolumento = $this->contextoPedido($alvo)['preco']['emolumento'] ?? null;

        return \App\Services\Consultas\Cartorio\CaixaOnr::recusar($emolumento === null ? null : (float) $emolumento, 'certidão de inteiro teor');
    }

    private function pedidoVigente(array $alvo): ?\App\Models\CartorioDocumentoPedido
    {
        return app(RegistroPedidosCartorio::class)->vigente('registradores_certidao', [
            'matricula' => $this->matriculaDe($alvo),
            'cartorio' => $this->cartorioDe($alvo),
            'municipio' => trim((string) ($alvo['imovel_municipio'] ?? '')),
            'uf' => strtoupper(trim((string) ($alvo['imovel_uf'] ?? ''))),
        ]);
    }

    /** 🔴 Sem dizer QUEM pediu: a conta PJ é compartilhada e isso vazaria carteira de cliente. */
    private function motivoBloqueio(\App\Models\CartorioDocumentoPedido $vigente): string
    {
        $liberaEm = $vigente->observado_em
            ->copy()
            ->addDays(app(RegistroPedidosCartorio::class)->janelaDias())
            ->format('d/m/Y');

        return 'Esta certidão já foi pedida nesta plataforma em '
            .$vigente->observado_em->format('d/m/Y')
            .' e o cartório recusa um segundo pedido enquanto o anterior está vigente, a recusa é '
            .'cobrada pela origem e não entrega documento nenhum, então não enviamos. Se o pedido saiu '
            .'da sua conta, o PDF já está em Meus Arquivos. Caso contrário, tente a partir de '
            .$liberaEm.'.';
    }

    // ---------------------------------------------------------------- contexto do alvo

    /**
     * Congela imóvel e preço no instante da etapa 1: a etapa 2 devolve só `informacoes_conta` +
     * `site_receipt`, então sem isto o resultado não sabe de qual imóvel é o PDF de R$ 76,98.
     */
    public function contextoPedido(array $alvo): array
    {
        $uf = strtoupper(trim((string) ($alvo['imovel_uf'] ?? '')));
        $municipio = trim((string) ($alvo['imovel_municipio'] ?? ''));
        $cartorio = $this->cartorioDe($alvo);

        $contexto = array_filter([
            'matricula' => $this->matriculaDe($alvo),
            'cartorio' => $cartorio,
            'municipio' => $municipio,
            'uf' => $uf,
            'tipo_certidao' => self::TIPO_INTEIRO_TEOR,
        ], fn ($v) => $v !== '');

        // Cache quente desde a precificação. `null` não pode derrubar o pedido: o documento já foi
        // pago, e card sem quebra de preço é muito melhor que pedido perdido.
        $preco = $cartorio !== ''
            ? app(PrecoDocumentoCartorio::class)->detalharPreco(
                $uf,
                $municipio,
                (int) $cartorio,
                CotacaoRiDigital::SERVICO_CERTIDAO,
                self::TIPO_INTEIRO_TEOR,
                alvo: $alvo,
            )
            : null;

        if ($preco !== null) {
            $contexto['preco'] = $preco;
        }

        // Prazo CONGELADO junto do preço, e pelo mesmo motivo: a tabela do cartório muda por ato do
        // estado, e a etapa 2 roda horas depois num processo que não tem mais o alvo em mãos. É
        // daqui que a agenda e o painel de espera leem o prazo deste pedido.
        $prazo = $this->prazoCotadoPara($alvo);

        if ($prazo !== null) {
            $contexto['prazo_minutos'] = $prazo;
        }

        return $contexto;
    }

    public function enriquecerBloco(array $bloco, array $contexto, array $correlacao): array
    {
        $dados = (array) ($bloco['dados'] ?? []);
        $ids = (array) ($bloco['identificadores'] ?? []);

        $bloco['identificadores'] = array_filter([
            'numero_pedido' => $ids['numero_pedido'] ?? ($correlacao['numero_pedido'] ?? null),
            'matricula' => $ids['matricula'] ?? ($contexto['matricula'] ?? null),
        ], fn ($v) => $v !== null && $v !== '');

        $bloco['dados'] = array_filter([
            'cartorio' => $dados['cartorio'] ?? $this->rotuloCartorio($contexto),
            'municipio' => $dados['municipio'] ?? ($contexto['municipio'] ?? null),
            'uf' => $dados['uf'] ?? ($contexto['uf'] ?? null),
            // Só o TOTAL: o bloco vira card E export, e a quebra emolumento/serviço não é
            // informação de cliente — fica no `alvo_contexto`, para nota e contabilidade.
            'total_pago' => $this->valorBr($contexto['preco']['total'] ?? null),
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);

        $bloco['status_consulta'] = 'SUCESSO';

        return $bloco;
    }

    private function rotuloCartorio(array $contexto): ?string
    {
        $cartorio = trim((string) ($contexto['cartorio'] ?? ''));

        if ($cartorio === '') {
            return null;
        }

        $local = trim(implode('/', array_filter([
            trim((string) ($contexto['municipio'] ?? '')),
            trim((string) ($contexto['uf'] ?? '')),
        ])));

        return $cartorio.'º RI'.($local !== '' ? ' de '.$local : '');
    }

    private function valorBr(int|float|null $valor): ?string
    {
        return $valor === null ? null : 'R$ '.number_format((float) $valor, 2, ',', '.');
    }

    private function temCamposImovel(array $alvo): bool
    {
        return $this->matriculaDe($alvo) !== ''
            && $this->cartorioDe($alvo) !== ''
            && trim((string) ($alvo['imovel_municipio'] ?? '')) !== ''
            && trim((string) ($alvo['imovel_uf'] ?? '')) !== '';
    }

    private function matriculaDe(array $alvo): string
    {
        return trim((string) ($alvo['imovel_matricula'] ?? ''));
    }

    /** Só dígitos: o contrato exige inteiro, e "1º" ou "01" viram `607` faturado. */
    private function cartorioDe(array $alvo): string
    {
        $digitos = preg_replace('/\D/', '', (string) ($alvo['imovel_cartorio'] ?? ''));

        return ltrim((string) $digitos, '0');
    }
}
