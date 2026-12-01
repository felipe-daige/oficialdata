<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Services\Consultas\Providers\Concerns\ColetaPaginasDaOrigem;
use App\Services\Consultas\WebCidadao\CertidaoPdfParser;
use Barryvdh\DomPDF\Facade\Pdf;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

/**
 * Siap e-Gov (GeoSiap), certidão de débitos do imóvel pela inscrição, uma instalação por prefeitura
 * (Jacareí, Nilópolis, Japeri, São Gonçalo). Gratuito e sem login; só São Gonçalo tem captcha de imagem.
 * Medido em 01/12/2026 (`docs/provedores/prefeituras/siap-egov.md`), com `{b}` = a `base_url` até `/websis`
 * e `{baw}` = `{b}/siapegov/arrecadacao/baw`:
 *
 *  1. GET `{baw}/certidao.php`: campo `inscricao`. Com captcha há `captcha[id]` e a imagem em
 *     `{b}/captcha/images/{id}.png` (4 letras e números).
 *  2. Só com captcha: POST `{b}/_comum/valida_captcha.php` → JSON com `valido`.
 *  3. POST `{baw}/ajax_busca_imoveis_empresas.php`: "Não foram localizados imóveis…" ou o link
 *     `emitirCertidao.php?inscricao={n}&imob=1`. 🔴 A página traz o nome do dono: nunca é coletada.
 *  4. GET do link, com o `Referer` do formulário (sem ele, "Acesso inválido"). 🔴 O HTML traz, num
 *     comentário de depuração, nome, CPF/CNPJ e dívida do dono, e um token do servidor de relatórios:
 *     nada disso é lido, coletado nem registrado. Interessam só o aviso de débito (Nilópolis) e o
 *     endereço do relatório.
 *  5. GET do relatório, no mesmo host → PDF (Jacareí, São Gonçalo). Um `500` passageiro foi visto: tenta
 *     de novo. São Gonçalo devolve um PDF de AVISO quando há débito, que não é certidão. Nilópolis e
 *     Japeri imprimem a certidão na própria página (`<div class="content">`): o quadro vira PDF aqui, sem
 *     buscar nada de fora além do brasão, no host da prefeitura.
 */
class SiapEgovImovelProvider implements ConsultaProvider
{
    use ColetaPaginasDaOrigem;

    private const DEBITO = '/(Foi localizado d[ée]bito pendente|Constam d[ée]bitos [^.!]{0,60}impedem)/iu';

    public function __construct(
        private TwoCaptcha $captcha = new TwoCaptcha,
        private CertidaoPdfParser $pdf = new CertidaoPdfParser,
    ) {}

    public function nome(): string
    {
        return 'siap_egov';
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
            return $this->falha('fatal', 400, 'Consulta sem a inscrição do imóvel ou sem o município atendido.');
        }

        $timeout = (int) config('consultas.providers.siap_egov.timeout', 60);
        $formUrl = $base.'/siapegov/arrecadacao/baw/certidao.php';
        $tentativas = max(1, (int) config('consultas.providers.siap_egov.tentativas_captcha', 3));
        $cookies = new CookieJar;
        $captchaId = null;
        $liberado = false;

        // 1 e 2) O formulário e, onde houver, o captcha. Recusado, abre outra imagem.
        for ($i = 0; $i < $tentativas && ! $liberado; $i++) {
            $cookies = new CookieJar;
            $form = $this->pedir('GET', $formUrl, [], $cookies, $timeout);

            if ($form === null || $form->status() >= 400) {
                return $this->falha('retry', $form?->status() ?? 0, 'O portal da prefeitura não abriu a tela da certidão do imóvel.');
            }

            $html = $this->utf8($form->body());

            if (! str_contains($html, 'name="inscricao"') || ! str_contains($html, 'ajax_busca_imoveis_empresas.php')) {
                $this->coletarPagina('Formulário da certidão do imóvel', 'GET', $formUrl, [], $form);

                return $this->falha('retry', $form->status(), 'A tela da certidão do imóvel mudou de formato e não foi reconhecida.');
            }

            if ($i === 0) {
                $this->coletarPagina('Formulário da certidão do imóvel', 'GET', $formUrl, [], $form, principal: false);
            }

            if (! str_contains($html, 'captcha[id]')) {
                $liberado = true;
                break;
            }

            if (preg_match('/name="captcha\[id\]"[^>]*value="([a-f0-9]{16,64})"/s', $html, $id) !== 1) {
                return $this->falha('retry', $form->status(), 'O captcha da prefeitura mudou de formato e não foi reconhecido.');
            }

            $imagem = $this->pedir('GET', $base.'/captcha/images/'.$id[1].'.png', [], $cookies, $timeout, $formUrl);

            if ($imagem === null || $imagem->status() >= 400 || ! str_starts_with($imagem->body(), "\x89PNG")) {
                return $this->falha('retry', $imagem?->status() ?? 0, 'O captcha da prefeitura não abriu.');
            }

            $texto = $this->captcha->resolverImagem(base64_encode($imagem->body()), ['min' => 4, 'max' => 6]);

            if ($texto === null || $texto === '') {
                return $this->falha('retry', 0, 'Não foi possível ler o captcha da prefeitura.');
            }

            $valida = $this->pedir('POST', $base.'/_comum/valida_captcha.php', ['captcha' => ['input' => $texto, 'id' => $id[1]]], $cookies, $timeout, $formUrl, ajax: true);

            if ($valida === null || $valida->status() >= 400) {
                return $this->falha('retry', $valida?->status() ?? 0, 'O portal da prefeitura não conferiu o captcha.');
            }

            if ($valida->json('valido') === true) {
                $captchaId = $id[1];
                $liberado = true;
            }
        }

        if (! $liberado) {
            return $this->falha('retry', 200, 'O captcha da prefeitura não foi aceito.');
        }

        // 3) A busca. A página mostra o nome do dono: fica fora das páginas coletadas.
        $corpo = ['inscricao' => $inscricao, 'cpf_cnpj' => '', 'tipo_certidao' => 'imob'];

        if ($captchaId !== null) {
            $corpo['captcha'] = ['id' => $captchaId];
        }

        $lista = $this->pedir('POST', $base.'/siapegov/arrecadacao/baw/ajax_busca_imoveis_empresas.php', $corpo, $cookies, $timeout, $formUrl, ajax: true);

        if ($lista === null || $lista->status() >= 400) {
            return $this->falha('retry', $lista?->status() ?? 0, 'O portal da prefeitura não respondeu à busca do imóvel.');
        }

        $listaHtml = $this->utf8($lista->body());

        if (preg_match('/N[ãa]o foram localizados im[óo]veis[^<$]*/iu', $listaHtml, $m) === 1) {
            $mensagem = trim((string) preg_replace('/\s+/u', ' ', $m[0]));

            return new RespostaProvider('nao_encontrado', $lista->status(), $contexto + ['mensagem' => $mensagem], $mensagem,
                billable: false, price: 0.0, paginas: $this->paginasColetadas(), origemRespondeu: true);
        }

        // 🔴 Só o link da inscrição pedida: outro imóvel da lista nunca é emitido.
        if (preg_match('/emitirCertidao\.php\?inscricao='.preg_quote($inscricao, '/').'&(?:amp;)?imob=1\b/', $listaHtml) !== 1) {
            return $this->falha('retry', $lista->status(), 'A resposta da busca do imóvel no portal da prefeitura não foi reconhecida.');
        }

        // 4) A emissão. A página traz o dono num comentário: só o aviso e o endereço do relatório são lidos.
        $emitir = $this->pedir('GET', $base.'/siapegov/arrecadacao/baw/emitirCertidao.php?inscricao='.$inscricao.'&imob=1', [], $cookies, $timeout, $formUrl);

        if ($emitir === null || $emitir->status() >= 400) {
            return $this->falha('retry', $emitir?->status() ?? 0, 'O portal da prefeitura não abriu a certidão do imóvel.');
        }

        $emitirHtml = (string) preg_replace('/<!--.*?-->/s', '', $this->utf8($emitir->body()));

        if (preg_match('/<div class="alert[^"]*"[^>]*>(.*?)<\/div>/is', $emitirHtml, $aviso) === 1
            && preg_match(self::DEBITO, strip_tags($aviso[1])) === 1) {
            return $this->positivaSemDocumento($this->limpar($aviso[1]), $contexto, $emitir->status());
        }

        $quadro = $this->quadro($emitirHtml);

        if ($quadro !== null) {
            $texto = $this->textoDoHtml($quadro);

            if (! $this->temInscricao($texto, $inscricao)) {
                return $this->outroImovel($contexto);
            }

            $pdf = $this->pdfDoQuadro($quadro, $emitirHtml, $base, $cookies, $timeout, $formUrl);

            if ($pdf === null) {
                return $this->falha('retry', 200, 'A prefeitura emitiu a certidão, mas o PDF não pôde ser gerado. A certidão será tentada de novo.');
            }

            return $this->emitida($pdf, $texto, $contexto);
        }

        $relatorio = $this->relatorio($emitirHtml, $base);

        if ($relatorio === null) {
            return $this->falha('retry', $emitir->status(), 'O portal da prefeitura achou o imóvel, mas não liberou a certidão.');
        }

        // 5) O PDF.
        $bytes = '';
        $status = 0;
        $voltas = max(1, (int) config('consultas.providers.siap_egov.tentativas_relatorio', 3));

        for ($i = 0; $i < $voltas; $i++) {
            if ($i > 0) {
                Sleep::for((int) config('consultas.providers.siap_egov.espera_relatorio', 3))->seconds();
            }

            $documento = $this->pedir('GET', $relatorio, [], $cookies, $timeout, $formUrl);
            $status = $documento?->status() ?? 0;
            $bytes = $documento?->body() ?? '';

            if (str_starts_with($bytes, '%PDF')) {
                break;
            }
        }

        if (! str_starts_with($bytes, '%PDF')) {
            return $this->falha('retry', $status, 'A certidão do imóvel foi pedida, mas o arquivo não veio do portal.');
        }

        $texto = TextoPdf::melhorEsforco($bytes, true);

        if (preg_match('/CERTID[ÃA]O/iu', $texto) !== 1) {
            $texto = $this->pdf->texto($bytes) ?: $texto;
        }

        if (preg_match(self::DEBITO, $texto) === 1) {
            return $this->positivaSemDocumento(
                'Constam débitos anteriores que impedem a geração desta certidão imobiliária. Regularize os débitos para a emissão.',
                $contexto,
                200,
            );
        }

        if (! $this->temInscricao($texto, $inscricao)) {
            return $this->outroImovel($contexto);
        }

        return $this->emitida($bytes, $texto, $contexto);
    }

    /** 🔴 Certidão de outro imóvel nunca é entregue: o número tem de estar no campo da inscrição. */
    private function temInscricao(string $texto, string $inscricao): bool
    {
        return preg_match('/(?:Inscri[çc][ãa]o\s+(?:Cadastral|Imobili[áa]ria)\s*:?|Cadastro\s+Imobili[áa]rio)\s*'.preg_quote($inscricao, '/').'(?!\d)/iu', $texto) === 1;
    }

    /** @param array<string, string> $contexto */
    private function outroImovel(array $contexto): RespostaProvider
    {
        Log::warning('siap_egov: certidão sem a inscrição pedida', ['municipio' => $contexto['municipio']]);

        return $this->falha('retry', 200, 'A certidão devolvida pela prefeitura não traz a inscrição pedida.');
    }

    /** @param array<string, string> $contexto */
    private function emitida(string $bytes, string $texto, array $contexto): RespostaProvider
    {
        return new RespostaProvider(
            'sucesso',
            200,
            $contexto + [
                'emitida' => true,
                'status' => $this->statusDoTexto($texto),
                'numero_certidao' => $this->numero($texto),
                'emissao_data' => $this->capturar($texto, '/emitida\s+em\s+(\d{2}\/\d{2}\/\d{4})/iu'),
                'data_validade' => $this->capturar($texto, '/V[áa]lida\s+at[ée]\s+(\d{2}\/\d{2}\/\d{4})/iu'),
                'codigo_autenticidade' => $this->capturar($texto, '/C[óo]digo\s+de\s+Controle\s+da\s+Certid[ãa]o\s*:?\s*([0-9A-Z][0-9A-Z.\-]{5,40})/iu'),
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
     * O endereço do relatório, só no host da própria prefeitura e por HTTPS (São Gonçalo o escreve em
     * `http://`). Traz um token: nunca vai a log nem às páginas coletadas.
     */
    private function relatorio(string $html, string $base): ?string
    {
        if (preg_match("#window\\.location\\.href\\s*=\\s*'(https?://[^']+/relatorios/[^']+)'#i", $html, $m) !== 1) {
            return null;
        }

        $host = strtolower((string) parse_url($m[1], PHP_URL_HOST));

        if ($host === '' || $host !== strtolower((string) parse_url($base, PHP_URL_HOST))) {
            return null;
        }

        return (string) preg_replace('#^http://#i', 'https://', $m[1]);
    }

    /** O quadro da certidão impressa na página; `null` quando a página não é a certidão. */
    private function quadro(string $html): ?string
    {
        $dom = new \DOMDocument;
        // Acento vira entidade: o `<meta>` da página diz ISO-8859-1 e o DOM leria o UTF-8 errado.
        $ascii = mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8');

        if (@$dom->loadHTML($ascii) === false) {
            return null;
        }

        $xpath = new \DOMXPath($dom);

        foreach ($xpath->query('//div[@class="content"]') ?: [] as $div) {
            if (preg_match('/Certid[ãa]o\s+(Negativa|Positiva)/iu', $div->textContent) !== 1) {
                continue;
            }

            foreach (iterator_to_array($xpath->query('.//script|.//iframe|.//object|.//embed|.//link|.//form', $div) ?: []) as $no) {
                $no->parentNode?->removeChild($no);
            }

            return (string) $dom->saveHTML($div);
        }

        return null;
    }

    private function textoDoHtml(string $html): string
    {
        // Tag vira espaço: `strip_tags` colaria células vizinhas.
        $texto = html_entity_decode((string) preg_replace('/<[^>]+>/', ' ', $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $texto));
    }

    /** O quadro com o CSS da própria página, sem rede: só o brasão, buscado no host da prefeitura e embutido. */
    private function pdfDoQuadro(string $quadro, string $pagina, string $base, CookieJar $cookies, int $timeout, string $referer): ?string
    {
        preg_match('/<style[^>]*>([^<]*\.content[^<]*)<\/style>/i', $pagina, $css);

        $quadro = (string) preg_replace_callback('/<img\b[^>]*\bsrc="([^"]+)"[^>]*>/i', function (array $m) use ($base, $cookies, $timeout, $referer): string {
            if (preg_match('#^(?:\.\./)+(_images/[A-Za-z0-9_./\-]+\.(?:png|jpe?g|gif))$#', $m[1], $caminho) !== 1 || str_contains($caminho[1], '..')) {
                return '';
            }

            $bytes = $this->pedir('GET', $base.'/'.$caminho[1], [], $cookies, $timeout, $referer);
            $tipo = $bytes !== null && $bytes->status() < 400 ? @getimagesizefromstring($bytes->body()) : false;

            return $tipo === false ? '' : '<img style="max-width:90px" src="data:'.$tipo['mime'].';base64,'.base64_encode($bytes->body()).'">';
        }, $quadro);

        $html = '<!doctype html><html><head><meta charset="utf-8"><style>'.($css[1] ?? '')
            .' body,.content,p,td,.esquerda{font-family:"DejaVu Sans"} .content{width:auto}</style></head><body>'.$quadro.'</body></html>';

        try {
            return Pdf::loadHTML($html)
                ->setPaper('a4', 'portrait')
                ->setOption('isRemoteEnabled', false)
                ->setOption('isPhpEnabled', false)
                ->setOption('isJavascriptEnabled', false)
                ->setOption('defaultFont', 'DejaVu Sans')
                ->output();
        } catch (\Throwable $e) {
            Log::warning('siap_egov: PDF da certidão falhou', ['erro' => $e->getMessage()]);

            return null;
        }
    }

    /** @param array<string, string> $contexto */
    private function positivaSemDocumento(string $mensagem, array $contexto, int $http): RespostaProvider
    {
        return new RespostaProvider(
            'sucesso',
            $http,
            $contexto + ['emitida' => false, 'status' => 'Positiva', 'mensagem' => $mensagem],
            $mensagem,
            billable: false,
            price: 0.0,
            paginas: $this->paginasColetadas(),
            origemRespondeu: true,
        );
    }

    private function limpar(string $html): string
    {
        $texto = html_entity_decode(strip_tags((string) preg_replace('/<br\s*\/?>/i', '. ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $texto));
    }

    private function numero(string $texto): ?string
    {
        return preg_match('/N[úu]mero(?:\s+da\s+Certid[ãa]o)?\s*:?\s*(\d+)\s*\/\s*(\d{4})/iu', $texto, $m) === 1 ? $m[1].'/'.$m[2] : null;
    }

    private function statusDoTexto(string $texto): ?string
    {
        $t = mb_strtoupper($texto);

        return match (true) {
            preg_match('/POSITIVA COM EFEITOS? DE NEGATIVA/u', $t) === 1 => 'Positiva com efeito de negativa',
            preg_match('/CERTID[ÃA]O POSITIVA/u', $t) === 1 => 'Positiva',
            preg_match('/CERTID[ÃA]O NEGATIVA/u', $t) === 1 => 'Negativa',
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

    /** @param array<string, mixed> $corpo */
    private function pedir(string $metodo, string $url, array $corpo, CookieJar $cookies, int $timeout, ?string $referer = null, bool $ajax = false): ?Response
    {
        try {
            $requisicao = Http::withOptions(['cookies' => $cookies, 'allow_redirects' => true])
                ->timeout($timeout)
                ->withHeaders(array_filter([
                    'User-Agent' => (string) config(
                        'consultas.providers.siap_egov.user_agent',
                        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                    ),
                    'Accept-Language' => 'pt-BR,pt;q=0.9',
                    'Referer' => $referer,
                    'X-Requested-With' => $ajax ? 'XMLHttpRequest' : null,
                ]));

            return $metodo === 'POST' ? $requisicao->asForm()->post($url, $corpo) : $requisicao->get($url);
        } catch (\Throwable $e) {
            // O endereço do relatório carrega um token: só o host vai ao log, e a mensagem da exceção
            // (que repete a URL) não vai.
            Log::warning('siap_egov falhou', ['host' => parse_url($url, PHP_URL_HOST), 'metodo' => $metodo, 'erro' => $e::class]);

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
