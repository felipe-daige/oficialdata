<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Providers\Concerns\ColetaPaginasDaOrigem;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * CADIN Municipal de São Paulo — pendências inscritas por CPF/CNPJ, direto da consulta PÚBLICA da
 * Prefeitura (`www3.prefeitura.sp.gov.br/cadin/Pesq_Deb.aspx`), no lugar da revenda InfoSimples
 * (`pref/sp/sao-paulo/cadin`, R$ 0,20). Contrato: `docs/provedores/prefeitura-sp/cadin-sp.md`.
 *
 * ASP.NET WebForms, sem login, aberto ao IPv4 da VPS. Por tentativa:
 *
 *  1. `GET Pesq_Deb.aspx` → sessão (`ASP.NET_SessionId`), `__VIEWSTATE` e o `guid` do captcha.
 *  2. `GET CaptchaImage.aspx?guid=…` → PNG de 4 caracteres, lido pelo 2Captcha (custo NOSSO). 6 de
 *     6 aceitos de primeira em 2026-10-01.
 *  3. `POST Pesq_Deb.aspx` com os campos ocultos, o documento COM máscara e o captcha em maiúsculas.
 *
 * 🔴 **`PageProdamSPPosicao` vazio derruba a origem em 500** — com captcha certo ou errado. O
 * navegador manda `Form=0;0/` (o framework da Prodam grava ali a posição do foco); bissectado
 * contra o POST real do Chrome. E o `consentimento:__tokencac` NÃO vai: o navegador não o envia.
 *
 * Desfechos medidos: tabela `dg_Dados` (órgão · pendências · local) com "Foram encontradas N
 * pendências" é o positivo; `lbl_NaoAchou` com "NÃO FORAM ENCONTRADAS PENDÊNCIAS" é o nada consta;
 * `alert('Informe corretamente os Caracteres!')` é captcha errado → outro desafio. Qualquer outra
 * tela é `retry` — afirmar que não há pendência numa tela de pane é o falso negativo mais caro.
 *
 * ⚠️ A origem consulta pelo CNPJ **RAIZ** (todas as filiais) e diz isso na frase do resultado, que
 * vai inteira em `mensagem`.
 *
 * `price` = tentativas de OCR × `custo_captcha`, em R$ — o que a consulta custou do nosso caixa,
 * NUNCA o preço de venda. Captcha não resolvido é falha nossa → `retry`, sem cobrar.
 */
class CadinSpProvider implements ConsultaProvider
{
    use ColetaPaginasDaOrigem;

    private const CAPTCHA_ERRADO = 'Informe corretamente os Caracteres';

    private const NADA_CONSTA = 'NÃO FORAM ENCONTRADAS PENDÊNCIAS';

    public function __construct(private TwoCaptcha $ocr = new TwoCaptcha) {}

    public function nome(): string
    {
        return 'cadin_sp';
    }

    /**
     * @param  array{cpf?:string, cnpj?:string, documento?:string}  $params
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();

        [$tipo, $documento] = $this->documento($params);

        if ($tipo === null) {
            return new RespostaProvider('fatal', 422, ['_faltando' => 'documento'],
                'A consulta ao CADIN de São Paulo não foi feita: o alvo veio sem CPF/CNPJ válido. O valor volta ao seu saldo.',
                billable: false, price: 0.0);
        }

        $base = rtrim((string) config('consultas.providers.cadin_sp.base_url'), '/').'/';
        $url = $base.'Pesq_Deb.aspx';
        $tentativas = max(1, (int) config('consultas.providers.cadin_sp.tentativas_captcha', 3));
        $custo = (float) config('consultas.providers.cadin_sp.custo_captcha', 0.01);
        $gasto = 0.0;

        for ($i = 1; $i <= $tentativas; $i++) {
            $cliente = $this->cliente(new CookieJar, $url);

            try {
                $formulario = $cliente->get($url)->body();
            } catch (\Throwable $e) {
                return $this->falha('O CADIN de São Paulo não respondeu: '.$e->getMessage(), $gasto);
            }

            $campos = $this->camposOcultos($formulario);

            if (preg_match('/src="(CaptchaImage\.aspx\?guid=[^"]+)"/i', $formulario, $captcha) !== 1 || ! isset($campos['__VIEWSTATE'])) {
                return $this->falha('O formulário do CADIN de São Paulo veio sem o captcha.', $gasto);
            }

            try {
                $imagem = $cliente->get($base.html_entity_decode($captcha[1]))->body();
            } catch (\Throwable $e) {
                return $this->falha('O CADIN de São Paulo não entregou o captcha: '.$e->getMessage(), $gasto);
            }

            $resposta = $this->ocr->resolverImagem(base64_encode($imagem));
            $gasto += $custo;

            if ($resposta === null || $resposta === '') {
                continue;
            }

            $corpo = array_merge($campos, [
                'PageProdamSPPosicao' => 'Form=0;0/',
                'PageProdamSPFocado' => 'txtimg',
                'txt_CNPJ' => $documento,
                'txtimg' => mb_strtoupper($resposta),
                'cmd_Pesq' => 'Pesquisar',
                'txt_Esconde' => strtolower($tipo),
            ]);

            try {
                $resultado = $cliente->asForm()->post($url, $corpo);
            } catch (\Throwable $e) {
                return $this->falha('O CADIN de São Paulo não respondeu à pesquisa: '.$e->getMessage(), $gasto);
            }

            $pagina = $resultado->body();

            if ($resultado->status() === 200 && str_contains($pagina, self::CAPTCHA_ERRADO)) {
                continue;
            }

            $publicavel = ['tipo' => $tipo, 'documento' => $documento];

            if ($resultado->status() === 200 && ($frase = $this->fraseNadaConsta($pagina)) !== null) {
                $this->coletarPagina('CADIN Municipal — nada consta', 'POST', $url, $publicavel, $resultado);

                return new RespostaProvider('nao_encontrado', 200, $this->envelope(612, [], $frase), $frase,
                    billable: false, price: round($gasto, 4), paginas: $this->paginasColetadas(), origemRespondeu: true);
            }

            $relacao = $resultado->status() === 200 ? $this->relacao($pagina) : null;

            if ($relacao === null) {
                return $this->falha("O CADIN de São Paulo respondeu a pesquisa num formato não reconhecido (HTTP {$resultado->status()}).", $gasto);
            }

            $this->coletarPagina('CADIN Municipal — pendências', 'POST', $url, $publicavel, $resultado);

            return new RespostaProvider('sucesso', 200, $this->envelope(200, [$relacao]),
                billable: false, price: round($gasto, 4), paginas: $this->paginasColetadas(), origemRespondeu: true);
        }

        return $this->falha("O captcha do CADIN de São Paulo não foi resolvido em {$tentativas} tentativas.", $gasto);
    }

    /**
     * @return array{0: ?string, 1: ?string} `CNPJ`|`CPF` e o documento com a máscara que o
     *                                       formulário espera
     */
    private function documento(array $params): array
    {
        $digitos = preg_replace('/\D/', '', (string) ($params['cnpj'] ?? $params['cpf'] ?? $params['documento'] ?? '')) ?? '';

        return match (strlen($digitos)) {
            14 => ['CNPJ', vsprintf('%s.%s.%s/%s-%s', [substr($digitos, 0, 2), substr($digitos, 2, 3), substr($digitos, 5, 3), substr($digitos, 8, 4), substr($digitos, 12)])],
            11 => ['CPF', vsprintf('%s.%s.%s-%s', [substr($digitos, 0, 3), substr($digitos, 3, 3), substr($digitos, 6, 3), substr($digitos, 9)])],
            default => [null, null],
        };
    }

    /** @return array<string, string> */
    private function camposOcultos(string $html): array
    {
        preg_match_all('/<input[^>]*>/i', $html, $tags);
        $campos = [];

        foreach ($tags[0] as $tag) {
            if (preg_match('/type="?hidden/i', $tag) !== 1 || preg_match('/name="([^"]+)"/i', $tag, $nome) !== 1) {
                continue;
            }

            $campos[html_entity_decode($nome[1])] = preg_match('/value="([^"]*)"/i', $tag, $valor) === 1
                ? html_entity_decode($valor[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')
                : '';
        }

        // O navegador não envia o token do componente de consentimento.
        unset($campos['consentimento:__tokencac']);

        return $campos;
    }

    private function fraseNadaConsta(string $pagina): ?string
    {
        if (preg_match('/<span id="lbl_NaoAchou"[^>]*>(.*?)<\/span>/is', $pagina, $m) !== 1) {
            return null;
        }

        $frase = $this->texto($m[1]);

        return str_contains($frase, self::NADA_CONSTA) ? $frase : null;
    }

    /**
     * @return array{mensagem: string, pendencias: list<array{orgao_responsavel: string, pendencias: int, local_para_regularizacao: string}>}|null
     */
    private function relacao(string $pagina): ?array
    {
        if (preg_match('/<span id="lbl_Result"[^>]*>(.*?)<\/span>/is', $pagina, $frase) !== 1
            || preg_match('/<table[^>]*id="dg_Dados"[^>]*>(.*?)<\/table>/is', $pagina, $tabela) !== 1) {
            return null;
        }

        preg_match_all('/<tr[^>]*class="GRID_(?:ALTERNATING_)?ITEM"[^>]*>(.*?)<\/tr>/is', $tabela[1], $linhas);
        $pendencias = [];

        foreach ($linhas[1] as $linha) {
            preg_match_all('/<td[^>]*>(.*?)<\/td>/is', $linha, $celulas);
            $textos = array_map([$this, 'texto'], $celulas[1]);

            if (count($textos) >= 3 && is_numeric($textos[1])) {
                $pendencias[] = [
                    'orgao_responsavel' => $textos[0],
                    'pendencias' => (int) $textos[1],
                    'local_para_regularizacao' => $textos[2],
                ];
            }
        }

        if ($pendencias === []) {
            return null;
        }

        return ['mensagem' => $this->texto($frase[1]), 'pendencias' => $pendencias];
    }

    private function texto(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')), " \u{a0}");
    }

    /** Envelope no formato da InfoSimples — `code`, `data`, `header.requested_at`. */
    private function envelope(int $code, array $data, ?string $mensagem = null): array
    {
        return array_filter([
            'code' => $code,
            'code_message' => $mensagem,
            'data' => $data,
            'header' => ['requested_at' => Carbon::now()->toIso8601String()],
        ], fn ($v) => $v !== null);
    }

    private function cliente(CookieJar $jar, string $url): PendingRequest
    {
        return Http::timeout((int) config('consultas.providers.cadin_sp.timeout', 30))
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml',
                'Referer' => $url,
            ])
            ->withOptions(['cookies' => $jar]);
    }

    private function falha(string $mensagem, float $gasto): RespostaProvider
    {
        return new RespostaProvider('retry', 0, [], $mensagem, billable: false, price: round($gasto, 4));
    }
}
