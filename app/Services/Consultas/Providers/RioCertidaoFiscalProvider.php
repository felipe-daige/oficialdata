<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\PrefeituraRio\CertidaoSituacaoFiscalRio;
use App\Services\Consultas\Providers\Concerns\ColetaPaginasDaOrigem;
use Barryvdh\DomPDF\Facade\Pdf;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

/**
 * Certidão de Situação Fiscal e Enfitêutica do IPTU do Rio de Janeiro, pela inscrição imobiliária.
 *
 * Origem pública e gratuita (`www2.rio.rj.gov.br/smf/iptucertfiscal`, ASP clássico), sem login.
 * HTTP puro, sem navegador: medido em 30/11/2026 com três emissões reais. Contrato:
 * `docs/provedores/prefeituras/rio-certidao-fiscal.md`. Cada tentativa é uma sessão nova:
 *  1. GET `default.asp` (cookie de sessão ASP e os da borda);
 *  2. GET `include/captcha.asp`: BMP 130x25, 7 a 9 caracteres com maiúsculas e minúsculas;
 *  3. leitura pelo 2Captcha (o CapSolver devolveu 4 a 6 caracteres em 30/11, sem acerto);
 *  4. POST `default.asp` com `inscricao`, `numcertidao` vazio, `texto_imagem` e `btConsultar`,
 *     nunca antes de `espera_minima` segundos da abertura: antes de ~7 s o portal responde
 *     "Sessão expirada!" mesmo com o código certo (medido: 6 s recusa, 8 s aceita).
 * A resposta é a própria certidão em HTML (vira PDF aqui) ou a tela com a frase em vermelho.
 */
class RioCertidaoFiscalProvider implements ConsultaProvider
{
    use ColetaPaginasDaOrigem;

    public function __construct(private TwoCaptcha $captcha = new TwoCaptcha) {}

    public function nome(): string
    {
        return 'rio_certidao_fiscal';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();

        $inscricao = trim((string) ($params['inscricao'] ?? ''));
        $contexto = [
            'inscricao' => trim((string) ($params['inscricao_informada'] ?? $inscricao)),
            'municipio' => trim((string) ($params['municipio'] ?? '')) ?: 'Rio de Janeiro',
            'uf' => strtoupper(trim((string) ($params['uf'] ?? ''))) ?: 'RJ',
        ];

        if ($inscricao === '') {
            return $this->falha('fatal', 400, 'Consulta sem a inscrição imobiliária do imóvel.');
        }

        $base = rtrim((string) (($params['base_url'] ?? '') ?: config('consultas.providers.rio_iptu.url')), '/');
        $formulario = $base.'/default.asp';
        $timeout = (int) config('consultas.providers.rio_iptu.timeout', 30);
        $espera = max(0, (int) config('consultas.providers.rio_iptu.espera_minima', 10));
        $tentativas = max(1, (int) config('consultas.providers.rio_iptu.tentativas_captcha', 5));
        $certidao = null;
        $resposta = null;
        $cookies = new CookieJar;

        for ($tentativa = 1; $tentativa <= $tentativas; $tentativa++) {
            $cookies = new CookieJar;
            $aberta = microtime(true);
            $pagina = $this->pedir('GET', $formulario, [], $cookies, $timeout);

            if ($pagina === null || $pagina->status() >= 400) {
                return $this->falha('retry', $pagina?->status() ?? 0, 'O portal da certidão de IPTU da Prefeitura do Rio não abriu.');
            }

            // Manutenção vem com status 200 no lugar do formulário (medido em 27, 28 e 30/11/2026,
            // de madrugada): nem pede captcha.
            if (preg_match('/Servi[çc]o em manuten[çc][ãa]o/iu', CertidaoSituacaoFiscalRio::deHtml($pagina->body())->texto()) === 1) {
                return $this->falha('retry', $pagina->status(), 'O portal da certidão de IPTU da Prefeitura do Rio está em manutenção. A certidão será tentada de novo.');
            }

            $imagem = $this->pedir('GET', $base.'/include/captcha.asp', [], $cookies, $timeout, $formulario);
            $png = $imagem === null || $imagem->status() >= 400 ? null : $this->png($imagem->body());

            if ($png === null) {
                return $this->falha('retry', $imagem?->status() ?? 0, 'O captcha da Prefeitura do Rio não abriu.');
            }

            $codigo = $this->captcha->resolverImagem(base64_encode($png), ['case' => true, 'min' => 7, 'max' => 9]);

            if ($codigo === null || $codigo === '') {
                return $this->falha('retry', 0, 'Não foi possível ler o captcha da Prefeitura do Rio.');
            }

            // O portal só aceita 7 a 9 letras e números: leitura de outro tamanho nem é enviada.
            if (preg_match('/^[0-9A-Za-z]{7,9}$/', $codigo) !== 1) {
                continue;
            }

            $falta = $espera * 1000 - (int) round((microtime(true) - $aberta) * 1000);

            if ($falta > 0) {
                Sleep::for($falta)->milliseconds();
            }

            $resposta = $this->pedir('POST', $formulario, [
                'inscricao' => $inscricao,
                'numcertidao' => '',
                'texto_imagem' => $codigo,
                'btConsultar' => 'Consultar',
            ], $cookies, $timeout, $formulario);

            if ($resposta === null || $resposta->status() >= 400) {
                return $this->falha('retry', $resposta?->status() ?? 0, 'O portal da Prefeitura do Rio não respondeu ao pedido da certidão.');
            }

            $documento = CertidaoSituacaoFiscalRio::deHtml($resposta->body());

            if ($documento->ehCertidao()) {
                $certidao = $documento;

                break;
            }

            $mensagem = (string) $documento->mensagem();

            if (preg_match('/C[óo]digo digitado|Sess[ãa]o expirada/iu', $mensagem) === 1) {
                continue;
            }

            $this->coletarPagina('Resposta do pedido', 'POST', $formulario, ['inscricao' => $contexto['inscricao']], $resposta);

            // A prefeitura respondeu sobre ESTA inscrição: repetir dá o mesmo, e a recusa de um
            // alvo não pode votar como queda e derrubar a fonte para as outras cidades.
            if (preg_match('/Inscri[çc][ãa]o Imobili[áa]ria Inv[áa]lida/iu', $mensagem) === 1) {
                return new RespostaProvider('nao_encontrado', $resposta->status(), $contexto + ['mensagem' => $mensagem], $mensagem,
                    billable: false, price: 0.0, paginas: $this->paginasColetadas(), origemRespondeu: true);
            }

            $frase = $mensagem !== ''
                ? "A Prefeitura do Rio não emitiu a certidão: {$mensagem}"
                : 'A Prefeitura do Rio não emitiu a certidão e não disse o motivo.';

            return $this->falha('retry', $resposta->status(), $frase, origemRespondeu: true, semRetentativa: true);
        }

        if ($certidao === null) {
            return $this->falha('retry', $resposta?->status() ?? 0, "O captcha da Prefeitura do Rio não foi aceito em {$tentativas} tentativas.");
        }

        // 🔴 Certidão de outra inscrição nunca é entregue: o comprador levaria a do vizinho.
        $oito = fn (?string $valor) => str_pad(preg_replace('/\D/', '', (string) $valor) ?? '', 8, '0', STR_PAD_LEFT);

        if ($certidao->inscricao() === null || $oito($certidao->inscricao()) !== $oito($inscricao)) {
            $this->coletarPagina('Certidão (inscrição divergente)', 'POST', $formulario, ['inscricao' => $contexto['inscricao']], $resposta);
            Log::warning('rio_certidao_fiscal: certidão de outra inscrição', ['pedido' => $inscricao, 'certidao' => $certidao->inscricao()]);

            return $this->falha('retry', $resposta->status(), 'A certidão devolvida pela Prefeitura do Rio é de outra inscrição.');
        }

        $this->coletarPagina('Certidão de Situação Fiscal e Enfitêutica', 'POST', $formulario, ['inscricao' => $contexto['inscricao']], $resposta, principal: false);

        // CSS e imagens na mesma sessão. A chancela (`assinatura.png`) é obrigatória: a certidão
        // diz que "só será válida ... com chancela do titular da Secretaria Municipal de Fazenda".
        $css = $this->pedir('GET', $base.'/css/certidao.css', [], $cookies, $timeout, $formulario);
        $imagens = [];

        foreach ($certidao->imagens() as $nome) {
            $bytes = $this->pedir('GET', $base.'/imagens/'.$nome, [], $cookies, $timeout, $formulario);

            if ($bytes !== null && $bytes->status() < 400 && @imagecreatefromstring($bytes->body()) !== false) {
                $imagens[$nome] = $bytes->body();
            }
        }

        if (in_array('assinatura.png', $certidao->imagens(), true) && ! isset($imagens['assinatura.png'])) {
            return $this->falha('retry', 200, 'A Prefeitura do Rio emitiu a certidão, mas a chancela da Secretaria de Fazenda não veio. A certidão será tentada de novo.');
        }

        $pdf = $this->pdfDaCertidao($certidao, $css !== null && $css->status() < 400 ? $css->body() : null, $imagens);

        if ($pdf === null) {
            return $this->falha('retry', 200, 'A Prefeitura do Rio emitiu a certidão, mas o PDF não pôde ser gerado. A certidão será tentada de novo.');
        }

        return new RespostaProvider(
            'sucesso',
            200,
            $contexto + [
                'emitida' => true,
                'status' => $certidao->status(),
                'numero_certidao' => $certidao->numero(),
                // O "Verificar Autenticidade" do próprio portal confere pelo número da certidão.
                'codigo_autenticidade' => $certidao->numero(),
                'cib' => $certidao->cib(),
                'emissao_data' => $certidao->emissao(),
                'data_validade' => $certidao->validade(),
                'divida_ativa_total' => $certidao->totalDividaAtiva(),
                'cotas_vencidas' => $certidao->cotasVencidas(),
                'cotas_em_aberto' => $certidao->cotasEmAberto(),
                'informacoes_complementares' => $certidao->informacoesComplementares(),
                'situacao_enfiteutica' => $certidao->situacaoEnfiteutica(),
                'mensagem' => null,
                // Sobe base64 e é ARQUIVADO pelo job, que apaga a chave em seguida.
                'certidao_pdf_base64' => base64_encode($pdf),
                'certidao_pdf_sha256' => hash('sha256', $pdf),
                'certidao_texto' => $certidao->texto(),
            ],
            billable: false,
            price: 0.0,
            paginas: $this->paginasColetadas(),
            origemRespondeu: true,
        );
    }

    /** O BMP do portal, ampliado 3x sem suavizar, em PNG: é o que o solver lê melhor (medido). */
    private function png(string $bmp): ?string
    {
        if ($bmp === '') {
            return null;
        }

        $imagem = @imagecreatefromstring($bmp);

        if ($imagem === false) {
            return null;
        }

        $ampliada = imagescale($imagem, imagesx($imagem) * 3, imagesy($imagem) * 3, IMG_NEAREST_NEIGHBOUR) ?: $imagem;
        ob_start();
        imagepng($ampliada);

        return (string) ob_get_clean() ?: null;
    }

    /**
     * A certidão vira PDF sem buscar nada de fora e sem executar nada dela (CSS e imagem remotos, PHP
     * e JavaScript ficam de fora). Falha aqui vem DEPOIS da emissão: vira `retry`, não erro interno.
     */
    /** @param array<string, string> $imagens */
    private function pdfDaCertidao(CertidaoSituacaoFiscalRio $certidao, ?string $css, array $imagens): ?string
    {
        // A4 deitado na página oficial: em pé, as células de asteriscos alargam a tabela e o dompdf
        // corta a direita (Dívida Apurada, Valor a Pagar e a chancela), visto em 30/11/2026.
        $versoes = [
            [$certidao->htmlParaImpressao($css, $imagens), 'landscape'],
            [$this->htmlDoTexto($certidao->texto()), 'portrait'],
        ];

        foreach ($versoes as [$versao, $orientacao]) {
            try {
                return Pdf::loadHTML($versao)
                    ->setPaper('a4', $orientacao)
                    ->setOption('isRemoteEnabled', false)
                    ->setOption('isPhpEnabled', false)
                    ->setOption('isJavascriptEnabled', false)
                    ->setOption('defaultFont', 'DejaVu Sans')
                    ->output();
            } catch (\Throwable $e) {
                Log::warning('rio_certidao_fiscal: PDF da certidão falhou', ['erro' => $e->getMessage()]);
            }
        }

        return null;
    }

    private function htmlDoTexto(string $texto): string
    {
        $linhas = preg_split('/\s(?=(QUADRO I{1,3}V? - |OBSERVA[ÇC][ÕO]ES:|Contribuinte |Endere[çc]o ))/u', $texto) ?: [$texto];
        $corpo = implode('', array_map(fn (string $l) => '<p>'.e(trim($l)).'</p>', $linhas));

        return '<!doctype html><html><head><meta charset="utf-8"><style>body{font-family:"DejaVu Sans";font-size:11pt}'
            .'p{margin:0 0 6pt}</style></head><body>'.$corpo
            .'<p style="font-size:9pt;color:#555">Texto da página oficial da Prefeitura do Rio de Janeiro (www2.rio.rj.gov.br).</p></body></html>';
    }

    /** @param array<string, string> $corpo */
    private function pedir(string $metodo, string $url, array $corpo, CookieJar $cookies, int $timeout, ?string $referer = null): ?Response
    {
        try {
            $requisicao = Http::withOptions(['cookies' => $cookies, 'allow_redirects' => true])
                ->timeout($timeout)
                ->withHeaders(array_filter([
                    'User-Agent' => (string) config('consultas.providers.rio_iptu.user_agent'),
                    'Accept-Language' => 'pt-BR,pt;q=0.9',
                    'Referer' => $referer,
                ]));

            return $metodo === 'POST'
                ? $requisicao->asForm()->post($url, $corpo)
                : $requisicao->get($url);
        } catch (\Throwable $e) {
            Log::warning('rio_certidao_fiscal falhou', ['url' => $url, 'metodo' => $metodo, 'erro' => $e->getMessage()]);

            return null;
        }
    }

    private function falha(
        string $status,
        int $http,
        string $mensagem,
        ?bool $origemRespondeu = null,
        bool $semRetentativa = false,
    ): RespostaProvider {
        return new RespostaProvider(
            $status,
            $http,
            ['mensagem' => $mensagem],
            $mensagem,
            billable: false,
            price: 0.0,
            paginas: $this->paginasColetadas(),
            origemRespondeu: $origemRespondeu,
            semRetentativa: $semRetentativa,
        );
    }
}
