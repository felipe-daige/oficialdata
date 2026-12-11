<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Models\ProvedorPedidoRepresado;
use App\Services\Admin\ComercialParametroService;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use App\Services\Consultas\Cartorio\PrecoDocumentoCartorio;
use App\Services\Consultas\Cartorio\RegistroPedidosCartorio;
use App\Services\Consultas\Contracts\FonteBloqueioReembolsavel;
use App\Services\Consultas\Contracts\FonteComDiagnostico;
use App\Services\Consultas\Contracts\FonteContextoPedido;
use App\Services\Consultas\Contracts\FonteDocumentoEntrega;
use App\Services\Consultas\Contracts\FonteDuasEtapas;
use App\Services\Consultas\Contracts\FonteEtapa2FalhaTransitoria;
use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Contracts\FontePrecoDinamico;
use App\Services\Consultas\Contracts\FonteProvedorComFila;
use App\Services\Consultas\Contracts\FonteReconciliavelPorLista;
use App\Services\Consultas\Contracts\FonteRecusaDefinitiva;
use App\Services\Consultas\Contracts\FonteVendaBloqueada;
use App\Services\Consultas\Fontes\Concerns\CredencialRegistradores;
use App\Services\Consultas\Fontes\Concerns\FalhaTransitoriaEtapa2;
use App\Services\Consultas\Fontes\FonteDadosInfoSimples;

/**
 * Visualização de matrícula no RI Digital do ONR — o conteúdo da matrícula do imóvel: quem é o
 * dono, ônus, penhoras, área, cadeia de atos.
 *
 * Contrato: docs/provedores/infosimples/registradores-matric.md. Produto: §F6 de
 * docs/verticais/advocacia/expansao-endpoints-sp-brasil.md.
 *
 * Três coisas fazem esta fonte diferente de todas as outras do motor:
 *
 * 1. **O alvo não é um documento, é um imóvel.** `cnpj`/`cpf` não dizem nada aqui: o que localiza a
 *    matrícula é cartório + município + UF + número. Segue o precedente da `onr_mapa_registro`, que
 *    já lê `car` do alvo — e é a `onr_mapa_registro` que descobre o CARTÓRIO quando o cliente só tem
 *    o imóvel.
 *
 * 2. **Custa emolumento de cartório, não crédito de API.** R$ 22,95 em SP capital (tabela estadual,
 *    Lei 11.331/2002), debitado da NOSSA conta pré-paga no portal. Sem saldo o pedido não falha: é
 *    represado pela `FilaCreditoService` e sai quando o admin depositar.
 *
 * 3. **É fonte de DADO, não certidão.** A visualização não tem fé pública nem validade — não
 *    alimenta `certidoes` nem os alertas de vencimento. Quem tem fé pública é `certid/*`, outro
 *    produto, três vezes mais caro.
 *
 * 🔴 `finalidade` é DECLARAÇÃO JURÍDICA ao cartório, não parâmetro técnico. O valor `3` afirma que
 * o solicitante é titular de direito real sobre o imóvel — falso para due diligence de imóvel de
 * terceiro, que é o caso normal do vertical. Por isso o default é `2` e o `3` só pode chegar aqui
 * por escolha explícita do alvo.
 */
class RegistradoresMatriculaFonte extends FonteDadosInfoSimples implements FonteBloqueioReembolsavel, FonteComDiagnostico, FonteContextoPedido, FonteDocumentoEntrega, FonteDuasEtapas, FonteEtapa2FalhaTransitoria, FonteNaoIdempotente, FontePrecoDinamico, FonteProvedorComFila, FonteReconciliavelPorLista, FonteRecusaDefinitiva, FonteVendaBloqueada
{
    use CredencialRegistradores;
    use FalhaTransitoriaEtapa2;

    /** Investigação jurídica sobre o imóvel, titularidade ou limitações — o caso do vertical. */
    public const FINALIDADE_INVESTIGACAO_IMOVEL = 2;

    /** O solicitante É titular de direito real. Nunca default: seria declaração falsa. */
    public const FINALIDADE_SOU_TITULAR = 3;

    /**
     * Chaves candidatas ao corpo da matrícula no `matric/download`, em ordem de preferência.
     *
     * Pública porque o `consulta:probe-registradores-download` confere quais delas o `200` real
     * traz: se a lista viver em dois lugares, o probe aprova uma chave que a fonte não lê.
     */
    public const CANDIDATAS_CONTEUDO = ['conteudo', 'texto', 'matricula_texto', 'documento'];

    public function chave(): string
    {
        return 'registradores_matricula';
    }

    public function slug(): string
    {
        return 'registradores/matric/pedido';
    }

    /**
     * O alvo é um imóvel, mas a consulta é sempre pedida POR alguém — e o motor filtra fonte por
     * tipo de pessoa do alvo. Aceita os dois para não sumir do catálogo em carteira de PF.
     */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * Preço-teto de catálogo, usado só onde o motor precisa de um número SEM saber o imóvel
     * (vitrine, estimativa de lote). O preço real é `precoPara()`, cotado por cartório.
     *
     * Fica ACIMA do preço típico de propósito: o motor debita por este valor e o card mostra o
     * cotado. Um teto baixo demais faria a diferença sair do nosso bolso; alto demais só assusta na
     * vitrine, que é o erro barato dos dois.
     */
    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.registradores_matricula', 60.00);
    }

    /**
     * Preço real deste pedido: emolumento cotado no cartório + margem do admin, arredondado.
     *
     * `null` = não deu para cotar. Quem chama NÃO pode inventar um valor: sem saber o emolumento, o
     * pedido sairia do nosso saldo por um número que ninguém conferiu, e ato registral não estorna.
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

        return app(PrecoDocumentoCartorio::class)->precoDe(
            strtoupper(trim((string) ($alvo['imovel_uf'] ?? ''))),
            trim((string) ($alvo['imovel_municipio'] ?? '')),
            $cartorio,
            alvo: $alvo,
        );
    }

    /**
     * Piso da vitrine, sempre rotulado "a partir de": o MENOR emolumento medido no país
     * (`onr:medir-emolumentos`, município a município), passado pela MESMA fórmula da cobrança, com
     * a margem do tier "demais", para o número anunciado não descolar do que o checkout pede a quem
     * não tem plano de desconto.
     *
     * 🔴 Até 2026-09-25 saía de `EMOLUMENTOS_REFERENCIA` — 3 praças escolhidas para mostrar a FAIXA
     * (BH, SP, RJ), não o mínimo. "A partir de" só é verdade se for o menor preço que existe.
     * Sem medição (arquivo ausente), cai nelas: é o único número que resta, e não inventa praça.
     */
    /**
     * `$alvo` opcional leva o CANAL (e o comprador) ao piso: sem ele a doc da API publicava a taxa
     * da tela (2026-10-14: R$ 39,93 onde a API cobra R$ 24,93).
     */
    public function precoReferencia(array $alvo = []): float
    {
        $maisBarato = \App\Services\Consultas\Cartorio\EmolumentosOnr::piso('visualizacao')['valor']
            ?? min(ComercialParametroService::EMOLUMENTOS_REFERENCIA);

        return \App\Support\Consultas\PrecoOnr::detalhar(
            'registradores_matricula', (float) $maisBarato,
            (float) app(ComercialParametroService::class)->valor('custo_api_repasse_cartorio', 0.48),
            array_intersect_key($alvo, array_flip(['canal', 'user_id'])),
        )['total'];
    }

    /**
     * Sem credencial do portal a fonte não roda — e aqui isso é mais que higiene: uma chamada sem
     * login vira `608` FATURADO, e o cliente teria pago por nada.
     */
    public function pronta(): bool
    {
        return parent::pronta() && $this->temCredencialRegistradores() && $this->validadaParaPublico();
    }

    /**
     * Além dos 4 campos do imóvel, exige **cotação bem-sucedida**: o emolumento varia por município
     * e sai do NOSSO saldo. Sem saber quanto custa, protocolar é apostar — e o ato registral não
     * tem estorno. Cartório que não cota fica indisponível em vez de virar prejuízo silencioso.
     *
     * ⚠️ Ao contrário das outras fontes, este predicado faz **I/O de rede** (cotação, cache de 7
     * dias). É aceitável porque `aplicavelPara()` só roda no `ProcessarConsultaJob`, uma vez por
     * consulta, e é exatamente o ponto onde o motor decide pular "sem chamar nem cobrar". Não
     * chame isto em laço de listagem: o catálogo usa `advocacia.requisitos_alvo`, não este método.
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

        $temCampos = $this->matriculaDe($alvo) !== ''
            && $this->cartorioDe($alvo) !== ''
            && trim((string) ($alvo['imovel_municipio'] ?? '')) !== ''
            && trim((string) ($alvo['imovel_uf'] ?? '')) !== '';

        // Imóvel com pedido vigente na NOSSA conta: o portal recusaria com `620` faturado e o
        // cliente ficaria com o ciclo cobrar-recusar-estornar (lotes #298 a #300). Recusar aqui é o
        // que transforma isso em "não vendemos" em vez de "vendemos e devolvemos".
        return $temCampos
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

        $faltaCampo = $this->matriculaDe($alvo) === ''
            || $this->cartorioDe($alvo) === ''
            || trim((string) ($alvo['imovel_municipio'] ?? '')) === ''
            || trim((string) ($alvo['imovel_uf'] ?? '')) === '';

        if ($faltaCampo) {
            return 'A visualização de matrícula é pedida pelo imóvel, não pelo CPF/CNPJ. Informe cartório, '
                .'município, UF e número da matrícula. Se você só tem o imóvel, a fonte "Cartório e '
                .'matrícula do imóvel" descobre em qual cartório ele está registrado.';
        }

        // Antes da cotação: o bloqueio é certeza (está no nosso banco), a cotação é rede.
        if (($vigente = $this->pedidoVigente($alvo)) !== null) {
            return $this->motivoBloqueio($vigente);
        }

        // Antes de culpar o portal, checa a causa mais comum: o município não existe no cadastro do
        // ONR. "Não foi possível cotar agora, tente mais tarde" faz o usuário repetir o mesmo erro
        // de digitação a tarde inteira — foi assim que "Taquatiringa" passou.
        $uf = strtoupper(trim((string) ($alvo['imovel_uf'] ?? '')));
        $municipio = trim((string) ($alvo['imovel_municipio'] ?? ''));
        $cotacao = app(CotacaoRiDigital::class);
        $conhecidos = $cotacao->municipios($uf);

        if ($conhecidos !== [] && ! $this->municipioConhecido($municipio, $conhecidos)) {
            $parecido = $cotacao->municipioParecido($uf, $municipio);

            return "O município \"{$municipio}\" não existe no cadastro de cartórios do serviço de registro de imóveis em {$uf}."
                .($parecido !== null ? " Você quis dizer \"{$parecido}\"?" : '')
                .' Lembre que o município é o do CARTÓRIO onde a matrícula está registrada, que pode'
                .' não ser o do imóvel.';
        }

        return 'Não foi possível consultar a tabela de emolumentos deste cartório agora. Como o valor '
            .'é fixado por lei e varia por município, o pedido não é enviado sem o preço confirmado. '
            .'Tente novamente em alguns minutos ou confira se o cartório informado existe.';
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

        // Só a VISUALIZAÇÃO: o formulário dela lê > 7 caracteres como CNM (medido 21/11/2026); o do
        // inteiro teor aceita 8 dígitos, então a irmã não chama isto.
        if (($cnm = \App\Support\Consultas\MatriculaVm::recusa($this->matriculaDe($alvo))) !== null) {
            return $cnm;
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

    public function params(array $alvo): array
    {
        return $this->credencialRegistradores() + [
            'matricula' => $this->matriculaDe($alvo),
            // Inteiro, por contrato: 1 = 1º RI. Mandar "1º RI - SÃO PAULO" daria `607` faturado.
            'cartorio' => $this->cartorioDe($alvo),
            'municipio' => trim((string) ($alvo['imovel_municipio'] ?? '')),
            'uf' => strtoupper(trim((string) ($alvo['imovel_uf'] ?? ''))),
            'finalidade' => (string) $this->finalidadeDe($alvo),
        ];
    }

    /**
     * O `605` (timeout) desta fonte é AMBÍGUO: diz que a resposta não chegou, não que o cartório
     * deixou de processar. Retestar sozinho protocolaria outro ato e pagaria outro emolumento —
     * possivelmente pelo mesmo documento. Por isso a falha é estornada e a retomada é humana.
     *
     * ⚠️ Desde 2026-08-21 este texto é o ÚLTIMO recurso: o motor tenta reconciliar em
     * `matric/lista` antes de desistir ({@see reconciliarCorrelacao()}), e só cai aqui quando nem
     * a origem consegue dizer o que aconteceu. Quando ela diz, o desfecho é `mapearSucesso()`
     * (protocolou) ou {@see motivoNadaProtocolado()} (não protocolou).
     */
    public function motivoSemReteste(): string
    {
        return 'O cartório não respondeu a tempo e o valor foi devolvido ao seu saldo. Não repetimos '
            .'o pedido automaticamente porque cada tentativa gera uma cobrança do cartório, se o '
            .'pedido tiver sido registrado lá, você receberia a mesma matrícula duas vezes. Pode '
            .'pedir de novo quando quiser.';
    }

    /**
     * O `605` desta fonte NÃO é "órgão fora do ar".
     *
     * 🔴 Sintoma em produção (lote **#354**, visto pelo dono do produto em 2026-08-21): o card dizia
     * *"O órgão oficial responsável está fora do ar... Já tentamos algumas vezes automaticamente
     * sem retorno"*. As duas afirmações são falsas aqui:
     *
     * 1. o portal **respondeu** — foram os 540 s de timeout que estouraram, e a lista consultada
     *    minutos depois mostrou a conta viva;
     * 2. **ninguém tentou de novo**: `FonteNaoIdempotente` proíbe o reteste automático justamente
     *    porque cada tentativa protocola outro ato e paga outro emolumento (`tentativas: 0` no
     *    registro).
     *
     * Pior que o texto errado era o que ele apagava: a explicação real — dinheiro devolvido, por que
     * não repetimos sozinhos — ficava só em `error_message` e nunca chegava ao card. O cliente lia
     * "refaça mais tarde" sobre a fonte mais cara do catálogo, sem saber se já tinha pago por ela.
     *
     * O texto sai de `motivoSemReteste()`/`motivoNadaProtocolado()`, que já são a fonte única desta
     * frase — duplicá-lo aqui deixaria os dois divergirem na primeira edição.
     */
    public function diagnosticoDe(int $codigo, array $raw = []): ?array
    {
        if ($codigo !== 605) {
            return null;
        }

        // `_fontes_erro[chave].reconciliado` = a origem foi consultada e disse que NÃO protocolou.
        // Sem a marca, fica o texto que não promete o que ninguém verificou.
        $conferido = ($raw['reconciliado'] ?? false) === true;

        return [
            'rotulo' => $conferido ? 'Nada foi protocolado' : 'Cartório não respondeu a tempo',
            'texto' => $conferido ? $this->motivoNadaProtocolado() : $this->motivoSemReteste(),
            // Repetir é possível e legítimo — o que não pode é o sistema repetir SOZINHO. Mas a
            // decisão é do cliente, então o botão de reconsulta segue fora (`FonteNaoIdempotente`
            // já o remove em `RetryConsultaService`); aqui só se declara de quem é a bola.
            'reconsulta_util' => false,
            'responsavel' => 'origem',
        ];
    }

    /**
     * O pedido existe no portal, apesar do timeout?
     *
     * Fecha o buraco que o lote **#354** (2026-08-21) expôs: o `605` estourou o teto de 540 s — o
     * maior praticável, porque acima dele o worker mata o job e o `$tries = 3` do Laravel
     * protocolaria outro ato — e o motor estornou por presunção, sem perguntar a ninguém. Naquele
     * caso a presunção acertou (a lista, consultada à mão, mostrou que nada foi protocolado), mas o
     * outro desfecho tem preço: emolumento gasto, documento órfão, e um cliente pagando duas vezes
     * pela mesma matrícula quando pedir de novo.
     *
     * `matric/lista` custa R$ 0,20 e **não usa saldo do portal**: não protocola ato, não gera
     * emolumento. Por isso perguntar é sempre mais barato que qualquer um dos dois erros.
     *
     * O casamento conservador (matrícula + cartório + município/UF + janela do dia + protocolo
     * ainda sem dono) vive no {@see ReconciliacaoMatriculaOnr} — a conta no portal é uma só para
     * toda a carteira, e casar frouxo entregaria o documento de um cliente a outro.
     */
    /**
     * A credencial do portal, para quem reconcilia FORA de uma consulta.
     *
     * O trait é `protected` de propósito — credencial não é dado que circula. A exceção é o sweep
     * `consulta:reconciliar-cartorio`, que confere a fila inteira com uma chamada só e portanto
     * precisa da credencial sem ter um alvo em mãos. Devolve `[]` quando não configurada, e o
     * chamador tem que tratar isso como "não dá para conferir" — nunca como "nada foi protocolado".
     *
     * @return array{email?:string,senha?:string,tipo_login?:string}
     */
    public function credencialParaReconciliacao(): array
    {
        return $this->credencialRegistradores();
    }

    public function reconciliarPedido(array $alvo): array
    {
        $direta = \App\Services\Consultas\CaminhoDiretoResolver::certidaoDiretaDe($this->chave());
        if ($direta instanceof RegistradoresMatriculaDiretaFonte && $direta->pronta()) {
            // Conferência ligada: inclusive a ambiguidade de um pedido da revenda é lida sem custo.
            // Falha da leitura própria nunca consulta automaticamente a lista paga.
            return $direta->reconciliarPedido($alvo);
        }

        $credencial = $this->credencialRegistradores();

        if ($credencial === []) {
            return ['respondeu' => false, 'correlacao' => []];
        }

        $veredito = app(\App\Services\Consultas\Cartorio\ReconciliacaoMatriculaOnr::class)
            ->protocoloDe($this->contextoPedido($alvo), $credencial);

        return [
            'respondeu' => $veredito['respondeu'],
            // Mesma forma de `extrairCorrelacao()`: quem consome não precisa saber que veio da
            // lista e não do `data[0]` do pedido.
            'correlacao' => $veredito['protocolo'] === null
                ? []
                : ['numero_pedido' => $veredito['protocolo']],
        ];
    }

    /**
     * A origem confirmou que NÃO protocolou nada — a incerteza acabou.
     *
     * Diferente do `motivoSemReteste()`, aqui o cliente pode repetir sem risco de pagar dois
     * emolumentos, e dizer isso é o que evita que ele desista de um pedido legítimo.
     */
    public function motivoNadaProtocolado(): string
    {
        return 'O cartório não respondeu a tempo e o valor foi devolvido integralmente ao seu saldo. '
            .'Conferimos no portal do registro de imóveis: nenhum pedido foi protocolado e nenhum '
            .'emolumento foi cobrado, então pode pedir de novo sem risco de pagar duas vezes.';
    }

    /**
     * O pedido existia. O card sai `EM_EMISSAO`, com o protocolo à vista.
     *
     * `EM_EMISSAO` e não `SUCESSO` porque o documento ainda não está na mão: quem o entrega é a
     * etapa 2 (`matric/download`), agendada pela máquina de estados que o motor cria logo em
     * seguida. Selar `SUCESSO` aqui mostraria um card concluído sem PDF nenhum — o defeito que o
     * lote #301 já expôs no caminho normal.
     *
     * O protocolo entra em `identificadores` porque é por ele que se reconcilia um emolumento pago
     * e é o que o cartório pede no balcão.
     */
    public function blocoReconciliado(array $correlacao): array
    {
        $protocolo = trim((string) ($correlacao['numero_pedido'] ?? ''));

        return [$this->chave() => [
            'status_consulta' => 'EM_EMISSAO',
            'identificadores' => array_filter(['numero_pedido' => $protocolo], fn ($v) => $v !== ''),
            'mensagem' => 'O portal demorou a responder, mas o pedido foi protocolado no cartório'
                .($protocolo !== '' ? ' sob o protocolo '.$protocolo : '')
                .'. O emolumento já foi pago e a matrícula é entregue assim que o cartório liberar o '
                .'documento, não peça de novo, seria um segundo pedido cobrado pelo mesmo imóvel.',
        ]];
    }

    /**
     * O ONR recusa um segundo pedido da MESMA matrícula no MESMO cartório enquanto o anterior está
     * vigente — e a recusa vem como `620` faturado, que o motor classificaria como
     * `erro_participante` (não estornável). Medido em produção nos lotes #298 e #299 (2026-08-11):
     * R$ 44,00 cobrados duas vezes por um documento que nunca foi protocolado.
     *
     * O estorno aqui não é cortesia, é aritmética: R$ 23,08 dos R$ 44,00 são emolumento repassado
     * ao cartório, e a própria resposta declara que *"Não ocorreu nenhum desconto de créditos da sua
     * conta do Registradores/ONR nesta operação"*. Reter o valor seria cobrar por um emolumento que
     * ninguém pagou.
     *
     * 🔴 Casa por MENSAGEM. O mesmo `620` é usado para "portal sem saldo" (represa na fila de
     * crédito) e "cartório fora do ar" (falha comum) — três desfechos opostos sob um código só.
     *
     * O gatilho geral é a declaração do próprio ONR de que **não houve desconto de créditos**: ela
     * acompanha toda recusa que não protocolou ato nenhum (matrícula já pedida, matrícula
     * inexistente, dado do imóvel que o cartório não aceitou). Amarrar o estorno a uma frase
     * específica deixaria de fora as outras recusas — e a próxima cobrança indevida seria por um
     * texto que ainda não vimos, não por uma regra diferente.
     *
     * A ÚNICA exceção é o sem-saldo, que carrega a mesma declaração mas tem desfecho oposto: o
     * pedido do cliente está correto e nós é que não temos caixa, então ele é represado na fila de
     * crédito e sai quando o admin depositar. Estorná-lo mataria um pedido que ainda vai acontecer.
     */
    public function blocoDedupReembolsavel(array $raw): ?array
    {
        $erros = implode(' ', array_map('strval', (array) ($raw['errors'] ?? [])));

        // Sem-saldo é da fila de crédito, não do estorno. Conferido ANTES de qualquer outra coisa:
        // a resposta traz as duas frases juntas, e quem casar primeiro decide o destino do pedido.
        if (preg_match('/n[ãa]o h[áa] saldo suficiente/iu', $erros)) {
            return null;
        }

        if (! preg_match('/n[ãa]o ocorreu nenhum desconto de cr[ée]ditos/iu', $erros)) {
            return null;
        }

        // A recusa por pedido duplicado tem saída própria: o documento EXISTE, só não pode ser
        // pedido de novo — dizer "não foi possível" mandaria o cliente tentar outra vez.
        if (preg_match('/matr[íi]cula j[áa] foi solicitada/iu', $erros)) {
            return $this->bloco([
                // 🔴 `status_consulta`, não `status`: esta é uma fonte de DADO
                // (`FonteDadosInfoSimples`), e é essa a chave que o `ResultadoDetalhePresenter` lê.
                // Com a chave errada — copiada do irmão de CERTIDÃO, onde ela é a certa — o card do
                // estorno renderizava SEM NENHUM ITEM e a análise do lote o jogava em "sem fontes de
                // regularidade": o mesmo defeito de apresentação que o lote #301 expôs no sucesso.
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => 'Esta matrícula já foi pedida neste cartório e o registro anterior ainda '
                    .'está vigente, o cartório não aceita um segundo pedido no período. Nada foi '
                    .'protocolado e o valor voltou integralmente para o seu saldo. Use o documento do '
                    .'pedido anterior; se não tiver acesso a ele, fale com o suporte para recuperá-lo.',
            ]);
        }

        // Demais recusas: repassa o motivo do cartório, que é mais específico que qualquer texto
        // nosso ("matrícula não localizada", "imóvel de outra comarca"...).
        $motivo = trim((string) (collect((array) ($raw['errors'] ?? []))
            ->first(fn ($e) => ! preg_match('/n[ãa]o ocorreu nenhum desconto/iu', (string) $e)) ?? ''));

        return $this->bloco([
            'status_consulta' => 'INDISPONIVEL',
            'mensagem' => 'O cartório recusou este pedido'.($motivo !== '' ? ': '.rtrim($motivo, '.') : '')
                .'. Nada foi protocolado e o valor voltou integralmente para o seu saldo, confira o '
                .'número da matrícula, o cartório e o município antes de tentar de novo.',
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
            'Matrícula %s: %sº RI de %s/%s',
            $this->matriculaDe($alvo) ?: '?',
            $this->cartorioDe($alvo) ?: '?',
            trim((string) ($alvo['imovel_municipio'] ?? '')) ?: '?',
            strtoupper(trim((string) ($alvo['imovel_uf'] ?? ''))) ?: '?',
        );
    }

    /**
     * Estimativa, nunca promessa: o emolumento é fixado por lei estadual e varia por MUNICÍPIO
     * (ISS). Em 2026-08-11 o cartório cobrou R$ 23,08 onde a tabela pública dizia R$ 22,67 — por
     * isso o número serve para o admin dimensionar o depósito, não para cobrar o cliente.
     */
    public function custoEstimadoReais(array $alvo): float
    {
        return (float) config('consultas.registradores.emolumento_estimado_visualizacao', 25.00);
    }

    public function blocoRepresado(): array
    {
        return [
            'status' => self::STATUS_REPRESADO,
            'mensagem' => 'Pedido registrado e aguardando o cartório ser acionado. Não é preciso '
                .'refazer: assim que a fila for liberada, a matrícula é protocolada e você recebe o '
                .'documento. Nenhum emolumento foi cobrado ainda.',
        ];
    }

    // ---------------------------------------------------------------- etapa 2

    public function slugObter(array $alvo): string
    {
        return 'registradores/matric/download';
    }

    public function extrairCorrelacao(array $data): array
    {
        $numero = trim((string) ($data['numero_pedido'] ?? ''));

        // Pedido pago esperando crédito nosso no ONR (EsperaCaixaOnr): ainda sem protocolo, mas com
        // intenção gravada, que o robô retoma. Não é pedido cego.
        if ($numero === '' && ($data['_aguardando_caixa'] ?? false) === true && isset($data['_pedido_vm_id'])) {
            return ['aguardando_caixa' => true, '_pedido_vm_id' => (int) $data['_pedido_vm_id']];
        }

        // Sem protocolo não há etapa 2 possível — e, pior, não haveria como saber se o emolumento
        // foi pago. Devolver vazio faz o motor tratar como falha em vez de abrir pedido cego.
        return $numero === '' ? [] : ['numero_pedido' => $numero];
    }

    public function paramsObter(array $alvo, array $correlacao): array
    {
        return $this->credencialRegistradores() + [
            'numero_pedido' => (string) ($correlacao['numero_pedido'] ?? ''),
        ];
    }

    public function mapearObter(array $data): array
    {
        // `matric/download` não usa saldo do portal: o emolumento já saiu no pedido. Repetir esta
        // etapa custa só a chamada da InfoSimples, nunca outro emolumento.
        $pronta = ($data !== []) && ($this->urlDocumentoDe($data) !== null || $this->conteudoDe($data) !== null);

        return [
            'pronta' => $pronta,
            'bloco' => $pronta ? $this->mapearSucesso($data) : [],
        ];
    }

    /** Visualização é imediata no portal; 1 minuto é folga para o pedido assentar. */
    public function prazoInicialMinutos(): int
    {
        return 1;
    }

    /** Cada verificação é chamada PAGA à InfoSimples — o intervalo cresce para não torrar margem. */
    public function intervaloVerificacaoMinutos(int $tentativa): int
    {
        return match (true) {
            $tentativa <= 1 => 2,
            $tentativa <= 3 => 10,
            $tentativa <= 5 => 30,
            default => 120,
        };
    }

    public function maxVerificacoes(): int
    {
        return 8;
    }

    // ---------------------------------------------------------------- mapeamento

    /**
     * 🔴 A etapa 1 NÃO entregou a matrícula — ela só protocolou.
     *
     * A base carimba `SUCESSO` + `comprovante` com o `site_receipt`, que no `matric/pedido` é um
     * print da tela do portal. Lote #774 (2026-09-25): o card disse "concluído" e o botão abriu esse
     * print no lugar da matrícula até a etapa 2 (`matric/download`) chegar. É o mesmo override da
     * {@see RegistradoresCertidaoFonte::normalizar()}.
     *
     * O discriminador é o `numero_pedido`, que só vem na etapa 1; a etapa 2 não passa por aqui
     * (o `CertidaoPedidoService` chama `mapearObter()`).
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $protocolo = trim((string) ($raw['data'][0]['numero_pedido'] ?? ''));

        if ($status === 'sucesso' && $protocolo === '' && ($raw['data'][0]['_aguardando_caixa'] ?? false) === true) {
            return [$this->chave() => self::blocoAguardandoCaixa('A matrícula')];
        }

        if ($status !== 'sucesso' || $protocolo === '') {
            return parent::normalizar($raw, $status);
        }

        return [$this->chave() => [
            'status_consulta' => 'EM_EMISSAO',
            'identificadores' => ['numero_pedido' => $protocolo],
            'consultado_em' => $raw['header']['requested_at'] ?? null,
            'mensagem' => 'Pedido protocolado no cartório sob o número '.$protocolo.'. A matrícula '
                .'aparece aqui assim que o cartório liberar o documento, normalmente em minutos. '
                .'Não é preciso pedir de novo: um segundo pedido da mesma matrícula é recusado pelo '
                .'cartório. Se a entrega falhar, o valor volta integralmente para o seu saldo.',
        ]];
    }

    /**
     * Pedido pago esperando crédito nosso no ONR. O cliente não lê sobre o nosso crédito (decisão de
     * 25/09/2026, mantida em 10/12): só que o pedido foi recebido e que o valor volta se não sair.
     */
    public static function blocoAguardandoCaixa(string $documento): array
    {
        return [
            'status_consulta' => 'EM_EMISSAO',
            'identificadores' => [],
            'consultado_em' => now()->toIso8601String(),
            'mensagem' => 'Pedido recebido e na fila do cartório. '.$documento.' aparece aqui assim que '
                .'o cartório liberar o documento. Não é preciso pedir de novo. Se a entrega falhar, o valor '
                .'volta integralmente para o seu saldo.',
        ];
    }

    protected function mapearSucesso(array $data): array
    {
        return [
            'identificadores' => array_filter([
                'numero_pedido' => $data['numero_pedido'] ?? null,
                'matricula' => $data['matricula'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
            // A ENTREGA é este PDF, e `comprovante` fica no TOPO do bloco de propósito: é de lá que
            // `CertidaoPedidoService::finalizar()` arquiva os bytes e que
            // `ResultadoDetalhePresenter::comprovanteUrl()` monta o link do card. Enfiado dentro de
            // `dados` o pedido seria pago, o card renderizaria — e o documento sumiria com a URL,
            // que expira em 7 dias. Medido em 2026-08-11 (pedido VM030132758): o `download` devolve
            // só `informacoes_conta` + `site_receipt`, nenhum campo de texto.
            'comprovante' => $this->urlDocumentoDe($data),
            'dados' => array_filter([
                'conteudo' => $this->conteudoDe($data),
                'cartorio' => $data['cartorio'] ?? null,
                'municipio' => $data['municipio'] ?? ($data['cidade'] ?? null),
                'uf' => $data['uf'] ?? ($data['estado'] ?? null),
            ], fn ($v) => $v !== null && $v !== '' && $v !== []),
            // O aviso de fé pública NÃO fica aqui: `mensagem` é renderizada em itálico cinza no
            // rodapé do card, a tipografia mais apagada da tela para a informação mais cara de
            // errar. Ele vive em `ResultadoDetalhePresenter::NOTA_FONTE_DADOS`, no bloco azul.
            'mensagem' => 'Visualização de matrícula obtida junto ao registro de imóveis.',
        ];
    }

    /**
     * A entrega real da visualização: URL do PDF da matrícula.
     *
     * 🔴 **A URL EXPIRA** — medido em 2026-08-11, validade de 7 dias (assinada até 18/08). Guardar a
     * URL no resultado e mostrá-la ao cliente semanas depois entrega link morto de um documento que
     * já custou emolumento. Quem consumir esta fonte tem que arquivar os bytes na hora, pelo
     * `ComprovanteArquivador` (mesmo caminho do `CertidaoPedidoService::finalizar()`).
     *
     * Nome próprio (e não o `comprovanteDe()` da base) porque a forma do argumento é outra: a base
     * recebe o `raw` inteiro e procura em `data[0].site_receipt`/`site_receipts[]`; aqui a etapa 2
     * já entrega o `data[0]` desmontado pelo motor.
     */
    private function urlDocumentoDe(array $data): ?string
    {
        $url = trim((string) ($data['site_receipt'] ?? ''));

        return $url === '' ? null : $url;
    }

    /**
     * Corpo da matrícula em TEXTO — que, medido, não existe.
     *
     * O `200` real de 2026-08-11 trouxe apenas `informacoes_conta` e `site_receipt`, e o PDF é
     * **imagem escaneada** (1759×2374 em cinza, sem camada de texto): `pdftotext` só extrai a tarja
     * "SOLICITADO POR". Consequência de produto: buscar dentro da matrícula (nome de proprietário,
     * ônus) exige OCR, não é só ler um campo. As candidatas ficam como rede para o caso de algum
     * cartório devolver texto, mas o caminho normal é o `comprovanteDe()`.
     */
    private function conteudoDe(array $data): ?string
    {
        foreach (self::CANDIDATAS_CONTEUDO as $chave) {
            $valor = trim((string) ($data[$chave] ?? ''));
            if ($valor !== '') {
                return $valor;
            }
        }

        return null;
    }

    // ---------------------------------------------------------------- bloqueio conhecido

    /**
     * Gate de venda: responde ANTES de debitar, com o alvo cru que o usuário digitou.
     *
     * Vale para a conta PJ inteira — o pedido anterior pode ser de outro cliente.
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

        return \App\Services\Consultas\Cartorio\CaixaOnr::recusar($emolumento === null ? null : (float) $emolumento, 'visualização de matrícula');
    }

    /** Pedido vigente deste imóvel na nossa conta PJ, ou `null` se a venda está livre. */
    private function pedidoVigente(array $alvo): ?\App\Models\CartorioDocumentoPedido
    {
        return app(RegistroPedidosCartorio::class)->vigente($this->chave(), [
            'matricula' => $this->matriculaDe($alvo),
            'cartorio' => $this->cartorioDe($alvo),
            'municipio' => trim((string) ($alvo['imovel_municipio'] ?? '')),
            'uf' => strtoupper(trim((string) ($alvo['imovel_uf'] ?? ''))),
        ]);
    }

    /**
     * 🔴 Sem dizer QUEM pediu. O bloqueio é da conta PJ compartilhada, então o pedido anterior pode
     * ser de outro cliente — informar isso vazaria a carteira de um usuário para outro. O texto
     * cobre os dois casos: se foi a própria conta, o PDF está em Meus Arquivos; se não foi, o que
     * importa é a data em que libera.
     */
    private function motivoBloqueio(\App\Models\CartorioDocumentoPedido $vigente): string
    {
        $liberaEm = $vigente->observado_em
            ->copy()
            ->addDays(app(RegistroPedidosCartorio::class)->janelaDias())
            ->format('d/m/Y');

        return 'Esta matrícula já foi pedida nesta plataforma em '
            .$vigente->observado_em->format('d/m/Y')
            .' e o cartório recusa um segundo pedido enquanto o anterior está vigente, a recusa é '
            .'cobrada pela origem e não entrega documento nenhum, então não enviamos. Se o pedido saiu '
            .'da sua conta, o PDF já está em Meus Arquivos. Caso contrário, tente a partir de '
            .$liberaEm.'. Para um documento com fé pública, peça a certidão de inteiro teor, que é '
            .'outro produto do cartório e não esbarra neste bloqueio.';
    }

    // ---------------------------------------------------------------- contexto do alvo

    /**
     * Congela o IMÓVEL pedido e o preço cotado no instante da etapa 1.
     *
     * A etapa 2 (`matric/download`) devolve só `informacoes_conta` + `site_receipt` — medido no
     * `200` real do lote #301. Sem este congelamento o resultado final não sabe de qual imóvel é o
     * PDF que custou R$ 44,00, e o bloqueio de duplicata do ONR (por matrícula+cartório, válido
     * para a nossa conta PJ inteira) fica impossível de reconciliar.
     *
     * A quebra do preço entra porque **o emolumento é repasse ao cartório**: o advogado repassa esse
     * valor ao cliente dele e a nota precisa separá-lo da nossa taxa. A tabela é estadual e muda por
     * ato do estado — vale o valor do dia do pedido, não o de hoje.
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
        ], fn ($v) => $v !== '');

        // Cotação já está em cache (7 dias) desde a precificação do débito — aqui é leitura barata.
        // `null` (portal fora, município fora do cadastro) não pode derrubar o pedido: o documento
        // já foi pago, e um card sem a quebra do preço é muito melhor que um pedido perdido.
        $preco = $cartorio !== ''
            ? app(PrecoDocumentoCartorio::class)->detalharPreco(
                $uf,
                $municipio,
                (int) $cartorio,
                alvo: $alvo,
            )
            : null;

        if ($preco !== null) {
            $contexto['preco'] = $preco;
        }

        return $contexto;
    }

    /**
     * Devolve ao bloco final o que a etapa 2 não trouxe: identificação do imóvel, protocolo do
     * cartório e a quebra do preço.
     *
     * `status_consulta` vai explícito: sem ele o `ResultadoDetalhePresenter` classificava o bloco
     * pelo conteúdo, e um card sem item preenchido fazia a análise do lote anunciar "1 sem fontes de
     * regularidade" ao lado do selo SUCESSO (lote #301).
     *
     * Os valores da ETAPA 2 têm precedência sobre os congelados: se algum cartório passar a devolver
     * o número da matrícula, ele é a fonte mais autorizada que o campo digitado na tela.
     */
    public function enriquecerBloco(array $bloco, array $contexto, array $correlacao): array
    {
        $dados = (array) ($bloco['dados'] ?? []);
        $ids = (array) ($bloco['identificadores'] ?? []);

        $bloco['identificadores'] = array_filter([
            // O protocolo é por onde se reconcilia um emolumento pago — e é o que o cartório pede
            // no balcão. Vinha da etapa 1 e morria no banco: nunca chegou ao card.
            'numero_pedido' => $ids['numero_pedido'] ?? ($correlacao['numero_pedido'] ?? null),
            'matricula' => $ids['matricula'] ?? ($contexto['matricula'] ?? null),
        ], fn ($v) => $v !== null && $v !== '');

        $bloco['dados'] = array_filter([
            'conteudo' => $dados['conteudo'] ?? null,
            // Rótulo legível em vez do inteiro do contrato: "1" sozinho não é endereço de nada.
            'cartorio' => $dados['cartorio'] ?? $this->rotuloCartorio($contexto),
            'municipio' => $dados['municipio'] ?? ($contexto['municipio'] ?? null),
            'uf' => $dados['uf'] ?? ($contexto['uf'] ?? null),
            // Só o TOTAL. A quebra emolumento/serviço fica no `alvo_contexto` do pedido — o bloco
            // vira card E export, e a divisão do preço não é informação de cliente.
            'total_pago' => $this->valorBr($contexto['preco']['total'] ?? null),
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);

        $bloco['status_consulta'] = 'SUCESSO';

        return $bloco;
    }

    /** "1º RI de Taquaritinga/SP" — o que um humano usa para achar o cartório. */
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

    private function matriculaDe(array $alvo): string
    {
        return trim((string) ($alvo['imovel_matricula'] ?? ''));
    }

    /** Só dígitos: o contrato exige inteiro, e "1º" ou "01" vindos da tela viram `607` faturado. */
    private function cartorioDe(array $alvo): string
    {
        $digitos = preg_replace('/\D/', '', (string) ($alvo['imovel_cartorio'] ?? ''));

        return ltrim((string) $digitos, '0');
    }

    protected function finalidadeDe(array $alvo): int
    {
        $informada = (int) ($alvo['imovel_finalidade'] ?? 0);

        // Fora de 1..3 cai no padrão; `3` só passa se veio explícito do alvo, porque é a declaração
        // de titularidade e o sistema não pode afirmá-la em nome do cliente.
        if (in_array($informada, [1, 2, 3], true)) {
            return $informada;
        }

        $padrao = (int) config('consultas.registradores.finalidade_padrao', self::FINALIDADE_INVESTIGACAO_IMOVEL);

        return in_array($padrao, [1, 2], true) ? $padrao : self::FINALIDADE_INVESTIGACAO_IMOVEL;
    }
}
