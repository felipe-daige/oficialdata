<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\CndtClasse;
use App\Services\Consultas\Dto\CndtResultadoV1;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Fontes\CndtFonte;
use App\Services\Rpa\CndtDisponibilidade;
use App\Services\Rpa\EstadoLeitura;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * CNDT (Certidão Negativa de Débitos Trabalhistas) direto de `cndt-certidao.tst.jus.br` (TST),
 * pelo contêiner de RPA — no lugar da revenda InfoSimples.
 *
 * Molde do `RpaTjmgProvider` (mesma casa: `RpaClient` + `CapSolver` injetados, `RespostaProvider`
 * na saída), com duas diferenças:
 *
 *  1. **O captcha é PRÓPRIO de imagem**, resolvido por OCR aqui no Laravel — `cndtAbrirDesafio`
 *     serve a imagem + o `tokenDesafio`, `CapSolver::resolverImagem` lê, `cndtEmitirCertidao`
 *     devolve a resposta. Sem 2º cliente de captcha em Node.
 *  2. **A emissão é síncrona** (a origem gera o PDF na hora), então a consulta fecha em tela — não
 *     vira pedido de 2 etapas como o TJMG.
 *
 * 🔴 **A saída imita `data[0]` da InfoSimples** para `CndtFonte::mapearSucesso` não mudar (decisão
 * do Felipe, 2026-09-01: uma chave `cndt` só, o RPA serve a escada fiscal do contador E o catálogo
 * à la carte da advocacia; troca-se o provider por baixo e nada acima percebe).
 *
 * 🔴 **Captcha não resolvido é falha NOSSA → `retry`**, com um teto de
 * `config('rpa.cndt.tentativas_captcha')` desafios. Nunca cobra o cliente, nunca vira veredito.
 *
 * Desenho e contrato medido: `docs/plataforma/rpa/cndt-tst.md`.
 */
class RpaCndtProvider implements ConsultaProvider
{
    public function __construct(
        private RpaClient $rpa = new RpaClient,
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

        $tentativas = max(1, (int) config('rpa.cndt.tentativas_captcha', 3));
        $ultimoMotivo = null;

        for ($i = 1; $i <= $tentativas; $i++) {
            $desafio = $this->rpa->cndtAbrirDesafio($documento);

            if (($desafio['estado'] ?? '') !== EstadoLeitura::SUCESSO->value || empty($desafio['sessao'])) {
                // Ramo reCAPTCHA, layout mudou, origem fora: classifica e SAI — insistir aqui não
                // muda o desfecho (não é o OCR que errou).
                return $this->daFalhaDoContainer($desafio, 'não foi possível abrir o desafio da CNDT');
            }

            // O campo da origem tem `text-transform: lowercase` — o container já minúscula a
            // resposta, e o OCR roda sem distinção de caixa.
            $resposta = $this->resolverOcr((string) ($desafio['imagemBase64'] ?? ''));

            if ($resposta === null) {
                // OCR falhou: descarta a sessão pendurada e pega um desafio NOVO na volta seguinte.
                $this->rpa->cndtDescartar((string) $desafio['sessao']);
                $ultimoMotivo = 'o OCR não conseguiu ler o captcha da CNDT';

                continue;
            }

            $emissao = $this->rpa->cndtEmitirCertidao((string) $desafio['sessao'], $resposta);
            $codigo = (string) ($emissao['codigo'] ?? '');

            if (($emissao['estado'] ?? '') === EstadoLeitura::SUCESSO->value) {
                return $this->sucesso((array) ($emissao['resultado'] ?? []));
            }

            // A origem recusou a resposta do OCR, ou a sessão JSF expirou no meio: os dois se
            // resolvem com um desafio novo (a sessão é one-shot; o container já a descartou).
            if (in_array($codigo, ['CAPTCHA_RECUSADO', 'SESSAO_EXPIRADA'], true)) {
                $ultimoMotivo = (string) ($emissao['mensagem'] ?? $codigo);

                continue;
            }

            // FORMA_INESPERADA / SELETOR_AUSENTE = defeito nosso (playbook §6.3: `fatal`, não
            // `erro_participante`); trava fechada = `CREDENCIAL_RECUSADA`/`CNDT_EMISSAO_TRAVADA`.
            return $this->daFalhaDoContainer($emissao, 'a CNDT não emitiu a certidão');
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
     * Resultado do container (`{classe, regular, textoPdf, pdfCaminhoLaravel, comprovante}`) vira o
     * DTO tipado `CndtResultadoV1` (F4 — a VERDADE do ramo `rpa_cndt`), serializado no `data[0]`
     * InfoSimples-compatível que `CndtFonte::mapearSucesso` lê e reidrata.
     *
     * F5: o número da certidão sai do TEXTO do PDF oficial aqui no Laravel, por
     * {@see CndtFonte::codigoValidador()} — a mesma regex que confere a autenticidade do documento.
     * O container só entrega o texto extraído (streams inflados + literais `(...)Tj`).
     *
     * @param  array<string, mixed>  $resultado
     */
    private function sucesso(array $resultado): RespostaProvider
    {
        // A backing string do enum é exatamente o `classe` do container (NEGATIVA / POSITIVA /
        // POSITIVA_COM_EFEITO_NEGATIVA). `null` = o container emitiu mas não classificou o PDF.
        $classe = CndtClasse::tryFrom((string) ($resultado['classe'] ?? ''));

        // 🔴 Sem classe legível: NÃO inventar veredito — "negativa" por omissão sai num parecer de
        // due diligence. `fatal` devolve o valor.
        if ($classe === null) {
            Log::error('cndt: certidão emitida sem classe legível do PDF', ['resultado' => $resultado]);
            // O TST mudou o layout do PDF — mesmo que a emissão tenha "dado certo", não sabemos ler
            // a saída. É conserto de mão humana (parser), não espera: degrada a fonte na 1ª.
            $this->disponibilidade->registrarFalha('CLASSE_ILEGIVEL');

            return new RespostaProvider('fatal', 502, ['_classe' => $resultado['classe'] ?? null],
                'A CNDT foi emitida, mas o resultado não pôde ser classificado. O valor voltou ao seu saldo.',
                billable: false, price: 0.0);
        }

        $emissao = Carbon::now();

        $dto = CndtResultadoV1::de(
            $classe,
            certidaoCodigo: $this->numeroCertidao($resultado),
            emissaoData: $emissao->format('Y-m-d'),
            dataValidade: $emissao->copy()->addDays((int) config('rpa.cndt.validade_dias', 180))->format('Y-m-d'),
            mensagem: $classe->mensagemPadrao(),
            // Caminho RELATIVO a `storage/app`, começando em `rpa/` — o `ProcessarConsultaJob` adota
            // o arquivo do volume compartilhado. Não é URL: a InfoSimples devolveria `site_receipt`,
            // mas o PDF da CNDT é gravado por nós.
            arquivoComprovante: $resultado['pdfCaminhoLaravel'] ?? null,
        );

        // Emissão boa e classificada: a fonte está de pé. Fecha o disjuntor e zera o streak.
        $this->disponibilidade->registrarSucesso();

        return new RespostaProvider(
            'sucesso', 200, ['data' => [$dto->paraProvider()]], null,
            billable: true,
            price: (float) config('consultas.fontes.cndt', 0.40),
        );
    }

    /**
     * Número da certidão a partir do texto do PDF oficial (`textoPdf`), pela regex CANÔNICA da
     * `CndtFonte` — a mesma que valida o documento. `null` quando o texto não traz um número no
     * formato do TST (`NNNNNN.../AAAA`); a certidão continua sendo sucesso, só sem o identificador.
     *
     * O fallback para `certidaoCodigo` cobre só a janela em que o contêiner ainda não foi
     * reconstruído (o campo saiu do `emissao.js` na F5) — some no rebuild.
     *
     * @param  array<string, mixed>  $resultado
     */
    private function numeroCertidao(array $resultado): ?string
    {
        $texto = (string) ($resultado['textoPdf'] ?? $resultado['certidaoCodigo'] ?? '');

        return (new CndtFonte)->codigoValidador($texto);
    }

    /**
     * Falha do contêiner virando resposta do provider.
     *
     * `fatal` (estorna, e o canário alerta) só no que precisa de MÃO HUMANA: layout mudou
     * (`FORMA_INESPERADA`/`SELETOR_AUSENTE` — defeito nosso, playbook §6.3, nunca `erro_participante`),
     * trava fechada, credencial recusada. O ramo reCAPTCHA (`CAPTCHA_VISIVEL`) é `retry`: a origem
     * o usa como contingência de carga e reverte para o captcha próprio — o canário vigia a troca,
     * e insistir aqui costuma passar. O resto é transitório → `retry`.
     *
     * @param  array<string, mixed>  $r
     */
    private function daFalhaDoContainer(array $r, string $contexto): RespostaProvider
    {
        $codigo = (string) ($r['codigo'] ?? 'DESCONHECIDO');
        $mensagem = (string) ($r['mensagem'] ?? $contexto);

        $fatais = [
            'FORMA_INESPERADA', 'SELETOR_AUSENTE',
            'CNDT_EMISSAO_TRAVADA', 'CREDENCIAL_RECUSADA', 'CREDENCIAL_AUSENTE', 'CREDENCIAL_INCOMPATIVEL',
        ];

        Log::warning('cndt: '.$contexto, ['codigo' => $codigo, 'mensagem' => $r['mensagem'] ?? null]);

        // Alimenta o disjuntor próprio. `registrarFalha` filtra: só LAYOUT (abre na 1ª) e
        // TRANSITÓRIOS (abre em N seguidas) contam; trava de ato e erro por-request são ignorados lá.
        $this->disponibilidade->registrarFalha($codigo);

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
