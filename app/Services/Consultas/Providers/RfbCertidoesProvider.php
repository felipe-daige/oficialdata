<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Rfb\CertidaoPdf;
use App\Services\Consultas\Rfb\CertidoesFila;
use App\Services\Rpa\EstadoLeitura;
use App\Support\Cno;
use App\Support\PdfTexto;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Certidões da Receita Federal direto de `servicos.receitafederal.gov.br` — no lugar da revenda InfoSimples.
 *
 * 🟢 **Transporte desde 22/12/2026: a fila do atendente do CIB** ({@see CertidoesFila}). A porta da tela
 * recusa Chrome limpo com `023` (era o que derrubou o robô antigo do rpa-1) e abre sem desafio no Chrome do
 * CIB, logado no portal com o e-CNPJ. O contrato de resposta é o mesmo do robô antigo, então as regras de
 * desfecho abaixo não mudaram. Medição: docs/provedores/receita-federal/cnd-federal.md.
 *
 * 🟢 **Atende QUATRO alvos da mesma SPA** (`params['tipo']`), e é por isso que a classe se chama pelo
 * provedor e não pela certidão: `PJ` e `PF` são a CND Federal ({@see CndFederalDiretaFonte}); `OBRA`
 * é a Certidão de Regularidade Fiscal de Obra ({@see \App\Services\Consultas\Fontes\CndObraFonte}),
 * que entra pelo CNO + aferição e é a linha A52 do checklist de imóvel urbano; `ITR` é a certidão de
 * imóvel rural ({@see \App\Services\Consultas\Fontes\NirfImovelDiretaFonte}, 24/12/2026), pelo NIRF/CIB. Mesmo host, mesmo
 * captcha, mesma fila, mesmos desfechos — muda a rota da SPA e um campo de formulário.
 *
 * Molde do {@see RpaCndtProvider} (mesma casa: `RpaClient` injetado, `RespostaProvider` na saída),
 * com três diferenças que valem registro:
 *
 *  1. **Custo ZERO.** Não há provedor no meio e a origem não cobra emissão, então `price` é sempre
 *     `0.0` e `billable` sempre `false` — inclusive no sucesso. É a única fonte assim.
 *  2. **O captcha é invisível e resolvido pelo PRÓPRIO navegador**, não por OCR: não há imagem para
 *     mandar a solucionador. O contêiner retenta até a origem aceitar, e retentar não custa nada.
 *  3. **A porta é probabilística**, então "não passou" é o caminho normal, não exceção. Nunca vira
 *     veredito e nunca cobra.
 *
 * 🔴 **SEM FALLBACK — decisão de produto (2026-09-04).** O fallback para a revenda existiu por
 * algumas horas e foi REMOVIDO a pedido do Felipe: o objetivo desta fonte é independência do
 * provedor, e uma rede paga por baixo devolve a dependência que ela veio eliminar. Se o robô não
 * entrega, o desfecho é honesto — nada de certidão, nada de cobrança.
 *
 * ⚠️ Não recolocar sem decisão explícita. Se um dia voltar, o histórico do que foi medido está em
 * `docs/provedores/receita-federal/cnd-federal.md`.
 *
 * 🔴 **Três desfechos, e a diferença entre eles é dinheiro e reputação:**
 *
 *  - **PDF na mão** → `sucesso`, com o tipo que a ORIGEM declarou (`Negativa`, `Positiva com
 *    efeitos de negativa`, `Positiva`). Repassado como veio: colapsar os três em dois apaga a
 *    situação real de quem tem débito com exigibilidade suspensa.
 *  - **`SemDireitoCertidao`** → `indeterminado`. É o **`611` da InfoSimples**: a origem diz que os
 *    dados dela são insuficientes para emitir pela Internet — **não** diz que há débito. Medido em
 *    2026-09-03 num CNPJ que TINHA certidão válida publicada e ainda assim teve a emissão online
 *    recusada. Traduzir isso em "Positiva" acusaria de dívida quem está regular — é literalmente o
 *    bug do `certidao_tcu` de 2026-07-29 (regra dura do CLAUDE.md).
 *  - **Robô não entregou** (captcha, cadência, timeout, qualquer coisa) → `retry` **com bloco**,
 *    sem cobrar. `retry` porque é o status que ESTORNA; o bloco (produzido em
 *    `CndFederalDiretaFonte::normalizar`) é o que faz o card aparecer dizendo que não concluiu.
 *    Sem ele a fonte sumia da tela e o cliente esperava minutos por um resultado que não a
 *    mencionava.
 *
 * ⚠️ **CONSULTAR PODE SER EMITIR.** Quando não há certidão válida no período, o contêiner emite uma
 * nova — documento real, com código de autenticidade e 180 dias de validade. Não há dry-run.
 *
 * ⚠️ **Exige Google Chrome em amd64 no nó de RPA** — satisfeito pelo contêiner padrão desde
 * 2026-09-06, quando a produção virou `x86_64`. Com o chromium do Debian em arm64 o placar é
 * 0/120; com o `.deb` oficial do Google em amd64, 8/10 — a diferença é o binário, e o Google não
 * publica Chrome para Linux arm64. Contrato e medições: `docs/provedores/receita-federal/cnd-federal.md`.
 */
class RfbCertidoesProvider implements ConsultaProvider
{
    /** A origem devolve isto quando se recusa a emitir por dado insuficiente. É o `611`. */
    private const SEM_DIREITO = 'SemDireitoCertidao';

    /**
     * A situação cadastral do contribuinte/obra impede a emissão. Como o `611`: resposta definitiva
     * da origem, e **nunca** veredito sobre dívida.
     */
    private const SITUACAO_IMPEDITIVA = 'SituacaoCadastralImpeditiva';

    /**
     * Desfechos em que a origem RECUSA o identificador que o cliente informou — o CNO não existe no
     * cadastro, ou aquela aferição foi cancelada.
     *
     * 🔴 Viram `erro_participante`, e não `retry`: retentar devolve a mesma frase, e devolver
     * `retry` faria o motor gastar outras dezenas de minutos de robô contra uma resposta que já
     * chegou. `erro_participante` é literalmente a classe de "alguém respondeu recusando os dados do
     * alvo" — a mesma que o lote fora da base do GeoSampa usa.
     *
     * ⚠️ Nenhum dos dois diz nada sobre débito da obra. Sem documento não há veredito.
     */
    private const IDENTIFICADOR_RECUSADO = ['NaoCadastrado', 'AfericaoCancelada', 'DataNascimentoDiferente'];

    /**
     * Códigos que precisam de MÃO HUMANA — viram `fatal`, que estorna e alerta.
     *
     * `032` é contrato da API que mudou; `SELETOR_AUSENTE`/`FORMA_INESPERADA` são a tela da origem
     * que mudou. Nos três casos insistir não adianta e o silêncio esconde o conserto. Todo o resto
     * (captcha, cadência, timeout) é transitório e vira `retry`.
     */
    private const EXIGE_HUMANO = ['032', 'SELETOR_AUSENTE', 'FORMA_INESPERADA'];

    public function __construct(private ?CertidoesFila $fila = null) {}

    private function fila(): CertidoesFila
    {
        return $this->fila ??= app(CertidoesFila::class);
    }

    public function nome(): string
    {
        return 'rfb_certidoes';
    }

    /**
     * @param  array{ni?:string, tipo?:'PJ'|'PF'|'OBRA'|'ITR', nascimento?:string, afericao?:string, teto?:int}  $params
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $tipo = strtoupper((string) ($params['tipo'] ?? 'PJ'));
        // O número do imóvel rural (NIRF/CIB) aceita letras na tela da origem; os outros três são só dígitos.
        $documento = $tipo === 'ITR'
            ? strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', (string) ($params['ni'] ?? '')))
            : preg_replace('/\D/', '', (string) ($params['ni'] ?? ''));
        $nascimento = $params['nascimento'] ?? null;

        // 🔴 A OBRA é o terceiro tipo desta SPA, e a checagem dela é OUTRA: 12 dígitos com dígito
        // verificador próprio (`App\Support\Cno`), não 11/14. Conferir aqui é o que impede uma
        // corrida de dezenas de minutos contra o hCaptcha para a origem responder "não cadastrado"
        // no fim — é a mesma checagem que a tela da Receita faz antes de habilitar o botão.
        if ($tipo === 'OBRA') {
            if (! Cno::valido($documento)) {
                return new RespostaProvider('fatal', 422, ['_faltando' => 'cno'],
                    'A Certidão de Obra não chegou a ser pedida: o CNO informado não passou no dígito verificador.',
                    billable: false, price: 0.0);
            }
        } elseif ($tipo === 'ITR') {
            // Imóvel rural (24/12/2026): a tela `#/home/cib` exige 8 caracteres. Conferir aqui evita a
            // corrida contra o captcha para ouvir "não cadastrado" no fim.
            if (preg_match('/^[A-Z0-9]{8}$/', $documento) !== 1) {
                return new RespostaProvider('fatal', 422, ['_faltando' => 'cib'],
                    'A certidão de imóvel rural não chegou a ser pedida: o NIRF ou CIB informado não tem 8 caracteres.',
                    billable: false, price: 0.0);
            }
        } elseif (strlen($documento) !== 11 && strlen($documento) !== 14) {
            // Defeito nosso (o alvo chegou ao motor sem documento): `fatal`, nunca
            // `erro_participante` — essa é a única classe que não devolve o valor.
            return new RespostaProvider('fatal', 422, ['_faltando' => 'documento'],
                'A CND Federal não chegou a ser pedida: o alvo veio sem CPF/CNPJ válido.',
                billable: false, price: 0.0);
        }

        // A origem exige nascimento para PF — a tela `#/home/cpf` tem um segundo campo obrigatório,
        // e sem ele o formulário não submete NEM RECLAMA. Barrar aqui evita queimar o teto inteiro
        // de tentativas contra um erro que nenhuma retentativa conserta.
        if ($tipo === 'PF' && blank($nascimento)) {
            return new RespostaProvider('fatal', 422, ['_faltando' => 'data_nascimento'],
                'A emissão direta na Receita para CPF exige a data de nascimento do titular.',
                billable: false, price: 0.0);
        }

        // 🔴 O robô roda UMA VEZ por alvo, por janela — a segunda execução encerra na hora.
        //
        // O `ProcessarConsultaJob` retenta fonte que devolveu `retry`, e o worker ainda roda com
        // `--tries=3`: são várias oportunidades de repetir. Sem esta trava, um alvo que o robô não
        // consegue custa 540 s por volta e ~10 min por execução — foi o que prendeu o lote 555
        // (2026-09-04) e derrubou a fonte no dia em que entrou.
        //
        // Encerrar agora custa nada e mantém o desfecho honesto: sem cobrança, sem veredito sobre o
        // contribuinte, e o cliente descobre em segundos em vez de minutos.
        //
        // Chave por DOCUMENTO e TTL curto: outro cliente pedindo o mesmo CNPJ depois da janela
        // merece a tentativa gratuita.
        //
        // ⚠️ O TIPO entra na chave porque a mesma classe atende três alvos desde 2026-09-09. Sem
        // ele, um CNO de 12 dígitos e um documento de 12 dígitos compartilhariam a pendura — e,
        // pior, a obra herdaria o cooldown da certidão do dono dela.
        $jaFalhou = "rfb_certidoes:falhou:{$tipo}:{$documento}";

        if (Cache::get($jaFalhou)) {
            Log::info('rfb-certidoes: robô já falhou para este alvo nesta janela, encerrando sem repetir', [
                'tipo' => $tipo,
                'documento' => $documento,
            ]);

            return $this->naoConcluiu('COOLDOWN');
        }

        $r = $this->fila()->emitir(
            $documento,
            $tipo,
            $nascimento,
            $tipo === 'OBRA' ? Cno::afericao($params['afericao'] ?? null) : null,
        );

        if (($r['estado'] ?? '') === EstadoLeitura::SUCESSO->value && filled($r['pdf'] ?? null)) {
            return $this->sucesso($r, $tipo, $documento, $params['afericao'] ?? null);
        }

        $codigo = (string) ($r['codigo'] ?? 'DESCONHECIDO');

        // 611: a origem não emitiu por dados insuficientes. Resposta DEFINITIVA dela sobre este
        // alvo — retentar não muda —, mas não é veredito sobre o contribuinte.
        if ($codigo === self::SEM_DIREITO) {
            return new RespostaProvider('indeterminado', 200, [
                'mensagem' => (string) ($r['mensagem'] ?? 'A Receita Federal não conseguiu emitir a certidão pela Internet.'),
            ], null, billable: false, price: 0.0);
        }

        // Mesma família do `611`: a origem não emite, e o motivo é o cadastro — não a dívida.
        if ($codigo === self::SITUACAO_IMPEDITIVA) {
            return new RespostaProvider('indeterminado', 200, [
                'mensagem' => (string) ($r['mensagem'] ?? 'A situação cadastral impede a emissão da certidão pela Internet.'),
            ], null, billable: false, price: 0.0);
        }

        // 🔴 O identificador que o cliente informou foi RECUSADO pela origem (CNO não cadastrado,
        // aferição cancelada). Resposta definitiva sobre o alvo, sem documento e sem veredito —
        // retentar só gastaria robô para ouvir a mesma coisa.
        if (in_array($codigo, self::IDENTIFICADOR_RECUSADO, true)) {
            return new RespostaProvider('erro_participante', 200, [
                '_codigo' => $codigo,
                'mensagem' => (string) (filled($r['mensagem'] ?? null) ? $r['mensagem'] : match ($codigo) {
                    'NaoCadastrado' => $tipo === 'ITR'
                        ? 'A Receita Federal não encontrou este imóvel rural (NIRF/CIB) no cadastro.'
                        : 'A Receita Federal não encontrou este CNO no cadastro de obras.',
                    'DataNascimentoDiferente' => 'A data de nascimento informada não confere com a do CPF na Receita Federal.',
                    default => 'A aferição informada para esta obra está cancelada.',
                }),
            ], null, billable: false, price: 0.0);
        }

        // Defeito NOSSO ou veredito da origem: não há o que a fonte paga resolva.
        if (in_array($codigo, self::EXIGE_HUMANO, true)) {
            return $this->daFalhaDoContainer($r);
        }

        // Marca o alvo: a reexecução do job encerra na hora em vez de gastar outros 9 minutos.
        Cache::put($jaFalhou, 1, (int) config('consultas.cnd_federal_direta.cooldown_falha', 900));

        Log::info('rfb-certidoes: robô não entregou', [
            'tipo' => $tipo,
            'codigo' => $codigo,
            'tentativas' => $r['tentativas'] ?? null,
        ]);

        return $this->naoConcluiu($codigo, $r['tentativas'] ?? null);
    }

    /**
     * O robô não entregou — e não há para onde desviar, por decisão de produto.
     *
     * 🔴 **`retry`, e não `indeterminado`, e a diferença é DINHEIRO.** `ResultadoFonte::
     * ehFalhaEstornavel()` lista `fatal` e `retry`, **não** `indeterminado`: trocar o status para
     * "ficar bonito na tela" faria o cliente PAGAR por uma consulta que não entregou certidão.
     *
     * A visibilidade vem por outro caminho — `CndFederalDiretaFonte::normalizar()` produz um bloco
     * para o status `retry`, e é ele que faz o card aparecer dizendo que a emissão não concluiu.
     * Sem o bloco a fonte SUMIA do resultado, e o cliente esperava minutos por uma tela que não
     * mencionava a certidão (lote 564, 2026-09-04). Status resolve estorno; bloco resolve tela.
     */
    private function naoConcluiu(string $codigo, mixed $tentativas = null): RespostaProvider
    {
        return new RespostaProvider('retry', 0, [
            '_codigo' => $codigo,
            '_tentativas' => $tentativas,
            'mensagem' => 'A emissão direta na Receita não concluiu desta vez. Nada foi cobrado, '
                .'tente novamente em alguns minutos.',
        ], 'A Receita não liberou a emissão desta vez. O valor não foi cobrado.',
            billable: false, price: 0.0);
    }

    /**
     * PDF na mão. O `raw` é PLANO, sem o envelope `data[0]`.
     *
     * ⚠️ Difere do `RpaCndtProvider` de propósito. Lá o `data[0]` imita a InfoSimples porque a
     * `CndtFonte` é COMPARTILHADA — o mesmo `mapearSucesso` lê a revenda e o robô. Aqui a
     * `CndFederalDiretaFonte` existe só para este caminho e lê o array plano; envelopar seria
     * inventar uma casca que ninguém desembrulha.
     *
     * @param  array<string, mixed>  $r
     */
    private function sucesso(array $r, string $tipo, string $ni, ?string $afericao): RespostaProvider
    {
        $certidao = (array) ($r['certidao'] ?? []);

        // 🔴 A emissão nova devolve o PDF sem tipo (medido em 22/12/2026). O robô reconsulta; se a
        // reconsulta falhou, o tipo sai do texto do próprio PDF. Sem nenhum dos dois, fica sem tipo, e a
        // fonte diz INDETERMINADO: nunca "Negativa" por suposição.
        if (blank($certidao['tipoCertidao'] ?? null)) {
            $lido = $this->lerPdf((string) $r['pdf']);
            $certidao['tipoCertidao'] = $lido['tipo'];
            $certidao['numeroControle'] ??= $lido['codigo'];
            $certidao['dataValidade'] ??= $lido['validade'];
        }

        return new RespostaProvider('sucesso', 200, [
            // 🔴 A obra é identificada pelo par CNO + aferição, e ele é ECOADO da entrada porque a
            // origem não o repete na resposta. Sem isto o card da certidão sairia sem dizer DE QUAL
            // obra ele fala — e o cliente que consultou três obras no mesmo lote não teria como
            // distinguir os documentos.
            'cno' => $tipo === 'OBRA' ? $ni : null,
            // Mesmo motivo para o imóvel rural: a origem não repete o número na resposta.
            'cib' => $tipo === 'ITR' ? $ni : null,
            'afericao' => $tipo === 'OBRA' ? $afericao : null,
            // 🔴 O tipo vai como a ORIGEM declarou. "Positiva com efeitos de negativa" NÃO é
            // "Negativa": é débito com exigibilidade suspensa, e quem lê um parecer precisa saber a
            // diferença.
            'tipo' => $certidao['tipoCertidao'] ?? null,
            'nome' => $r['nome'] ?? null,
            'certidao_codigo' => $certidao['numeroControle'] ?? null,
            'emissao_data' => $certidao['dataEmissao'] ?? null,
            'data_validade' => $certidao['dataValidade'] ?? null,
            'situacao' => $certidao['situacao'] ?? null,
            // `segunda-via` (a certidão já existia) ou `emissao` (emitimos uma nova). Serve de
            // trilha: só o segundo cria documento novo na Receita.
            'via' => $r['via'] ?? null,
            'tentativas' => $r['tentativas'] ?? null,
            // Lido e APAGADO pelo job depois de arquivar o arquivo — nunca chega ao banco.
            'pdf' => $r['pdf'],
        ], null, billable: false, price: 0.0);
    }

    /** @return array{tipo: ?string, codigo: ?string, validade: ?string} */
    private function lerPdf(string $base64): array
    {
        try {
            return CertidaoPdf::ler(app(PdfTexto::class)->extrair((string) base64_decode($base64, true)));
        } catch (\Throwable) {
            return ['tipo' => null, 'codigo' => null, 'validade' => null];
        }
    }

    /**
     * Falha do contêiner virando resposta do provider.
     *
     * `fatal` (estorna e alerta) só no que precisa de MÃO HUMANA: layout mudou
     * (`FORMA_INESPERADA`/`SELETOR_AUSENTE` — defeito nosso, nunca `erro_participante`) ou o
     * contrato da origem quebrou (`032`, parâmetro que a API recusou). O resto é transitório.
     *
     * @param  array<string, mixed>  $r
     */
    private function daFalhaDoContainer(array $r): RespostaProvider
    {
        $codigo = (string) ($r['codigo'] ?? 'DESCONHECIDO');
        $mensagem = (string) ($r['mensagem'] ?? 'A CND Federal não pôde ser emitida.');

        $fatais = ['FORMA_INESPERADA', 'SELETOR_AUSENTE', '032'];

        Log::warning('cnd-federal-direta: emissão não concluiu', [
            'codigo' => $codigo,
            'mensagem' => $r['mensagem'] ?? null,
            'via' => $r['via'] ?? null,
        ]);

        return new RespostaProvider(
            in_array($codigo, $fatais, true) ? 'fatal' : 'retry',
            (int) ($r['http'] ?? 0),
            ['_codigo' => $codigo, '_motivo' => $mensagem],
            $mensagem,
            billable: false,
            price: 0.0,
        );
    }
}
