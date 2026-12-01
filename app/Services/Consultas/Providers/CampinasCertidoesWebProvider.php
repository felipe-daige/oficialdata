<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Services\Consultas\Providers\Concerns\ColetaPaginasDaOrigem;
use App\Services\Consultas\WebCidadao\CertidaoPdfParser;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Certidões Web da Prefeitura de Campinas (1,19 mi hab.): certidão de débitos do imóvel pelo CÓDIGO
 * CARTOGRÁFICO do carnê (`3412.53.33.0266.01001`). Sistema próprio da prefeitura, gratuito e sem login,
 * com Cloudflare Turnstile. Medido em 01/12/2026 (`docs/provedores/prefeituras/campinas-certidoes-web.md`):
 *
 *  1. GET `{base}/form_negativa_debito.php`: campo `cartografico` e o widget do Turnstile, cuja chave
 *     (`data-sitekey`) e ação (`data-action`) são lidas da página, nunca fixadas.
 *  2. Turnstile pelo CapSolver SEM proxy: o portal aceitou o token resolvido fora do nosso IP (5 de 5).
 *  3. POST `{base}/validar_negativa_debito.php` (`cartografico` com os pontos, como a máscara do campo
 *     escreve; só dígitos dá "não localizado"), `cf-turnstile-response`. A resposta é a mesma página
 *     com o desfecho no campo `ind_carga`:
 *     - `I` token recusado; corpo vazio (visto uma vez) → outro captcha;
 *     - `C` "Código Cartográfico não localizado" → `nao_encontrado`;
 *     - `H` débito: "Não é possível emitir a Certidão de forma automática" → positiva sem documento;
 *     - `T`/`U` pronta, e `D` (responsável sem CPF/CNPJ no cadastro, que o portal também libera) → 4.
 *  4. GET `{base}/geracao/gravar_negativa_debito.php` (meta refresh) → GET `geracao/imprime_certidao.php`,
 *     o PDF: título, código cartográfico, data de emissão, de validade e assinatura eletrônica.
 */
class CampinasCertidoesWebProvider implements ConsultaProvider
{
    use ColetaPaginasDaOrigem;

    public function __construct(
        private CapSolver $captcha = new CapSolver,
    ) {}

    public function nome(): string
    {
        return 'campinas_certidoes_web';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();

        $cartografico = trim((string) ($params['inscricao'] ?? ''));
        $base = rtrim(trim((string) ($params['base_url'] ?? '')), '/');
        $municipio = trim((string) ($params['municipio'] ?? ''));
        $uf = strtoupper(trim((string) ($params['uf'] ?? '')));
        $contexto = ['inscricao' => $cartografico, 'municipio' => $municipio, 'uf' => $uf];

        if ($cartografico === '' || $base === '') {
            return $this->falha('fatal', 400, 'Consulta sem o código cartográfico do imóvel ou sem o município atendido.');
        }

        $timeout = (int) config('consultas.providers.campinas_certidoes_web.timeout', 45);
        $tentativas = max(1, (int) config('consultas.providers.campinas_certidoes_web.tentativas_captcha', 3));
        $cookies = new CookieJar;

        // 1) O formulário abre a sessão e diz qual Turnstile resolver.
        $formUrl = $base.'/form_negativa_debito.php';
        $form = $this->pedir('GET', $formUrl, [], $cookies, $timeout);

        if ($form === null || $form->status() >= 400) {
            return $this->falha('retry', $form?->status() ?? 0, 'O portal da prefeitura não abriu a tela da certidão do imóvel.');
        }

        $formHtml = $this->utf8($form->body());
        $this->coletarPagina('Formulário da certidão do imóvel', 'GET', $formUrl, [], $form, principal: false);

        if (! str_contains($formHtml, 'name="cartografico"')
            || preg_match('/data-sitekey="([^"]+)"/', $formHtml, $chave) !== 1) {
            return $this->falha('retry', $form->status(), 'A tela da certidão do imóvel mudou de formato e não foi reconhecida.');
        }

        $acao = preg_match('/data-action="([^"]+)"/', $formHtml, $a) === 1 ? $a[1] : null;
        $validarUrl = $base.'/validar_negativa_debito.php';
        $carga = null;
        $validar = null;

        // 2 e 3) Captcha e envio; token recusado ou resposta vazia pede outro, até o limite.
        for ($i = 0; $i < $tentativas; $i++) {
            $token = $this->captcha->resolverTurnstileSemProxy($chave[1], $formUrl, $acao);

            if ($token === null || $token === '') {
                continue;
            }

            $validar = $this->pedir('POST', $validarUrl, [
                'cartografico' => $cartografico,
                'cf-turnstile-response' => $token,
                'enviar' => 'Enviar',
                'ind_carga' => '',
            ], $cookies, $timeout, $formUrl);

            if ($validar === null || $validar->status() >= 400) {
                return $this->falha('retry', $validar?->status() ?? 0, 'O portal da prefeitura não respondeu à busca do imóvel.');
            }

            $carga = preg_match("/id='ind_carga'[^>]*value=\"([A-Z]?)\"/", $validar->body(), $m) === 1 ? $m[1] : '';

            if ($carga !== 'I' && $carga !== '') {
                break;
            }
        }

        if ($validar === null) {
            return $this->falha('retry', 0, 'O captcha do portal da prefeitura não foi resolvido.');
        }

        if ($carga === 'I' || $carga === '' || $carga === null) {
            return $this->falha('retry', $validar->status(), 'O portal da prefeitura não aceitou a verificação de segurança.');
        }

        $validarHtml = $this->utf8($validar->body());
        $this->coletarPagina('Resposta da busca do imóvel', 'POST', $validarUrl, ['cartografico' => $cartografico], $validar, principal: false);

        if ($carga === 'C') {
            $mensagem = $this->caixa($validarHtml, 'box2') ?? 'Código Cartográfico não localizado.';

            return new RespostaProvider('nao_encontrado', $validar->status(), $contexto + ['mensagem' => $mensagem], $mensagem,
                billable: false, price: 0.0, paginas: $this->paginasColetadas(), origemRespondeu: true);
        }

        if ($carga === 'H') {
            $mensagem = $this->caixa($validarHtml, 'box3') ?? 'Não é possível emitir a Certidão de forma automática.';

            return new RespostaProvider('sucesso', $validar->status(), $contexto + ['emitida' => false, 'status' => 'Positiva', 'mensagem' => $mensagem],
                $mensagem, billable: false, price: 0.0, paginas: $this->paginasColetadas(), origemRespondeu: true);
        }

        if (! in_array($carga, ['T', 'U', 'D'], true)) {
            Log::warning('campinas_certidoes_web: ind_carga desconhecido', ['ind_carga' => $carga]);

            return $this->falha('retry', $validar->status(), 'A resposta da busca do imóvel no portal da prefeitura não foi reconhecida.');
        }

        // 4) A geração redireciona (meta refresh) para o PDF.
        $gerarUrl = $base.'/geracao/gravar_negativa_debito.php';
        $documento = $this->pedir('GET', $gerarUrl, [], $cookies, $timeout, $validarUrl);
        $bytes = $documento?->body() ?? '';

        if (! str_starts_with($bytes, '%PDF') && preg_match("/url='?([a-z0-9_]+\\.php)'?/i", $bytes, $destino) === 1) {
            $documento = $this->pedir('GET', $base.'/geracao/'.$destino[1], [], $cookies, $timeout, $gerarUrl);
            $bytes = $documento?->body() ?? '';
        }

        if (! str_starts_with($bytes, '%PDF')) {
            $this->coletarPagina('Documento da certidão (não veio PDF)', 'GET', $gerarUrl, [], $documento);

            return $this->falha('retry', $documento?->status() ?? 0, 'A certidão do imóvel foi pedida, mas o arquivo não veio do portal.');
        }

        $texto = TextoPdf::melhorEsforco($bytes, true);

        if (preg_match('/CERTID[ÃA]O/iu', $texto) !== 1) {
            $texto = (new CertidaoPdfParser)->texto($bytes) ?: $texto;
        }

        // 🔴 Certidão de outro imóvel nunca é entregue. O PDF real traz um caractere sem glifo entre o
        // rótulo e os dois-pontos, que a extração devolve como "?" ("Código Cartográfico?:").
        if (preg_match('/C[óo]digo\s+Cartogr[áa]fico[\s?:]*([\d.]{17,25})/iu', $texto, $doPdf) !== 1
            || preg_replace('/\D/', '', $doPdf[1]) !== preg_replace('/\D/', '', $cartografico)) {
            Log::warning('campinas_certidoes_web: certidão sem o código cartográfico pedido');

            return $this->falha('retry', 200, 'A certidão devolvida pela prefeitura não traz o código cartográfico pedido.');
        }

        return new RespostaProvider(
            'sucesso',
            200,
            $contexto + [
                'emitida' => true,
                'status' => $this->statusDoTexto($texto),
                'numero_certidao' => null,
                'emissao_data' => $this->capturar($texto, '/Data\s+de\s+emiss[ãa]o\s*:?\s*(\d{2}\/\d{2}\/\d{4})/iu'),
                'data_validade' => $this->capturar($texto, '/Data\s+de\s+Validade\s*:?\s*(\d{2}\/\d{2}\/\d{4})/iu'),
                'codigo_autenticidade' => $this->capturar($texto, '/Assinatura\s+eletr[ôo]nica\s*:?\s*([\d.]{10,40}\d)/iu'),
                'mensagem' => null,
                // Sobe base64 e é ARQUIVADO pelo job, que apaga a chave em seguida.
                'certidao_pdf_base64' => base64_encode($bytes),
                'certidao_pdf_sha256' => hash('sha256', $bytes),
                'certidao_texto' => $texto,
            ],
            billable: false,
            price: 0.0,
            paginas: $this->paginasColetadas(),
            origemRespondeu: true,
        );
    }

    /** O texto da caixa de aviso (`<div id="boxN">`) sem o "Atenção" e o "X" do topo. */
    private function caixa(string $html, string $id): ?string
    {
        if (preg_match('/<div id="'.$id.'"(.*?)<input/is', $html, $m) !== 1) {
            return null;
        }

        $texto = html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $texto = trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{a0}", ' ', $texto)));
        $texto = trim((string) preg_replace('/^.*?Aten[çc][ãa]o\s*X\s*/iu', '', $texto));

        return $texto !== '' ? $texto : null;
    }

    private function statusDoTexto(string $texto): ?string
    {
        $t = mb_strtoupper($texto);

        return match (true) {
            preg_match('/POSITIVA COM EFEITOS? DE NEGATIVA/u', $t) === 1 => 'Positiva com efeito de negativa',
            str_contains($t, 'CERTIDÃO POSITIVA') || str_contains($t, 'CERTIDAO POSITIVA') => 'Positiva',
            str_contains($t, 'CERTIDÃO NEGATIVA') || str_contains($t, 'CERTIDAO NEGATIVA') => 'Negativa',
            default => null,
        };
    }

    private function capturar(string $texto, string $regex): ?string
    {
        return preg_match($regex, $texto, $m) === 1 ? trim($m[1]) : null;
    }

    private function utf8(string $corpo): string
    {
        return mb_check_encoding($corpo, 'UTF-8') ? $corpo : mb_convert_encoding($corpo, 'UTF-8', 'ISO-8859-1');
    }

    /** @param array<string, string> $corpo */
    private function pedir(string $metodo, string $url, array $corpo, CookieJar $cookies, int $timeout, ?string $referer = null): ?Response
    {
        try {
            $requisicao = Http::withOptions(['cookies' => $cookies, 'allow_redirects' => true])
                ->timeout($timeout)
                ->withHeaders(array_filter([
                    'User-Agent' => (string) config(
                        'consultas.providers.campinas_certidoes_web.user_agent',
                        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                    ),
                    'Accept-Language' => 'pt-BR,pt;q=0.9',
                    'Referer' => $referer,
                ]));

            return $metodo === 'POST' ? $requisicao->asForm()->post($url, $corpo) : $requisicao->get($url);
        } catch (\Throwable $e) {
            Log::warning('campinas_certidoes_web falhou', ['url' => preg_replace('/\?.*/', '', $url), 'metodo' => $metodo, 'erro' => $e->getMessage()]);

            return null;
        }
    }

    /** @param array<string, mixed> $contexto */
    private function falha(string $status, int $http, string $mensagem, array $contexto = [], bool $origemRespondeu = false): RespostaProvider
    {
        return new RespostaProvider(
            $status,
            $http,
            $contexto + ['mensagem' => $mensagem],
            $mensagem,
            billable: false,
            price: 0.0,
            paginas: $this->paginasColetadas(),
            origemRespondeu: $origemRespondeu,
        );
    }
}
