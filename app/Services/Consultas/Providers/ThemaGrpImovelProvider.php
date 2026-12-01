<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Services\Consultas\Providers\Concerns\ColetaPaginasDaOrigem;
use App\Services\Consultas\WebCidadao\CertidaoPdfParser;
use Carbon\CarbonImmutable;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * GRP da Thema (JSF/MyFaces), acesso externo da certidão negativa do imóvel. Primeira cidade: Mauá (429 mil
 * hab.). Gratuito, sem login, com captcha de imagem do MyFaces. O número do programa vai em `entidade` no
 * mapa. Medido em 01/12/2026 (`docs/provedores/prefeituras/thema-grp.md`):
 *
 *  1. GET `{base}/grp/acessoexterno/programaAcessoExterno.faces?codigo={programa}`: página que o JavaScript
 *     envia sozinha, com `{codigo=N}` no campo `.parametros` e a própria URL no `.urlOriginal`.
 *  2. POST desse form → 302 → `grp/tributacao/acessoexterno/certidao/certidao.faces`: setor, quadra e lote
 *     (tamanhos lidos do `maxlength` de cada campo), a imagem do captcha e o link de envio
 *     (`myfaces.oam.submitForm('form', id)`, que vai em `form:_idcl`).
 *  3. POST do form com a palavra lida. Resposta: o `<object id="form:pdfOut_AcessoExterno">` com o endereço
 *     do PDF, ou `span.mensagemTitulo`: "Palavra de Verificação não confere" (outra imagem, na mesma página)
 *     ou "Não foi possível gerar a certidão… só é gerada quando a Inscrição informada não possui débitos".
 *     🔴 Essa frase veio igual para um imóvel de anúncio e para um número inventado (`99.999.999`), então não
 *     prova débito: sai `fatal` com ela, sem veredito e sem cobrar.
 */
class ThemaGrpImovelProvider implements ConsultaProvider
{
    use ColetaPaginasDaOrigem;

    private const CAMPOS = ['form:camposetor', 'form:campoquadra', 'form:campolote'];

    public function __construct(
        private TwoCaptcha $captcha = new TwoCaptcha,
        private CertidaoPdfParser $pdf = new CertidaoPdfParser,
    ) {}

    public function nome(): string
    {
        return 'thema_grp';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();

        $inscricao = preg_replace('/\D/', '', (string) ($params['inscricao'] ?? '')) ?? '';
        $base = rtrim(trim((string) ($params['base_url'] ?? '')), '/');
        $programa = preg_replace('/\D/', '', (string) ($params['entidade'] ?? '')) ?? '';
        $contexto = [
            'inscricao' => $inscricao,
            'municipio' => trim((string) ($params['municipio'] ?? '')),
            'uf' => strtoupper(trim((string) ($params['uf'] ?? ''))),
        ];

        if ($inscricao === '' || $base === '' || $programa === '') {
            return $this->falha('fatal', 400, 'Consulta sem a inscrição do imóvel ou sem o município atendido.');
        }

        $timeout = (int) config('consultas.providers.thema_grp.timeout', 60);
        $cookies = new CookieJar;

        // 1) A página de redirecionamento.
        $entrada = $base.'/grp/acessoexterno/programaAcessoExterno.faces?codigo='.$programa;
        $pagina = $this->pedir('GET', $entrada, [], $cookies, $timeout);

        if ($pagina === null || $pagina->status() >= 400) {
            return $this->falha('retry', $pagina?->status() ?? 0, 'O portal da prefeitura não abriu a tela da certidão do imóvel.');
        }

        $html = $this->utf8($pagina->body());

        if (preg_match('/<form\b[^>]*id="form"[^>]*action="([^"]+)"/', $html, $acao) !== 1
            || preg_match('/name="([^"]+)"[^>]*class="parametros"/', $html, $parametros) !== 1
            || preg_match('/name="([^"]+)"[^>]*class="urlOriginal"/', $html, $original) !== 1) {
            return $this->falha('retry', $pagina->status(), 'A tela da certidão do imóvel mudou de formato e não foi reconhecida.');
        }

        // 2) O formulário da certidão.
        $pagina = $this->pedir('POST', $base.html_entity_decode($acao[1]), [
            $parametros[1] => '{codigo='.$programa.'}',
            $original[1] => $entrada,
            'form:acao' => 'acao',
            'form_SUBMIT' => '1',
            'javax.faces.ViewState' => $this->viewState($html),
        ], $cookies, $timeout, $entrada);

        if ($pagina === null || $pagina->status() >= 400) {
            return $this->falha('retry', $pagina?->status() ?? 0, 'O portal da prefeitura não abriu o formulário da certidão.');
        }

        $html = $this->utf8($pagina->body());
        $this->coletarPagina('Formulário da certidão do imóvel', 'GET', $entrada, [], $pagina, principal: false);
        $partes = $this->partes($html, $inscricao);

        if ($partes === null) {
            return $this->falha('retry', $pagina->status(), 'A tela da certidão do imóvel mudou de formato e não foi reconhecida.');
        }

        if ($partes === []) {
            return $this->falha('fatal', 400, 'A inscrição não tem o formato que a prefeitura pede: setor, quadra e lote, só com números.', $contexto);
        }

        // 3) Captcha e envio; palavra que não confere pede outra imagem, que vem na própria resposta.
        $formUrl = $base.'/grp/tributacao/acessoexterno/certidao/certidao.faces';
        $tentativas = max(1, (int) config('consultas.providers.thema_grp.tentativas_captcha', 3));

        for ($i = 0; $i < $tentativas; $i++) {
            $envio = $this->envio($html);

            if ($envio === null) {
                return $this->falha('retry', 200, 'A tela da certidão do imóvel mudou de formato e não foi reconhecida.');
            }

            $imagem = $this->pedir('GET', $base.$envio['imagem'], [], $cookies, $timeout, $formUrl);

            if ($imagem === null || $imagem->status() >= 400 || ! str_starts_with($imagem->body(), "\x89PNG")) {
                return $this->falha('retry', $imagem?->status() ?? 0, 'O captcha da prefeitura não abriu.');
            }

            $palavra = $this->captcha->resolverImagem(base64_encode($imagem->body()), ['min' => 4, 'max' => 8]);

            if ($palavra === null || $palavra === '') {
                return $this->falha('retry', 0, 'Não foi possível ler o captcha da prefeitura.');
            }

            $resposta = $this->pedir('POST', $formUrl, $partes + $envio['campos'] + [
                $envio['captcha'] => $palavra,
                'form:_idcl' => $envio['botao'],
                'form_SUBMIT' => '1',
            ], $cookies, $timeout, $formUrl);

            if ($resposta === null || $resposta->status() >= 400) {
                return $this->falha('retry', $resposta?->status() ?? 0, 'O portal da prefeitura não respondeu ao pedido da certidão.');
            }

            $html = $this->utf8($resposta->body());

            if (preg_match('/<object\b[^>]*id="form:pdfOut_AcessoExterno"[^>]*data="([^"]+)"/', $html, $objeto) === 1) {
                return $this->documento($base.html_entity_decode($objeto[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $cookies, $timeout, $formUrl, $inscricao, $contexto);
            }

            $mensagem = $this->mensagem($html);

            if ($mensagem !== null && preg_match('/Palavra de Verifica[çc][ãa]o n[ãa]o confere/iu', $mensagem) === 1) {
                continue;
            }

            $this->coletarPagina('Resposta do pedido da certidão', 'POST', $formUrl, ['inscricao' => $inscricao], $resposta);

            if ($mensagem !== null && preg_match('/N[ãa]o foi poss[íi]vel gerar a certid[ãa]o/iu', $mensagem) === 1) {
                return $this->falha('fatal', $resposta->status(), $mensagem, $contexto, origemRespondeu: true);
            }

            return $this->falha('retry', $resposta->status(), $mensagem ?? 'A resposta do pedido da certidão não foi reconhecida.');
        }

        return $this->falha('retry', 200, 'O captcha da prefeitura não foi aceito.');
    }

    /**
     * @param  array<string, string>  $contexto
     */
    private function documento(string $url, CookieJar $cookies, int $timeout, string $referer, string $inscricao, array $contexto): RespostaProvider
    {
        $documento = $this->pedir('GET', $url, [], $cookies, $timeout, $referer);
        $bytes = $documento?->body() ?? '';

        if (! str_starts_with($bytes, '%PDF')) {
            return $this->falha('retry', $documento?->status() ?? 0, 'A certidão do imóvel foi pedida, mas o arquivo não veio do portal.');
        }

        $texto = TextoPdf::melhorEsforco($bytes, true);

        if (preg_match('/Inscri[çc][ãa]o\s*:\s*[\d.]{4}/iu', $texto) !== 1) {
            $poppler = TextoPdf::poppler($bytes);
            $texto = trim($poppler) !== '' ? $poppler : ($this->pdf->texto($bytes) ?: $texto);
        }

        // 🔴 Certidão de outro imóvel nunca é entregue.
        if (preg_match('/Inscri[çc][ãa]o\s*:\s*([\d.\-\/]{4,30}\d)/iu', $texto, $doPdf) !== 1 || preg_replace('/\D/', '', $doPdf[1]) !== $inscricao) {
            Log::warning('thema_grp: certidão sem a inscrição pedida', ['municipio' => $contexto['municipio']]);

            return $this->falha('retry', 200, 'A certidão devolvida pela prefeitura não traz a inscrição pedida.');
        }

        $emissao = $this->dataPorExtenso($texto);
        $dias = preg_match('/validade\s+por\s+(\d{1,3})\s+dias/iu', $texto, $d) === 1 ? (int) $d[1] : null;

        return new RespostaProvider(
            'sucesso',
            200,
            $contexto + [
                'emitida' => true,
                'status' => $this->statusDoTexto($texto),
                'numero_certidao' => $this->capturar($texto, '/N[úu]mero\s*:\s*(\d+\/\d{4})/iu'),
                'emissao_data' => $emissao,
                'data_validade' => $emissao !== null && $dias !== null
                    ? CarbonImmutable::createFromFormat('!d/m/Y', $emissao)->addDays($dias)->format('d/m/Y')
                    : null,
                'codigo_autenticidade' => $this->capturar($texto, '/C[óo]digo\s+de\s+Valida[çc][ãa]o\s*:\s*([0-9A-Z]{2,}(?:\.[0-9A-Z]{2,})+)/iu'),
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
     * A inscrição dividida pelos campos da tela, nos tamanhos do `maxlength` de cada um. `null` quando a tela não
     * tem os campos; `[]` quando a inscrição não cabe neles.
     *
     * @return array<string, string>|null
     */
    private function partes(string $html, string $inscricao): ?array
    {
        $tamanhos = [];

        foreach (self::CAMPOS as $campo) {
            if (preg_match('/<input\b[^>]*name="'.preg_quote($campo, '/').'"[^>]*maxlength="(\d+)"/', $html, $m) !== 1) {
                return null;
            }

            $tamanhos[$campo] = (int) $m[1];
        }

        if (strlen($inscricao) !== array_sum($tamanhos)) {
            return [];
        }

        $partes = [];
        $posicao = 0;

        foreach ($tamanhos as $campo => $tamanho) {
            $partes[$campo] = substr($inscricao, $posicao, $tamanho);
            $posicao += $tamanho;
        }

        return $partes;
    }

    /**
     * O que o envio precisa da página atual: imagem do captcha, nome do campo dela, botão e os demais campos.
     *
     * @return array{imagem: string, captcha: string, botao: string, campos: array<string, string>}|null
     */
    private function envio(string $html): ?array
    {
        if (preg_match('/<img\b[^>]*src="(\/grp\/javax\.faces\.resource\/captcha\.faces[^"]+)"/', $html, $imagem) !== 1
            || preg_match('/<input\b[^>]*name="([^"]+)"[^>]*class="estiloValorCaptcha"/', $html, $captcha) !== 1
            || preg_match("/submitForm\\(\\\\?'form\\\\?',\\\\?'(form:[A-Za-z0-9_:]+)/", $html, $botao) !== 1
            || preg_match('/<form\b[^>]*id="form".*?<\/form>/s', $html, $form) !== 1) {
            return null;
        }

        $campos = [];
        preg_match_all('/<input\b[^>]*>/i', $form[0], $tags);

        foreach ($tags[0] as $tag) {
            if (preg_match('/name="([^"]+)"/', $tag, $n) !== 1 || preg_match('/type="(?:submit|button|image)"/i', $tag) === 1) {
                continue;
            }

            $campos[$n[1]] = preg_match('/value="([^"]*)"/', $tag, $v) === 1 ? html_entity_decode($v[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
        }

        foreach (self::CAMPOS as $campo) {
            unset($campos[$campo]);
        }

        unset($campos[$captcha[1]]);

        return [
            'imagem' => html_entity_decode($imagem[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'captcha' => $captcha[1],
            'botao' => $botao[1],
            'campos' => $campos,
        ];
    }

    private function mensagem(string $html): ?string
    {
        if (preg_match('/<span class="mensagemTitulo">(.*?)<\/span>/is', $html, $m) !== 1) {
            return null;
        }

        $texto = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return $texto !== '' ? $texto : null;
    }

    private function viewState(string $html): string
    {
        return preg_match('/name="javax\.faces\.ViewState"[^>]*value="([^"]*)"/', $html, $m) === 1 ? html_entity_decode($m[1]) : '';
    }

    /** "Mauá, 1 de dezembro de 2026." → 01/12/2026. */
    private function dataPorExtenso(string $texto): ?string
    {
        $meses = ['janeiro' => 1, 'fevereiro' => 2, 'março' => 3, 'marco' => 3, 'abril' => 4, 'maio' => 5, 'junho' => 6,
            'julho' => 7, 'agosto' => 8, 'setembro' => 9, 'outubro' => 10, 'novembro' => 11, 'dezembro' => 12];

        if (preg_match('/,\s*(\d{1,2})\s+de\s+([A-Za-zçÇ]+)\s+de\s+(\d{4})/u', $texto, $m) !== 1 || ! isset($meses[mb_strtolower($m[2])])) {
            return null;
        }

        return sprintf('%02d/%02d/%s', (int) $m[1], $meses[mb_strtolower($m[2])], $m[3]);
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
        return mb_check_encoding($corpo, 'UTF-8') ? $corpo : mb_convert_encoding($corpo, 'UTF-8', 'Windows-1252');
    }

    /** @param array<string, string> $corpo */
    private function pedir(string $metodo, string $url, array $corpo, CookieJar $cookies, int $timeout, ?string $referer = null): ?Response
    {
        try {
            $requisicao = Http::withOptions(['cookies' => $cookies, 'allow_redirects' => true])
                ->timeout($timeout)
                ->withHeaders(array_filter([
                    'User-Agent' => (string) config(
                        'consultas.providers.thema_grp.user_agent',
                        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                    ),
                    'Accept-Language' => 'pt-BR,pt;q=0.9',
                    'Referer' => $referer,
                ]));

            return $metodo === 'POST' ? $requisicao->asForm()->post($url, $corpo) : $requisicao->get($url);
        } catch (\Throwable $e) {
            // O endereço do PDF carrega um token: só o caminho vai ao log.
            Log::warning('thema_grp falhou', ['url' => preg_replace('/[;?].*/', '', $url), 'metodo' => $metodo, 'erro' => $e::class]);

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
