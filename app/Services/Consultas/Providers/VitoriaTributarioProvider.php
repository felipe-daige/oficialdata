<?php

namespace App\Services\Consultas\Providers;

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
 * Prefeitura de Vitória (344 mil hab.), sistema tributário próprio em ASP.NET: certidão de débitos do imóvel
 * pela INSCRIÇÃO FISCAL do carnê (inteiro de até 10 dígitos; a inscrição imobiliária `07.01.103.0159.004` não
 * serve). Gratuito, sem login e sem captcha. Medido em 01/12/2026 (`docs/provedores/prefeituras/vitoria-tributario.md`):
 *
 *  1. GET `{base}/CertidaoNegativa/CertidaoNegativa.aspx`: WebForms (`__VIEWSTATE`…).
 *  2. POST com os ocultos, `rblTipoDocumento=Inscricao Fiscal`, `txtTermoBusca` e `btnEnviar=Enviar`. A tela
 *     volta com o tipo em `lblTitulo` e o botão `btnEmitir`, cujo `onclick` abre
 *     `ExibirRelatorioRetPDF.aspx?qs=…`; ou com a caixa vermelha `lblMensagemExcluir` ("Inscrição Fiscal
 *     inválida! Favor conferí-la."). Número que não cabe em Int32 vira `msgs.push('Value was either too large…')`.
 *  3. GET do relatório na mesma sessão → PDF: título, "INSCR.FISCAL", "Emissão", "válido até", chave de
 *     autenticidade (UUID).
 */
class VitoriaTributarioProvider implements ConsultaProvider
{
    use ColetaPaginasDaOrigem;

    public function __construct(
        private CertidaoPdfParser $pdf = new CertidaoPdfParser,
    ) {}

    public function nome(): string
    {
        return 'vitoria_tributario';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();

        $inscricao = trim((string) ($params['inscricao'] ?? ''));
        $base = rtrim(trim((string) ($params['base_url'] ?? '')), '/');
        $contexto = [
            'inscricao' => $inscricao,
            'municipio' => trim((string) ($params['municipio'] ?? '')),
            'uf' => strtoupper(trim((string) ($params['uf'] ?? ''))),
        ];

        if ($inscricao === '' || $base === '') {
            return $this->falha('fatal', 400, 'Consulta sem a inscrição fiscal do imóvel ou sem o município atendido.');
        }

        $timeout = (int) config('consultas.providers.vitoria_tributario.timeout', 60);
        $cookies = new CookieJar;
        $url = $base.'/CertidaoNegativa/CertidaoNegativa.aspx';

        // 1) A tela.
        $tela = $this->pedir('GET', $url, [], $cookies, $timeout);

        if ($tela === null || $tela->status() >= 400) {
            return $this->falha('retry', $tela?->status() ?? 0, 'O portal da prefeitura não abriu a tela da certidão do imóvel.');
        }

        $this->coletarPagina('Formulário da certidão do imóvel', 'GET', $url, [], $tela, principal: false);
        $ocultos = $this->ocultos($tela->body());

        if (! isset($ocultos['__VIEWSTATE']) || ! str_contains($tela->body(), 'txtTermoBusca')) {
            return $this->falha('retry', $tela->status(), 'A tela da certidão do imóvel mudou de formato e não foi reconhecida.');
        }

        // 2) A busca.
        $busca = $this->pedir('POST', $url, $ocultos + [
            'ctl00$conteudo$rblTipoDocumento' => 'Inscricao Fiscal',
            'ctl00$conteudo$txtTermoBusca' => $inscricao,
            'ctl00$conteudo$btnEnviar' => 'Enviar',
        ], $cookies, $timeout, $url);

        if ($busca === null || $busca->status() >= 400) {
            return $this->falha('retry', $busca?->status() ?? 0, 'O portal da prefeitura não respondeu à busca do imóvel.');
        }

        $html = $busca->body();
        $this->coletarPagina('Resultado da busca do imóvel', 'POST', $url, ['inscricao' => $inscricao], $busca, principal: false);

        if (preg_match("/window\\.open\\(&#39;(ExibirRelatorioRetPDF\\.aspx\\?qs=[^&'\"]+)&#39;/", $html, $relatorio) !== 1) {
            return $this->semCertidao($html, $contexto, $busca->status());
        }

        // 3) O relatório.
        $relatorioUrl = $base.'/CertidaoNegativa/'.html_entity_decode($relatorio[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $documento = $this->pedir('GET', $relatorioUrl, [], $cookies, $timeout, $url);
        $bytes = $documento?->body() ?? '';

        if (! str_starts_with($bytes, '%PDF')) {
            return $this->falha('retry', $documento?->status() ?? 0, 'A certidão do imóvel foi pedida, mas o arquivo não veio do portal.');
        }

        $texto = TextoPdf::melhorEsforco($bytes, true);

        if (preg_match('/INSCR\.?\s*FISCAL[.\s]*:?\s*\d/iu', $texto) !== 1) {
            $poppler = TextoPdf::poppler($bytes);
            $texto = trim($poppler) !== '' ? $poppler : ($this->pdf->texto($bytes) ?: $texto);
        }

        // 🔴 Certidão de outro imóvel nunca é entregue.
        if (preg_match('/INSCR\.?\s*FISCAL[.\s]*:?\s*(\d{1,10})(?!\d)/iu', $texto, $doPdf) !== 1 || ltrim($doPdf[1], '0') !== ltrim($inscricao, '0')) {
            Log::warning('vitoria_tributario: certidão sem a inscrição pedida');

            return $this->falha('retry', 200, 'A certidão devolvida pela prefeitura não traz a inscrição pedida.');
        }

        return new RespostaProvider(
            'sucesso',
            200,
            $contexto + [
                'emitida' => true,
                'status' => $this->statusDoTexto($texto),
                'numero_certidao' => null,
                'emissao_data' => $this->capturar($texto, '/Emiss[ãa]o\s*:\s*(\d{2}\/\d{2}\/\d{4})/iu'),
                'data_validade' => $this->capturar($texto, '/v[áa]lido\s+at[ée]\s+o\s+dia\s+(\d{2}\/\d{2}\/\d{4})/iu'),
                'codigo_autenticidade' => $this->capturar($texto, '/\b([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})\b/i'),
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

    /**
     * Sem botão Emitir: a caixa vermelha diz por quê. Inscrição inválida → não encontrado; pendência ou débito
     * → positiva sem documento; outra frase → fatal com ela. Sem frase, nada se conclui.
     *
     * @param  array<string, string>  $contexto
     */
    private function semCertidao(string $html, array $contexto, int $http): RespostaProvider
    {
        $mensagem = preg_match('/id="ctl00_conteudo_lblMensagemExcluir"[^>]*>(.*?)<\/span>/is', $html, $m) === 1 ? $this->texto($m[1]) : '';

        if ($mensagem === '') {
            return $this->falha('retry', $http, 'A resposta da busca do imóvel no portal da prefeitura não foi reconhecida.');
        }

        if (preg_match('/inv[áa]lid|n[ãa]o\s+(?:encontrad|localizad|cadastrad)/iu', $mensagem) === 1) {
            return new RespostaProvider('nao_encontrado', $http, $contexto + ['mensagem' => $mensagem], $mensagem,
                billable: false, price: 0.0, paginas: $this->paginasColetadas(), origemRespondeu: true);
        }

        if (preg_match('/d[ée]bito|pend[êe]ncia|d[íi]vida|em aberto/iu', $mensagem) === 1) {
            return new RespostaProvider('sucesso', $http, $contexto + ['emitida' => false, 'status' => 'Positiva', 'mensagem' => $mensagem], $mensagem,
                billable: false, price: 0.0, paginas: $this->paginasColetadas(), origemRespondeu: true);
        }

        return $this->falha('fatal', $http, $mensagem, $contexto, origemRespondeu: true);
    }

    /** @return array<string, string> */
    private function ocultos(string $html): array
    {
        preg_match_all('/<input\b[^>]*type="hidden"[^>]*>/i', $html, $m);
        $campos = [];

        foreach ($m[0] as $tag) {
            if (preg_match('/name="([^"]+)"/', $tag, $n) === 1) {
                $campos[$n[1]] = preg_match('/value="([^"]*)"/', $tag, $v) === 1 ? html_entity_decode($v[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
            }
        }

        return $campos;
    }

    private function statusDoTexto(string $texto): ?string
    {
        $t = mb_strtoupper($texto);

        return match (true) {
            preg_match('/POSITIVA COM EFEITOS? DE NEGATIVA|CERTID[ÃA]O DE REGULARIDADE/u', $t) === 1 => 'Positiva com efeito de negativa',
            preg_match('/CERTID[ÃA]O POSITIVA/u', $t) === 1 => 'Positiva',
            preg_match('/CERTID[ÃA]O NEGATIVA/u', $t) === 1 => 'Negativa',
            default => null,
        };
    }

    private function texto(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private function capturar(string $texto, string $regex): ?string
    {
        return preg_match($regex, $texto, $m) === 1 ? trim($m[1]) : null;
    }

    /** @param array<string, string> $corpo */
    private function pedir(string $metodo, string $url, array $corpo, CookieJar $cookies, int $timeout, ?string $referer = null): ?Response
    {
        try {
            $requisicao = Http::withOptions(['cookies' => $cookies, 'allow_redirects' => true])
                ->timeout($timeout)
                ->withHeaders(array_filter([
                    'User-Agent' => (string) config(
                        'consultas.providers.vitoria_tributario.user_agent',
                        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                    ),
                    'Accept-Language' => 'pt-BR,pt;q=0.9',
                    'Referer' => $referer,
                ]));

            return $metodo === 'POST' ? $requisicao->asForm()->post($url, $corpo) : $requisicao->get($url);
        } catch (\Throwable $e) {
            // O endereço do relatório leva uma chave: só o caminho vai ao log.
            Log::warning('vitoria_tributario falhou', ['url' => preg_replace('/\?.*/', '', $url), 'metodo' => $metodo, 'erro' => $e::class]);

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
