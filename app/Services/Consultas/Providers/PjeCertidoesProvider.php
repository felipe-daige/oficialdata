<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\RecaptchaV2Cascata;
use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\PjeCertidoes\CeatPjeDocumento;
use App\Support\Documento;
use App\Support\Egresso\Egresso;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * CEAT do acervo ELETRÔNICO direto no app de certidões do PJe (`pje.trt{n}.jus.br/certidoes/`) —
 * caminho próprio da `ceat_trt_digital`, que a revenda cobrava a R$ 0,24 e só em 3 TRTs.
 *
 * Medido em 2026-09-28 (`docs/plataforma/camada-consultas/ceat-trt-direta.md`): **não é RPA.**
 * Os TRTs rodam o mesmo app Angular e a mesma API, e o contrato saiu do bundle:
 *
 *   1) POST /captcha            corpo = CORPO            -> {token, imagem}   (jpeg, [a-z0-9]{6})
 *   2) POST /captcha/solucao    corpo = CORPO + desafio  -> header PJe-Captcha-Token-Acesso
 *   3) POST /certidoes/trabalhistas/emissao  + acesso    -> 201 {codigo}
 *   4) GET  /certidoes/trabalhistas/{codigo}             -> {conteudoHTML}   (anônimo)
 *
 * 🔴 **O token de acesso é amarrado ao CORPO.** Reusado com outro documento, a emissão devolve
 * `498 "Resposta de CAPTCHA inválida para esta requisição"` — medido. Um captcha por certidão,
 * ~R$ 0,015 no 2Captcha (o mesmo insumo do {@see PjeConsultaApiProvider}).
 *
 * ⚠️ A emissão de um alvo grande é LENTA: 23 s para a raiz do Banco do Brasil (6.576 processos).
 * O `timeout` é das chamadas HTTP e cobre isso com folga.
 *
 * Só os TRTs de `consultas.providers.pje_certidoes.trts` — os que respondem da VPS com captcha
 * INTERNO. Os que barram o datacenter (`403`) e o TRT16 (reCAPTCHA) ficam fora até terem egresso e
 * solver próprios; ali a `ceat_trt_digital` segue pela revenda.
 */
class PjeCertidoesProvider implements ConsultaProvider
{
    private const BASE = '/pje-certidoes-api/api';

    /** Sessão pegajosa do residencial: um nó de saída por consulta (o desafio pode ser do IP). */
    private string $sessao = '';

    /** Tipo de captcha desta emissão — decide o custo que a resposta declara. */
    private string $tipoCaptcha = 'INTERNO';

    public function __construct(
        private ?TwoCaptcha $solver = null,
        private ?RecaptchaV2Cascata $recaptcha = null,
    ) {}

    /**
     * Ponto de egresso do TRT. Um por tribunal, porque a borda decide por tribunal: 11 respondem ao
     * IPv4 da VPS e 12 só pelo residencial (censo de 2026-09-28). Declarado em
     * `App\Support\Egresso\Catalogo` a partir de `consultas.providers.pje_certidoes.trts_residencial`.
     */
    public static function ponto(int $trt): string
    {
        return "trt{$trt}_pje_certidoes";
    }

    public function nome(): string
    {
        return 'pje_certidoes';
    }

    public static function trtsAtendidos(): array
    {
        return array_values(array_map('intval', (array) config('consultas.providers.pje_certidoes.trts', [])));
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));
        $trt = (int) ($params['trt'] ?? 0);

        if ($slug !== 'pje-certidoes/ceat' || ! Documento::valido($documento) || ! in_array($trt, self::trtsAtendidos(), true)) {
            return $this->resposta('fatal', 'Pedido de CEAT sem CPF/CNPJ válido ou para um TRT sem caminho direto. Nada foi cobrado.', price: 0.0);
        }

        $pf = strlen($documento) === 11;
        // Como o formulário manda: CPF formatado, ou a RAIZ do CNPJ (8 dígitos) formatada.
        $corpo = [
            'criterioDeEmissao' => $pf ? 'CPF' : 'RAIZ_DE_CNPJ',
            'nome' => '',
            'numeroDoDocumento' => $pf
                ? (string) Documento::formatar($documento)
                : preg_replace('/^(\d{2})(\d{3})(\d{3})$/', '$1.$2.$3', substr($documento, 0, 8)),
        ];

        $base = "https://pje.trt{$trt}.jus.br".self::BASE;
        $this->sessao = 'ceat'.$trt.bin2hex(random_bytes(4));
        $cliente = fn (array $headers = []) => $this->cliente($trt)->withHeaders($headers);

        // ── 0 · que captcha este TRT usa ─────────────────────────────────────────────────────────
        // Lido a cada emissão, não fixado: é o que o próprio app lê, e o tribunal troca sem aviso.
        $propriedades = $this->chamar(fn () => $cliente()->get("{$base}/propriedades"));
        $tipo = (string) ($propriedades?->json('tipoDeCaptcha') ?? '');

        if (! in_array($tipo, ['INTERNO', 'RECAPTCHA', 'NENHUM'], true)) {
            return $this->resposta('retry', "O TRT{$trt} não respondeu ao pedido da certidão.", price: 0.0);
        }

        $this->tipoCaptcha = $tipo;
        $cabecalhos = [];

        if ($tipo === 'INTERNO') {
            $acesso = $this->acessoPorCaptchaInterno($trt, $base, $corpo, $cliente);

            if ($acesso instanceof RespostaProvider) {
                return $acesso;
            }

            $cabecalhos = ['PJe-Captcha-Token-Acesso' => $acesso];
        } elseif ($tipo === 'RECAPTCHA') {
            // O token vai NO CORPO (`respostaDoReCaptcha`), como o formulário manda.
            $chave = (string) ($propriedades?->json('chaveDeSiteDoReCaptcha') ?? '');
            $token = $chave !== ''
                ? $this->recaptcha()->resolver($chave, "https://pje.trt{$trt}.jus.br/certidoes/trabalhista/emissao")
                : null;

            if ($token === null) {
                return $this->resposta('retry', 'O captcha do PJe não foi resolvido agora. Nada foi cobrado.', price: 0.0);
            }

            $corpo['respostaDoReCaptcha'] = $token;
        }

        // ── 3 · a emissão ────────────────────────────────────────────────────────────────────────
        $emissao = $this->chamar(fn () => $cliente($cabecalhos)->post("{$base}/certidoes/trabalhistas/emissao", $corpo));
        $codigo = $emissao?->json('codigo');

        if ($emissao === null || ! $emissao->successful() || ! is_scalar($codigo) || (string) $codigo === '') {
            Log::warning('pje-certidoes: emissão sem código', ['trt' => $trt, 'captcha' => $tipo, 'http' => $emissao?->status(), 'amostra' => mb_substr((string) $emissao?->body(), 0, 200)]);

            return $this->resposta('retry', "O TRT{$trt} não emitiu a certidão agora.", price: $this->custoDe($tipo));
        }

        // ── 4 · o conteúdo ───────────────────────────────────────────────────────────────────────
        $certidao = $this->chamar(fn () => $cliente()->get("{$base}/certidoes/trabalhistas/{$codigo}"));
        $html = (string) ($certidao?->json('conteudoHTML') ?? '');
        $doc = CeatPjeDocumento::deHtml($html);

        if (! $doc->ehCertidao()) {
            Log::warning('pje-certidoes: certidão emitida sem conteúdo legível', ['trt' => $trt, 'codigo' => $codigo, 'http' => $certidao?->status()]);

            return $this->resposta('retry', "O TRT{$trt} emitiu a certidão {$codigo}, mas o conteúdo não pôde ser lido agora.");
        }

        return $this->resposta('sucesso', null, [
            'veredito' => $doc->veredito(),
            'certidao_codigo' => $doc->codigo(),
            'emissao_data' => $doc->emissao(),
            'trt' => $doc->trt() ?? $trt,
            'documento_certidao' => $doc->documento(),
            'documento_consultado' => $pf ? $documento : substr($documento, 0, 8),
            'nomes_associados' => $doc->nomesAssociados(),
            'processos_por_vara' => $doc->processosPorVara(),
            'comprovante_bytes_base64' => ($pdf = $this->pdf($html)) !== null ? base64_encode($pdf) : null,
        ]);
    }

    /**
     * Passos 1–2 do captcha INTERNO: o desafio, a solução comprada e o token de acesso — ou a
     * resposta de falha, pronta para devolver.
     *
     * @param  callable(array): PendingRequest  $cliente
     */
    private function acessoPorCaptchaInterno(int $trt, string $base, array $corpo, callable $cliente): string|RespostaProvider
    {
        $desafio = $this->chamar(fn () => $cliente()->post("{$base}/captcha", $corpo));
        $token = $desafio?->json('token');
        $imagem = $desafio?->json('imagem');

        if (! is_string($token) || ! is_string($imagem) || $token === '' || $imagem === '') {
            return $this->resposta('retry', "O TRT{$trt} não entregou o código de confirmação.", price: 0.0);
        }

        // Nunca chutar: a resposta errada só custa outra volta, e o próximo desafio é novo.
        $resposta = $this->solver()->resolverImagem($imagem, ['case' => false]);

        if ($resposta === null) {
            return $this->resposta('retry', 'Não foi possível resolver o código de confirmação do PJe.', price: 0.0);
        }

        $solucao = $this->chamar(fn () => $cliente([
            'PJe-Captcha-Token-Desafio' => $token,
            'PJe-Captcha-Resposta-Desafio' => strtolower($resposta),
        ])->post("{$base}/captcha/solucao", $corpo));
        $acesso = (string) ($solucao?->header('PJe-Captcha-Token-Acesso') ?? '');

        if ($acesso === '') {
            Log::info('pje-certidoes: código de confirmação recusado', ['trt' => $trt, 'http' => $solucao?->status()]);

            return $this->resposta('retry', 'O PJe recusou o código de confirmação desta vez. Nada foi cobrado.');
        }

        return $acesso;
    }

    /** O documento em PDF, a partir do `<article>` da certidão — mesmo motor da MPT direta. */
    private function pdf(string $html): ?string
    {
        try {
            $documento = '<!doctype html><html><head><meta charset="utf-8"><style>body{font-family:"DejaVu Sans",sans-serif;font-size:10pt}li{font-size:9pt}</style></head><body>'
                .CeatPjeDocumento::recorte($html).'</body></html>';

            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($documento)
                ->setPaper('a4', 'portrait')
                ->setOptions(['isRemoteEnabled' => false, 'isJavascriptEnabled' => false, 'isPhpEnabled' => false])
                ->output();

            return $pdf !== '' ? $pdf : null;
        } catch (\Throwable $e) {
            // Veredito sem anexo é melhor que consulta derrubada.
            \App\Support\Pdf\ConfiguracaoDompdf::restaurar();
            Log::warning('pje-certidoes: falha ao gerar o PDF da certidão', ['erro' => $e->getMessage()]);

            return null;
        }
    }

    /** @param  callable(): Response  $chamada */
    private function chamar(callable $chamada): ?Response
    {
        // Uma segunda volta só para falha de CONEXÃO: o nó do residencial cai sem avisar (~1 em 3
        // medido no PJe), e sem resposta nenhuma a origem não viu o pedido.
        for ($tentativa = 1; $tentativa <= 2; $tentativa++) {
            try {
                return $chamada();
            } catch (\Illuminate\Http\Client\ConnectionException) {
                continue;
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    private function cliente(int $trt): PendingRequest
    {
        $http = Http::timeout((int) config('consultas.providers.pje_certidoes.timeout', 60))
            ->acceptJson()
            ->withHeaders([
                // UA de navegador real: a borda da AWS derruba o padrão de cliente HTTP/headless.
                'User-Agent' => (string) config('consultas.providers.pje_consulta_api.user_agent'),
                'Accept-Language' => 'pt-BR,pt;q=0.9',
                'Referer' => "https://pje.trt{$trt}.jus.br/certidoes/trabalhista/emissao",
            ]);

        return Egresso::para(self::ponto($trt), $this->sessao)->aplicar($http);
    }

    private function solver(): TwoCaptcha
    {
        return $this->solver ??= app(TwoCaptcha::class);
    }

    private function recaptcha(): RecaptchaV2Cascata
    {
        return $this->recaptcha ??= app(RecaptchaV2Cascata::class);
    }

    /** Custo do captcha já comprado neste tipo — o único custo do caminho. */
    private function custoDe(string $tipo): float
    {
        return match ($tipo) {
            'RECAPTCHA' => (float) config('consultas.providers.pje_certidoes.custo_recaptcha', 0.02),
            'NENHUM' => 0.0,
            default => $this->custoCaptcha(),
        };
    }

    private function custoCaptcha(): float
    {
        return (float) config('consultas.providers.pje_certidoes.custo_captcha', 0.015);
    }

    /** @param  array<string, mixed>  $dados */
    private function resposta(string $status, ?string $mensagem, array $dados = [], ?float $price = null): RespostaProvider
    {
        return new RespostaProvider(
            $status,
            $status === 'sucesso' ? 200 : 0,
            $dados !== [] ? ['data' => [$dados]] : ['errors' => $mensagem !== null ? [$mensagem] : [], 'data' => []],
            $mensagem,
            billable: false,
            // O captcha comprado é o único custo do caminho, e já foi gasto a partir do passo 2.
            price: $price ?? $this->custoDe($this->tipoCaptcha),
            origemRespondeu: $status === 'sucesso' ? true : null,
        );
    }
}
