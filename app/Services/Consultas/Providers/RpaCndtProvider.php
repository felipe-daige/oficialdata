<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Cndt\CndtOrigem;
use App\Services\Consultas\Cndt\CndtPdf;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\CndtResultadoV1;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Fontes\CndtFonte;
use App\Services\Rpa\CndtDisponibilidade;
use App\Services\Rpa\EstadoLeitura;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * CNDT (Certidão Negativa de Débitos Trabalhistas) direto de `cndt-certidao.tst.jus.br` (TST),
 * no lugar da revenda InfoSimples.
 *
 * ⚠️ **O nome `rpa_cndt` é histórico e continua valendo como CHAVE.** Desde 2026-09-05 esta fonte
 * não usa o contêiner de RPA: o TST trocou o JSF 1.2 + RichFaces por uma API JSON stateless, e a
 * emissão virou duas chamadas HTTP ({@see CndtOrigem}). A chave sobrevive porque é contrato — está
 * gravada em `consultas.cndt_provider` no `.env` de produção, e renomeá-la trocaria um bug de nome
 * por uma fonte fora do ar.
 *
 * Como funciona:
 *
 *  1. **O captcha é PRÓPRIO de imagem**, resolvido por OCR aqui no Laravel — `CndtOrigem::desafio`
 *     traz a imagem + o token, o OCR lê, `CndtOrigem::emitir` manda a resposta.
 *  2. **A emissão é síncrona** (a origem gera o PDF na hora), então a consulta fecha em tela — não
 *     vira pedido de 2 etapas como o TJMG.
 *  3. **O veredito nasce do PDF**, lido por {@see CndtPdf}. A origem não diz a classe em lugar
 *     nenhum: o "EMITIDA com sucesso" da tela vale para as três.
 *
 * 🔴 **A saída imita `data[0]` da InfoSimples** para `CndtFonte::mapearSucesso` não mudar (decisão
 * do Felipe, 2026-09-01: uma chave `cndt` só, o RPA serve a escada fiscal do contador E o catálogo
 * à la carte da advocacia; troca-se o provider por baixo e nada acima percebe).
 *
 * 🔴 **Captcha não resolvido é falha NOSSA → `retry`**, com um teto de
 * `config('rpa.cndt.tentativas_captcha')` desafios. Nunca cobra o cliente, nunca vira veredito.
 *
 * Desenho e contrato medido: `docs/provedores/tst/cndt-tst.md`.
 */
class RpaCndtProvider implements ConsultaProvider
{
    public function __construct(
        private CndtOrigem $origem = new CndtOrigem,
        private CndtPdf $pdf = new CndtPdf,
        private CapSolver $capsolver = new CapSolver,
        private TwoCaptcha $twocaptcha = new TwoCaptcha,
        private CndtDisponibilidade $disponibilidade = new CndtDisponibilidade,
    ) {}

    /**
     * OCR do captcha PRÓPRIO da CNDT. `config('rpa.cndt.ocr_provider')` escolhe: `capsolver`
     * (barato, mas ~25% de acerto no captcha do TST — medido 2026-09-01) ou `2captcha` (humano,
     * melhor nesse captcha clássico de imagem). `null` = não leu.
     */
    private function resolverOcr(string $imagemBase64): ?string
    {
        return config('rpa.cndt.ocr_provider') === '2captcha'
            ? $this->twocaptcha->resolverImagem($imagemBase64, ['case' => false])
            : $this->capsolver->resolverImagem($imagemBase64, ['case' => false]);
    }

    public function nome(): string
    {
        return 'rpa_cndt';
    }

    /**
     * @param  array{cnpj?:string, cpf?:string, documento?:string}  $params
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = preg_replace('/\D/', '', (string) ($params['cnpj'] ?? $params['cpf'] ?? $params['documento'] ?? ''));

        if (strlen($documento) !== 11 && strlen($documento) !== 14) {
            // Defeito nosso (o alvo chegou ao motor sem documento): `fatal`, que estorna. Nunca
            // `erro_participante` — essa é a única classe que não devolve o valor. NÃO alimenta o
            // disjuntor: é erro por-request, não diz nada da saúde da fonte.
            return new RespostaProvider('fatal', 422, ['_faltando' => 'documento'],
                'A CNDT não chegou a ser pedida: o alvo veio sem CPF/CNPJ válido. O valor volta ao seu saldo.',
                billable: false, price: 0.0);
        }

        // Disjuntor próprio da CNDT já aberto: não gasta OCR nem bate no TST. `CndtFonte::pronta()`
        // costuma barrar antes (a fonte some do catálogo), mas um lote despachado ANTES de o
        // disjuntor abrir chega aqui — devolve `retry` sem cobrar, e o motor pendura/reagenda.
        if ($this->disponibilidade->degradada()) {
            return new RespostaProvider('retry', 0, ['_motivo' => 'cndt_degradada:'.$this->disponibilidade->motivo()],
                'A emissão de CNDT está temporariamente indisponível. O valor não foi cobrado — a consulta será retomada automaticamente.',
                billable: false, price: 0.0);
        }

        // 🔴 TRAVA DE ATO, e ela mudou de casa em 2026-09-05. Enquanto a emissão saía pelo
        // contêiner, quem recusava era o `RpaClient` antes de chamar a rota; sem contêiner no
        // caminho, a guarda tem de estar aqui ou deixa de existir — e a fonte passaria a emitir de
        // verdade num sistema de tribunal com a trava marcada como fechada.
        //
        // `fatal` e não `retry`: com a trava fechada não adianta reagendar, ninguém vai emitir até
        // um humano virar o toggle. Estorna e diz o motivo.
        if (! (bool) config('rpa.cndt.permitir_emissao', false)) {
            return new RespostaProvider('fatal', 0, ['_codigo' => 'CNDT_EMISSAO_TRAVADA'],
                'A emissão de CNDT está desligada no momento. O valor voltou ao seu saldo.',
                billable: false, price: 0.0);
        }

        $tentativas = max(1, (int) config('rpa.cndt.tentativas_captcha', 3));
        $ultimoMotivo = null;

        for ($i = 1; $i <= $tentativas; $i++) {
            $desafio = $this->origem->desafio();

            if (($desafio['estado'] ?? '') !== EstadoLeitura::SUCESSO->value) {
                // Contrato mudou, origem fora do ar: classifica e SAI — insistir aqui não muda o
                // desfecho, porque não foi o OCR que errou.
                return $this->daFalhaDaOrigem($desafio, 'não foi possível abrir o desafio da CNDT');
            }

            $resposta = $this->resolverOcr((string) ($desafio['imagemBase64'] ?? ''));

            if ($resposta === null) {
                // Nada a descartar: o desafio é one-shot e a origem é STATELESS desde 2026-09-05.
                // No fluxo JSF antigo havia uma sessão pendurada no contêiner que precisava ser
                // devolvida — hoje basta pedir outro token na volta seguinte.
                $ultimoMotivo = 'o OCR não conseguiu ler o captcha da CNDT';

                continue;
            }

            $emissao = $this->origem->emitir($documento, (string) $desafio['token'], $resposta);

            if (($emissao['estado'] ?? '') === EstadoLeitura::SUCESSO->value) {
                return $this->sucesso((string) ($emissao['pdf'] ?? ''), $documento, $i);
            }

            // A origem recusou a resposta do OCR: caminho NORMAL, resolve-se com um desafio novo.
            if ((string) ($emissao['codigo'] ?? '') === 'CAPTCHA_RECUSADO') {
                $ultimoMotivo = (string) ($emissao['mensagem'] ?? 'captcha recusado');

                continue;
            }

            // Documento recusado, contrato mudado, origem fora: nenhum se conserta com outra volta.
            return $this->daFalhaDaOrigem($emissao, 'a CNDT não emitiu a certidão');
        }

        // Esgotou os desafios: falha transitória nossa. `retry` faz o motor re-tentar sem cobrar.
        // Conta para o disjuntor — se TODA consulta queima 4 solves e não emite, a fonte está fora
        // (2Captcha caiu, captcha do TST mudou) e insistir só gasta.
        $this->disponibilidade->registrarFalha('OCR_ESGOTADO');

        return new RespostaProvider('retry', 0, ['_motivo' => $ultimoMotivo],
            'Não foi possível resolver o captcha da CNDT após '.$tentativas.' tentativas. O valor não foi cobrado.',
            billable: false, price: 0.0);
    }

    /**
     * O PDF emitido vira o DTO tipado `CndtResultadoV1` — a VERDADE deste ramo — serializado no
     * `data[0]` InfoSimples-compatível que `CndtFonte::mapearSucesso` lê e reidrata.
     *
     * A leitura do PDF (texto + classe + número) mudou de casa em 2026-09-05: era do contêiner,
     * que devolvia `{classe, textoPdf, pdfCaminhoLaravel}` já mastigado. Com a origem falando
     * JSON, o PDF chega aqui em BYTES e quem o lê é o {@see CndtPdf}.
     */
    private function sucesso(string $pdf, string $documento, int $solves = 1): RespostaProvider
    {
        $texto = $this->pdf->texto($pdf);
        $classe = $this->pdf->classe($texto);

        // 🔴 Sem classe legível: NÃO inventar veredito — "negativa" por omissão sai num parecer de
        // due diligence. `fatal` devolve o valor.
        if ($classe === null) {
            Log::error('cndt: certidão emitida sem classe legível do PDF', [
                'bytes' => strlen($pdf),
                'trecho' => mb_substr($texto, 0, 300),
            ]);
            // O TST mudou o layout do PDF — mesmo que a emissão tenha "dado certo", não sabemos ler
            // a saída. É conserto de mão humana (parser), não espera: degrada a fonte na 1ª.
            $this->disponibilidade->registrarFalha('CLASSE_ILEGIVEL');

            return new RespostaProvider('fatal', 502, ['_classe' => null],
                'A CNDT foi emitida, mas o resultado não pôde ser classificado. O valor voltou ao seu saldo.',
                billable: false, price: 0.0);
        }

        $emissao = Carbon::now();

        $dto = CndtResultadoV1::de(
            $classe,
            certidaoCodigo: (new CndtFonte)->codigoValidador($texto),
            emissaoData: $emissao->format('Y-m-d'),
            dataValidade: $emissao->copy()->addDays((int) config('rpa.cndt.validade_dias', 180))->format('Y-m-d'),
            mensagem: $classe->mensagemPadrao(),
            // Caminho RELATIVO a `storage/app`, começando em `rpa/` — o `ProcessarConsultaJob` adota
            // o arquivo de lá. Não é URL: a InfoSimples devolveria `site_receipt`, mas o PDF da CNDT
            // é gravado por nós. `null` quando a gravação falhou: a certidão continua válida, só
            // fica sem comprovante anexado.
            arquivoComprovante: $this->arquivar($pdf, $documento),
        );

        // Emissão boa e classificada: a fonte está de pé. Fecha o disjuntor e zera o streak.
        $this->disponibilidade->registrarSucesso();

        return new RespostaProvider(
            'sucesso', 200, ['data' => [$dto->paraProvider()]], null,
            billable: true,
            // Custo NOSSO: os solves de OCR gastos até emitir. Nunca o preço de venda.
            price: round($solves * (float) config('rpa.cndt.custo_ocr.'.config('rpa.cndt.ocr_provider'), 0.015), 4),
        );
    }

    /**
     * Grava o PDF no volume compartilhado e devolve o caminho relativo a `storage/app`.
     *
     * 🔴 **`rpa/…`, NUNCA o disco `local`.** O `ProcessarConsultaJob` adota o arquivo por
     * `ComprovanteArquivador::adotarArquivoDoRpa()`, que lê via `storage_path('app/'.$caminho)` e
     * EXIGE esse prefixo. No Laravel 11 o disco `local` tem raiz em `storage/app/private`, fora
     * desse caminho — gravar por ele deixaria a certidão órfã: emitida, salva e nunca adotada como
     * `comprovante_arquivo`. Mesma convenção do `CnjCertidaoEmissor`.
     *
     * Falha de escrita NÃO derruba a consulta: o veredito já está lido, e a certidão vale sem o
     * anexo. Devolve `null` e segue.
     */
    private function arquivar(string $pdf, string $documento): ?string
    {
        $relativo = sprintf('rpa/cndt/%s-%s-%s.pdf', $documento, now()->format('Ymd-His'), Str::random(6));
        $absoluto = storage_path('app/'.$relativo);

        if (! is_dir(dirname($absoluto))) {
            @mkdir(dirname($absoluto), 0775, true);
        }

        if (@file_put_contents($absoluto, $pdf) === false) {
            Log::warning('cndt: não foi possível arquivar o PDF da certidão', ['caminho' => $relativo]);

            return null;
        }

        return $relativo;
    }

    /**
     * Falha da origem virando resposta do provider.
     *
     * `fatal` (estorna, e o disjuntor alerta) só no que precisa de MÃO HUMANA: o contrato da origem
     * mudou (`FORMA_INESPERADA` — defeito nosso, playbook §6.3, nunca `erro_participante`), o
     * documento foi recusado, ou a trava de ato está fechada. O resto — origem fora do ar, `429`,
     * `5xx` — é transitório e vira `retry`, que não cobra e deixa o motor pendurar e reagendar.
     *
     * 🔴 `DOCUMENTO_RECUSADO` é `fatal` e NÃO alimenta o disjuntor: um CPF/CNPJ ruim é erro
     * por-request, não diz nada sobre a saúde da fonte. Contá-lo tiraria a CNDT da venda para todo
     * mundo porque um alvo tinha dígito verificador errado.
     *
     * @param  array<string, mixed>  $r
     */
    private function daFalhaDaOrigem(array $r, string $contexto): RespostaProvider
    {
        $codigo = (string) ($r['codigo'] ?? 'DESCONHECIDO');
        $mensagem = (string) ($r['mensagem'] ?? $contexto);

        $fatais = ['FORMA_INESPERADA', 'DOCUMENTO_RECUSADO', 'CNDT_EMISSAO_TRAVADA'];

        Log::warning('cndt: '.$contexto, ['codigo' => $codigo, 'mensagem' => $r['mensagem'] ?? null]);

        // Alimenta o disjuntor próprio. `registrarFalha` filtra: só LAYOUT (abre na 1ª) e
        // TRANSITÓRIOS (abre em N seguidas) contam; trava de ato e erro por-request são ignorados lá.
        if ($codigo !== 'DOCUMENTO_RECUSADO') {
            $this->disponibilidade->registrarFalha($codigo);
        }

        return new RespostaProvider(
            in_array($codigo, $fatais, true) ? 'fatal' : 'retry',
            (int) ($r['http'] ?? 0),
            ['_codigo' => $codigo, '_motivo' => $mensagem],
            $mensagem,
            billable: false,
            price: 0.0,
            // 🔴 O par da linha acima, para o breaker GENÉRICO. Excluir o `DOCUMENTO_RECUSADO` só
            // do disjuntor próprio não bastava: `FonteSaudeService` observa toda resposta e, como
            // robô nosso nunca é `billable`, lia a recusa do alvo como queda da origem. Em
            // 2026-09-14 três CNPJs com DV ruim tiraram a CNDT da venda para a base inteira em 3
            // segundos. O `422` é a origem ATENDENDO — ela valida o documento antes até do captcha.
            // `null` (não `false`) nos demais: o provider só se pronuncia sobre o que PROVA.
            // Dizer "a origem não respondeu" num `OCR_ESGOTADO` seria mentira — ela serviu o
            // captcha; quem falhou fomos nós. Sem pronúncia, vale a regra de sempre.
            origemRespondeu: $codigo === 'DOCUMENTO_RECUSADO' ? true : null,
        );
    }
}
