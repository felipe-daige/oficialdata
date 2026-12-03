<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\RecaptchaV2Cascata;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Mpt\CertidaoMptDocumento;
use App\Support\Documento;
use App\Support\LimiteMemoria;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Certidão Negativa de Feitos do MPT direto no site da Procuradoria Regional (PRT) — caminho
 * próprio da `certidao_mpt`, que a revenda cobrava a R$ 0,22 médio.
 *
 * Medido em 2026-09-28 (`docs/plataforma/camada-consultas/mpt-certidao-direta.md`): **não é RPA.**
 * As 24 PRTs têm o mesmo formulário Joomla e a mesma sitekey de reCAPTCHA v2. Um `GET` traz a sessão
 * e o campo CSRF (muda a cada carga), o token do captcha é comprado pela {@see RecaptchaV2Cascata}
 * (~R$ 0,01–0,02; o Chrome honesto não ganha esse token sozinho), e o `POST` devolve a certidão em
 * HTML. O PDF sai daqui, pelo dompdf — o mesmo que a revenda usa sobre o mesmo HTML.
 *
 * 🔴 **A certidão cobre só as unidades DAQUELA PRT.** A UF escolhe a regional; SP é a capital
 * (PRT2) e o interior é o valor especial `CAMPINAS` (PRT15), como na fonte vendida.
 */
class MptCertidoesProvider implements ConsultaProvider
{
    private const UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36';

    public const SITEKEY = '6Lcr4rUUAAAAALkZBmt-0hVS4rsMbwiZLtJ51--R';

    /** UF → número da PRT. Conferido na página de cada uma em 2026-09-28. */
    public const PRT_POR_UF = [
        'RJ' => 1, 'SP' => 2, 'MG' => 3, 'RS' => 4, 'BA' => 5, 'PE' => 6, 'CE' => 7, 'PA' => 8,
        'AP' => 8, 'PR' => 9, 'DF' => 10, 'TO' => 10, 'AM' => 11, 'RR' => 11, 'SC' => 12,
        'PB' => 13, 'RO' => 14, 'AC' => 14, 'CAMPINAS' => 15, 'MA' => 16, 'ES' => 17, 'GO' => 18,
        'AL' => 19, 'SE' => 20, 'RN' => 21, 'PI' => 22, 'MT' => 23, 'MS' => 24,
    ];

    /** Três PRTs publicam a página noutro caminho; as demais usam o padrão. */
    private const CAMINHO_POR_PRT = [
        8 => 'servicos/certidaoneg',
        15 => 'servicos/certidaoneg',
        17 => 'servicos/certidao-positiva-negativa-2',
    ];

    /**
     * Acima disto a certidão sai SEM anexo (veredito e lista completa no card). Medido em
     * 2026-09-28: a positiva da Petrobras na PRT1 (954 procedimentos) levou 26 s e 148 MB no dompdf,
     * e o worker roda com `memory_limit` de 256 MB — estourar é erro FATAL, que nenhum `catch` pega
     * e que derrubaria o job inteiro. 2.500 linhas ≈ 400 MB, dentro do teto temporário abaixo.
     */
    public const LIMITE_LINHAS_PDF = 2500;

    /** `memory_limit` só durante a geração do PDF; o anterior volta logo depois. */
    private const MEMORIA_PDF = '768M';

    public function __construct(private ?RecaptchaV2Cascata $captcha = null) {}

    public function nome(): string
    {
        return 'mpt_certidoes';
    }

    public static function paginaDaPrt(int $prt): string
    {
        return "https://www.prt{$prt}.mpt.mp.br/".(self::CAMINHO_POR_PRT[$prt] ?? 'servicos/certidao-positiva-negativa');
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));
        $pf = strlen($documento) === 11;
        $prt = self::PRT_POR_UF[strtoupper(trim((string) ($params['uf'] ?? '')))] ?? null;

        if ($slug !== 'mpt-certidoes/emitir' || ! Documento::valido($documento) || $prt === null) {
            return $this->resposta('fatal', 'Pedido ao MPT sem CPF/CNPJ válido ou sem UF que indique a Procuradoria Regional. Nada foi cobrado.');
        }

        $pagina = self::paginaDaPrt($prt);
        $cliente = $this->cliente(new CookieJar, $pagina);

        // ── 1 · a página: sessão + campo CSRF do Joomla (muda a cada carga) ─────────────────────
        $abertura = $this->chamar(fn () => $cliente->get($pagina));
        if ($abertura === null || ! preg_match('/id="tokenProcedimento" name="([0-9a-f]{32})"/', $abertura->body(), $m)) {
            return $this->resposta('retry', "A PRT {$prt} não abriu o formulário da certidão.");
        }

        // ── 2 · o captcha, comprado ─────────────────────────────────────────────────────────────
        $token = $this->captcha()->resolver(self::SITEKEY, $pagina);
        if ($token === null) {
            return $this->resposta('retry', 'O captcha do MPT não foi resolvido agora. Nada foi cobrado.');
        }

        // ── 3 · o formulário, como o navegador manda ────────────────────────────────────────────
        $envio = $this->chamar(fn () => $cliente->asForm()->post($pagina.'?task=certidaoneg&tmpl=component&print=1', [
            $m[1] => '1',
            'codin_criterio_certidao' => $pf ? 'CPF' : 'CNPJ',
            'cnpj' => $pf ? '' : (string) Documento::formatar($documento),
            'cpf' => $pf ? (string) Documento::formatar($documento) : '',
            'codigo_autenticidade_consulta' => '',
            'g-recaptcha-response' => $token,
        ]));

        if ($envio === null || $envio->serverError()) {
            return $this->resposta('retry', "A PRT {$prt} não respondeu ao pedido da certidão.");
        }

        $html = $envio->body();
        $doc = CertidaoMptDocumento::deHtml($html);

        if (! $doc->ehCertidao()) {
            return $this->semCertidao($html, $prt);
        }

        return $this->resposta('sucesso', null, [
            'veredito' => $doc->veredito(),
            'certidao_codigo' => $doc->codigo(),
            'emissao_data' => $doc->emissao(),
            'prt' => $doc->prt() ?? $prt,
            'procedimentos' => $doc->procedimentos(),
            'documento_certidao' => $doc->documento(),
            'documento_consultado' => $documento,
            'comprovante_bytes_base64' => ($pdf = $this->pdf($html)) !== null ? base64_encode($pdf) : null,
        ], origemRespondeu: true);
    }

    /**
     * Voltou página sem certidão. Captcha ou CSRF recusado é `retry` (o próximo token passa); o
     * que não se reconhece também é `retry`, com log — nunca veredito.
     */
    private function semCertidao(string $html, int $prt): RespostaProvider
    {
        $texto = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        if (str_contains($texto, 'recaptcha') || str_contains($texto, 'token de segurança')) {
            Log::warning('mpt: PRT recusou o captcha ou o CSRF', ['prt' => $prt, 'recado' => mb_substr($texto, 0, 160)]);

            return $this->resposta('retry', 'O MPT recusou a verificação anti-robô desta vez. Nada foi cobrado.');
        }

        Log::warning('mpt: resposta sem certidão e sem recado conhecido', ['prt' => $prt, 'amostra' => mb_substr($texto, 0, 300)]);

        return $this->resposta('retry', "A PRT {$prt} respondeu sem emitir a certidão e sem explicar o motivo.");
    }

    /** O documento em PDF, a partir do recorte da certidão — mesmo motor que a revenda usa. */
    private function pdf(string $html): ?string
    {
        $linhas = substr_count(strtolower(CertidaoMptDocumento::recorte($html)), '<tr');
        if ($linhas > self::LIMITE_LINHAS_PDF) {
            Log::warning('mpt: certidão grande demais para virar PDF: segue sem anexo', ['linhas' => $linhas]);

            return null;
        }

        $memoriaAntes = ini_get('memory_limit');
        LimiteMemoria::garantir(self::MEMORIA_PDF);

        try {
            $documento = '<!doctype html><html><head><meta charset="utf-8"><style>body{font-family:"DejaVu Sans",sans-serif;font-size:11pt}</style></head><body>'
                .CertidaoMptDocumento::recorte($html).'</body></html>';

            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($documento)
                ->setPaper('a4', 'portrait')
                ->setOptions(['isRemoteEnabled' => false, 'isJavascriptEnabled' => false, 'isPhpEnabled' => false])
                ->output();

            return $pdf !== '' ? $pdf : null;
        } catch (\Throwable $e) {
            // Veredito sem anexo é melhor que consulta derrubada.
            \App\Support\Pdf\ConfiguracaoDompdf::restaurar();
            Log::warning('mpt: falha ao gerar o PDF da certidão', ['erro' => $e->getMessage()]);

            return null;
        } finally {
            ini_set('memory_limit', (string) $memoriaAntes);
        }
    }

    /** @param  callable(): Response  $chamada */
    private function chamar(callable $chamada): ?Response
    {
        try {
            return $chamada();
        } catch (\Throwable) {
            return null;
        }
    }

    private function cliente(CookieJar $jar, string $pagina): PendingRequest
    {
        return Http::withHeaders([
            'User-Agent' => self::UA,
            'Accept' => 'text/html,application/xhtml+xml,*/*;q=0.8',
            'Accept-Language' => 'pt-BR,pt;q=0.9',
            'Referer' => $pagina,
        ])->withOptions(['cookies' => $jar])
            ->timeout((int) config('consultas.providers.mpt_certidoes.timeout', 60));
    }

    private function captcha(): RecaptchaV2Cascata
    {
        return $this->captcha ??= app(RecaptchaV2Cascata::class);
    }

    /** @param  array<string, mixed>  $dados */
    private function resposta(string $status, ?string $mensagem, array $dados = [], ?bool $origemRespondeu = null): RespostaProvider
    {
        return new RespostaProvider(
            $status,
            $status === 'sucesso' ? 200 : 0,
            $dados !== [] ? ['data' => [$dados]] : ['errors' => $mensagem !== null ? [$mensagem] : [], 'data' => []],
            $mensagem,
            billable: false,
            price: 0.0,
            origemRespondeu: $origemRespondeu,
        );
    }
}
