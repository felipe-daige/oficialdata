<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pbh\GuiaCndPbh;
use App\Services\Consultas\Providers\Concerns\ColetaPaginasDaOrigem;
use Barryvdh\DomPDF\Facade\Pdf;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Certidão de IPTU de Belo Horizonte, no CNDOnline da PBH (JSF/PrimeFaces), pelo índice cadastral.
 *
 * Origem pública e gratuita, sem login. HTTP puro, sem navegador: medido em 27/11/2026 com duas
 * emissões reais (nº 40.206.221 e 40.206.248). Contrato:
 * `docs/provedores/prefeituras/pbh-cnd-online.md`. Fluxo, na mesma sessão de cookies:
 *  1. GET da página: `action` do form (com `jsessionid`), campos e ViewState.
 *  2. Ajax do rádio `meuForm:customRadio=TIPO4` (IPTU): o painel volta com os dois campos de
 *     mês/ano, cujos nomes `j_idt…` MUDAM entre sessões e por isso são lidos do XML.
 *  3. Token do reCAPTCHA v3 Enterprise pelo CapSolver, sem proxy (o token do datacenter passou).
 *  4. Ajax da pesquisa (`execute=@all`) com período, índice mascarado e token.
 *  5. A resposta traz `window.open('/CNDOnline/guiaCND.xhtml')`; o GET devolve a guia em HTML.
 *
 *  6. A guia se declara "documento auxiliar": a certidão de fato sai da opção "Autenticação"
 *     (`TIPO6`) com nº, exercício, código de controle e data de emissão, mais um token, e abre
 *     `guiaCND2.xhtml` ("CONFIRMAÇÃO DE AUTENTICIDADE / CERTIDÃO DE QUITAÇÃO", medido em
 *     28/11/2026). É ela que se entrega em PDF; se a autenticação falhar, entrega-se a guia, que
 *     continua sendo a representação gráfica oficial com o código de controle.
 *
 * Caso com débito não foi medido: mensagem desconhecida volta `retry` com a página coletada, nunca
 * veredito.
 */
class PbhCndOnlineProvider implements ConsultaProvider
{
    use ColetaPaginasDaOrigem;

    public function __construct(private CapSolver $captcha = new CapSolver) {}

    public function nome(): string
    {
        return 'pbh_cnd_online';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();

        $indice = trim((string) ($params['inscricao'] ?? ''));
        $informado = trim((string) ($params['inscricao_informada'] ?? $indice));
        $contexto = [
            'inscricao' => $informado,
            'municipio' => trim((string) ($params['municipio'] ?? '')) ?: 'Belo Horizonte',
            'uf' => strtoupper(trim((string) ($params['uf'] ?? ''))) ?: 'MG',
        ];

        if ($indice === '') {
            return $this->falha('fatal', 400, 'Consulta sem o índice cadastral do imóvel.');
        }

        $url = (string) config('consultas.providers.pbh_cnd_online.url', 'https://cnd.pbh.gov.br/CNDOnline/');
        $origem = $this->origem($url);
        $timeout = (int) config('consultas.providers.pbh_cnd_online.timeout', 30);
        $cookies = new CookieJar;

        // 1) A página: form, campos e ViewState.
        $pagina = $this->pedir('GET', $url, [], $cookies, $timeout);

        if ($pagina === null || $pagina->status() >= 400) {
            return $this->falha('retry', $pagina?->status() ?? 0, 'O portal de certidões da Prefeitura de Belo Horizonte não abriu.');
        }

        $form = $this->lerFormulario($pagina->body(), $origem);

        if ($form === null) {
            $this->coletarPagina('Página da certidão', 'GET', $url, [], $pagina);

            return $this->falha('retry', $pagina->status(), 'A página de certidões da Prefeitura de Belo Horizonte mudou de formato.');
        }

        // 2) O rádio do IPTU: traz os campos de período.
        $painel = $this->ajax($form['action'], [
            'meuForm' => 'meuForm',
            'meuForm:customRadio' => 'TIPO4',
            'javax.faces.ViewState' => $form['viewstate'],
            'javax.faces.source' => 'meuForm:customRadio',
            'javax.faces.partial.event' => 'change',
            'javax.faces.partial.execute' => 'meuForm:customRadio',
            'javax.faces.partial.render' => 'meuForm:panel',
            'javax.faces.behavior.event' => 'valueChange',
            'javax.faces.partial.ajax' => 'true',
        ], $cookies, $timeout, $url);

        $periodo = $painel === null ? [] : $this->camposDePeriodo($painel->body());

        if (count($periodo) < 2) {
            $this->coletarPagina('Painel do IPTU', 'POST', $form['action'], ['opcao' => 'TIPO4'], $painel);

            return $this->falha('retry', $painel?->status() ?? 0, 'O portal da Prefeitura de Belo Horizonte não abriu o formulário do IPTU.');
        }

        $viewstate = $this->viewState($painel->body()) ?? $form['viewstate'];
        $agora = Carbon::now('America/Sao_Paulo');
        $anos = max(1, (int) config('consultas.providers.pbh_cnd_online.anos_periodo', 5));
        $inicio = '01/'.($agora->year - $anos);
        $fim = $agora->format('m/Y');

        // 3 e 4) Token + pesquisa. "Captcha inválido" tem frase própria: vale tentar com outro token.
        $tentativas = max(1, (int) config('consultas.providers.pbh_cnd_online.tentativas_captcha', 2));
        $resposta = null;
        $mensagem = '';

        for ($tentativa = 1; $tentativa <= $tentativas; $tentativa++) {
            $token = $this->captcha->resolverRecaptchaV3Enterprise(
                (string) config('consultas.providers.pbh_cnd_online.site_key'),
                $url,
                (string) config('consultas.providers.pbh_cnd_online.acao'),
                [],
            );

            if ($token === null || $token === '') {
                return $this->falha('retry', 0, 'Não foi possível obter o token do reCAPTCHA da Prefeitura de Belo Horizonte.');
            }

            $corpo = array_merge($form['campos'], [
                $periodo[0] => $inicio,
                $periodo[1] => $fim,
                'meuForm:customRadio' => 'TIPO4',
                'meuForm:inputIndice' => $indice,
                'meuForm:token' => $token,
                'javax.faces.ViewState' => $viewstate,
                'javax.faces.partial.ajax' => 'true',
                'javax.faces.source' => 'meuForm:pesquisa',
                'javax.faces.partial.execute' => '@all',
                'meuForm:pesquisa' => 'meuForm:pesquisa',
            ]);

            $resposta = $this->ajax($form['action'], $corpo, $cookies, $timeout, $url);

            if ($resposta === null || $resposta->status() >= 400) {
                return $this->falha('retry', $resposta?->status() ?? 0, 'O portal da Prefeitura de Belo Horizonte não respondeu à pesquisa.');
            }

            if ($this->abreGuia($resposta->body())) {
                break;
            }

            $mensagem = $this->mensagem($resposta->body());
            $viewstate = $this->viewState($resposta->body()) ?? $viewstate;

            if (preg_match('/captcha/iu', $mensagem) !== 1) {
                break;
            }
        }

        $this->coletarPagina('Resposta da pesquisa', 'POST', $form['action'], ['indice' => $informado, 'periodo' => "{$inicio} a {$fim}"], $resposta);

        if ($resposta !== null) {
            $viewstate = $this->viewState($resposta->body()) ?? $viewstate;
        }

        if ($resposta === null || ! $this->abreGuia($resposta->body())) {
            // A PBH respondeu sobre ESTE índice com uma frase que não é captcha (débito, índice
            // desconhecido, texto novo): repetir dá o mesmo, e a recusa de um alvo não pode votar
            // como queda e derrubar a fonte para as outras cidades.
            if ($mensagem !== '' && preg_match('/captcha/iu', $mensagem) !== 1) {
                return $this->falha('retry', $resposta?->status() ?? 200,
                    "A Prefeitura de Belo Horizonte não emitiu a certidão: {$mensagem}",
                    origemRespondeu: true, semRetentativa: true);
            }

            $frase = $mensagem !== ''
                ? "A Prefeitura de Belo Horizonte não emitiu a certidão: {$mensagem}"
                : 'A Prefeitura de Belo Horizonte não emitiu a certidão e não disse o motivo.';

            return $this->falha('retry', $resposta?->status() ?? 0, $frase);
        }

        // 5) A guia.
        $urlGuia = $origem.'/CNDOnline/guiaCND.xhtml';
        $guiaHttp = $this->pedir('GET', $urlGuia, [], $cookies, $timeout, $url);
        $html = $guiaHttp?->body() ?? '';
        $guia = GuiaCndPbh::deHtml($html);

        if ($guiaHttp === null || $guiaHttp->status() >= 400 || ! $guia->ehGuia()) {
            $this->coletarPagina('Guia da certidão (não reconhecida)', 'GET', $urlGuia, [], $guiaHttp);

            return $this->falha('retry', $guiaHttp?->status() ?? 0, 'A Prefeitura de Belo Horizonte aceitou a pesquisa, mas a guia da certidão não veio.');
        }

        // 🔴 Guia de outro imóvel nunca é entregue: o comprador levaria a certidão do vizinho.
        if ($this->compacto((string) $guia->indice()) !== $this->compacto($informado)) {
            $this->coletarPagina('Guia da certidão (índice divergente)', 'GET', $urlGuia, [], $guiaHttp);
            Log::warning('pbh_cnd_online: guia de outro índice', ['pedido' => $informado, 'guia' => $guia->indice()]);

            return $this->falha('retry', $guiaHttp->status(), 'A guia devolvida pela Prefeitura de Belo Horizonte é de outro índice cadastral.');
        }

        $this->coletarPagina('Guia da certidão', 'GET', $urlGuia, [], $guiaHttp, principal: false);

        // 6) A certidão de fato, pela autenticação da guia. Sem ela, vale a guia.
        $autenticada = $this->autenticar($form, $viewstate, $guia, $informado, $origem, $url, $cookies, $timeout);
        $documento = $autenticada ?? $guia;
        $html = $autenticada !== null ? $this->ultimaAutenticada : $html;

        $pdf = $this->pdfDaGuia($html, $documento);

        if ($pdf === null) {
            return $this->falha('retry', 200, 'A Prefeitura de Belo Horizonte emitiu a guia, mas o PDF não pôde ser gerado. A certidão será tentada de novo.');
        }

        return new RespostaProvider(
            'sucesso',
            200,
            $contexto + [
                'emitida' => true,
                'status' => $documento->status(),
                'documento_pbh' => $autenticada !== null ? 'certidao_autenticada' : 'documento_auxiliar',
                'numero_certidao' => $guia->numero(),
                'codigo_autenticidade' => $guia->codigoControle(),
                'emissao_data' => $guia->emissao(),
                'data_validade' => $guia->validade(),
                'mensagem' => null,
                // Sobe base64 e é ARQUIVADO pelo job, que apaga a chave em seguida.
                'certidao_pdf_base64' => base64_encode($pdf),
                'certidao_pdf_sha256' => hash('sha256', $pdf),
                'certidao_texto' => $documento->texto(),
            ],
            billable: false,
            price: 0.0,
            paginas: $this->paginasColetadas(),
            origemRespondeu: true,
        );
    }

    /** HTML da última certidão autenticada (a página `guiaCND2.xhtml`), para virar o PDF. */
    private string $ultimaAutenticada = '';

    /**
     * Opção "Autenticação" (`TIPO6`): confirma a guia pelo nº, exercício, código de controle e data,
     * com outro token. Devolve a certidão autenticada, ou `null` (a guia segue valendo).
     *
     * @param  array{action: string, viewstate: string, campos: array<string, string>}  $form
     */
    private function autenticar(array $form, string $viewstate, GuiaCndPbh $guia, string $informado, string $origem, string $url, CookieJar $cookies, int $timeout): ?GuiaCndPbh
    {
        $numero = preg_replace('/\D/', '', (string) $guia->numero()) ?? '';
        $codigo = (string) $guia->codigoControle();
        $emissao = (string) $guia->emissao();
        $exercicio = $guia->exercicio() ?? substr($emissao, -4);

        if ($numero === '' || $codigo === '' || $emissao === '') {
            return null;
        }

        $painel = $this->ajax($form['action'], [
            'meuForm' => 'meuForm',
            'meuForm:customRadio' => 'TIPO6',
            'javax.faces.ViewState' => $viewstate,
            'javax.faces.source' => 'meuForm:customRadio',
            'javax.faces.partial.event' => 'change',
            'javax.faces.partial.execute' => 'meuForm:customRadio',
            'javax.faces.partial.render' => 'meuForm:panel',
            'javax.faces.behavior.event' => 'valueChange',
            'javax.faces.partial.ajax' => 'true',
        ], $cookies, $timeout, $url);

        $campos = $painel === null ? [] : $this->camposDePeriodo($painel->body());

        if (count($campos) < 4) {
            return null;
        }

        $viewstate = $this->viewState($painel->body()) ?? $viewstate;
        $tentativas = max(1, (int) config('consultas.providers.pbh_cnd_online.tentativas_captcha', 2));

        for ($tentativa = 1; $tentativa <= $tentativas; $tentativa++) {
            $token = $this->captcha->resolverRecaptchaV3Enterprise(
                (string) config('consultas.providers.pbh_cnd_online.site_key'),
                $url,
                (string) config('consultas.providers.pbh_cnd_online.acao'),
                [],
            );

            if ($token === null || $token === '') {
                return null;
            }

            $resposta = $this->ajax($form['action'], array_merge($form['campos'], [
                $campos[0] => $numero,
                $campos[1] => $exercicio,
                $campos[2] => $codigo,
                $campos[3] => $emissao,
                'meuForm:customRadio' => 'TIPO6',
                'meuForm:token' => $token,
                'javax.faces.ViewState' => $viewstate,
                'javax.faces.partial.ajax' => 'true',
                'javax.faces.source' => 'meuForm:pesquisa',
                'javax.faces.partial.execute' => '@all',
                'meuForm:pesquisa' => 'meuForm:pesquisa',
            ]), $cookies, $timeout, $url);

            if ($resposta === null || $resposta->status() >= 400) {
                return null;
            }

            if (str_contains($resposta->body(), "window.open('/CNDOnline/guiaCND2.xhtml'")) {
                $pagina = $this->pedir('GET', $origem.'/CNDOnline/guiaCND2.xhtml', [], $cookies, $timeout, $url);
                $certidao = GuiaCndPbh::deHtml($pagina?->body() ?? '');

                // Mesma regra da guia: certidão de outro índice ou outro número nunca é entregue.
                if ($pagina === null || ! $certidao->autenticada()
                    || $this->compacto((string) $certidao->indice()) !== $this->compacto($informado)
                    || preg_replace('/\D/', '', (string) $certidao->numero()) !== $numero) {
                    return null;
                }

                $this->coletarPagina('Certidão autenticada', 'GET', $origem.'/CNDOnline/guiaCND2.xhtml', [], $pagina, principal: false);
                $this->ultimaAutenticada = $pagina->body();

                return $certidao;
            }

            $viewstate = $this->viewState($resposta->body()) ?? $viewstate;

            if (preg_match('/captcha/iu', $this->mensagem($resposta->body())) !== 1) {
                return null;
            }
        }

        return null;
    }

    /**
     * Form `meuForm`: `action` absoluto, ViewState e os campos de texto e ocultos (requerente
     * vazio, chave pública, analytics). Rádio e token entram à parte.
     *
     * @return array{action: string, viewstate: string, campos: array<string, string>}|null
     */
    private function lerFormulario(string $html, string $origem): ?array
    {
        if (preg_match('/<form[^>]*id="meuForm"[^>]*action="([^"]+)"/i', $html, $acao) !== 1) {
            return null;
        }

        $campos = [];

        foreach ($this->inputs($html) as $atributos) {
            $nome = $atributos['name'] ?? '';
            $tipo = strtolower($atributos['type'] ?? 'text');

            if ($nome === '' || in_array($tipo, ['radio', 'checkbox', 'submit', 'button'], true) || $nome === 'meuForm:token') {
                continue;
            }

            $campos[$nome] = html_entity_decode($atributos['value'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        $viewstate = $campos['javax.faces.ViewState'] ?? '';

        if ($viewstate === '') {
            return null;
        }

        $action = html_entity_decode($acao[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return [
            'action' => str_starts_with($action, 'http') ? $action : $origem.$action,
            'viewstate' => $viewstate,
            'campos' => $campos,
        ];
    }

    /** @return list<array<string, string>> */
    private function inputs(string $html): array
    {
        preg_match_all('/<input\b[^>]*>/i', $html, $tags);

        return array_map(function (string $tag): array {
            preg_match_all('/([a-zA-Z_:.-]+)="([^"]*)"/', $tag, $pares, PREG_SET_ORDER);

            return collect($pares)->mapWithKeys(fn (array $p) => [strtolower($p[1]) => $p[2]])->all();
        }, $tags[0]);
    }

    /**
     * Nomes dos campos de mês/ano (inicial, final) no painel do IPTU, na ordem da tela.
     *
     * @return list<string>
     */
    private function camposDePeriodo(string $xml): array
    {
        $nomes = [];

        foreach ($this->inputs($xml) as $atributos) {
            if (str_contains($atributos['class'] ?? '', 'ui-inputmask') && ($atributos['name'] ?? '') !== '') {
                $nomes[] = $atributos['name'];
            }
        }

        return $nomes;
    }

    private function viewState(string $xml): ?string
    {
        return preg_match('/<update id="j_id1:javax\.faces\.ViewState:0"><!\[CDATA\[(.*?)\]\]>/s', $xml, $m) === 1
            ? $m[1]
            : null;
    }

    private function abreGuia(string $xml): bool
    {
        return str_contains($xml, "window.open('/CNDOnline/guiaCND.xhtml'");
    }

    /** Texto das mensagens do painel (`ui-messages`), sem tags. */
    private function mensagem(string $xml): string
    {
        if (preg_match('/<update id="meuForm:j_idt\d+"><!\[CDATA\[(<div[^>]*ui-messages[\s\S]*?)\]\]><\/update>/', $xml, $m) !== 1) {
            return '';
        }

        $texto = html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $texto) ?? $texto);
    }

    private function compacto(string $indice): string
    {
        return strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $indice) ?? '');
    }

    /**
     * A guia vira PDF sem buscar nada de fora e sem executar nada dela (CSS e imagem remotos, PHP e
     * JavaScript ficam de fora). Falha aqui vem DEPOIS da emissão: vira `retry`, não erro interno.
     */
    private function pdfDaGuia(string $html, GuiaCndPbh $documento): ?string
    {
        $limpo = preg_replace('/<script\b[\s\S]*?<\/script>/i', '', $html) ?? $html;

        // A página da PBH com débito traz tabela malformada ("Parent table not found for table
        // cell", medido em 28/11/2026): aí o PDF sai do TEXTO do documento, com todo o conteúdo.
        foreach ([$limpo, $this->htmlDoTexto($documento->texto())] as $versao) {
            try {
                return Pdf::loadHTML($versao)
                    ->setOption('isRemoteEnabled', false)
                    ->setOption('isPhpEnabled', false)
                    ->setOption('isJavascriptEnabled', false)
                    ->setOption('defaultFont', 'DejaVu Sans')
                    ->output();
            } catch (\Throwable $e) {
                // Render que lança deixa o `pcre.jit` desligado no worker (ver ConfiguracaoDompdf).
                \App\Support\Pdf\ConfiguracaoDompdf::restaurar();
                Log::warning('pbh_cnd_online: PDF da guia falhou', ['erro' => $e->getMessage()]);
            }
        }

        return null;
    }

    /** O texto da página, quebrado nos rótulos que a PBH imprime, num HTML simples e válido. */
    private function htmlDoTexto(string $texto): string
    {
        $quebras = '/\s(?=(Codigo de Controle:|C[óo]digo de Controle:|Documento\/Certid|Certid[ãa]o n[ºo°]|Exerc[íi]cio:|Emiss[ãa]o em:|'
            .'Requerimento em:|Validade:|Nome:|CNPJ:|CPF:|Endereco:|Periodo pesquisado:|Indice cadastral|CERTIFICAMOS|'
            .'Ressalvando|PENDENCIAS|Para regulariza|Nos termos))/u';
        $linhas = preg_split($quebras, $texto) ?: [$texto];
        $corpo = implode('', array_map(fn (string $l) => '<p>'.e(trim($l)).'</p>', $linhas));

        return '<!doctype html><html><head><meta charset="utf-8"><style>body{font-family:"DejaVu Sans";font-size:11pt}'
            .'p{margin:0 0 6pt}</style></head><body>'.$corpo
            .'<p style="font-size:9pt;color:#555">Texto da página oficial da Prefeitura de Belo Horizonte (cnd.pbh.gov.br).</p></body></html>';
    }

    private function origem(string $url): string
    {
        $partes = parse_url($url);

        return ($partes['scheme'] ?? 'https').'://'.($partes['host'] ?? 'cnd.pbh.gov.br');
    }

    /** @param array<string, string> $corpo */
    private function ajax(string $url, array $corpo, CookieJar $cookies, int $timeout, string $referer): ?Response
    {
        return $this->pedir('POST', $url, $corpo, $cookies, $timeout, $referer, [
            'Faces-Request' => 'partial/ajax',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);
    }

    /**
     * @param  array<string, string>  $corpo
     * @param  array<string, string>  $extras
     */
    private function pedir(
        string $metodo,
        string $url,
        array $corpo,
        CookieJar $cookies,
        int $timeout,
        ?string $referer = null,
        array $extras = [],
    ): ?Response {
        try {
            $requisicao = Http::withOptions(['cookies' => $cookies, 'allow_redirects' => true])
                ->timeout($timeout)
                ->withHeaders(array_filter([
                    'User-Agent' => (string) config('consultas.providers.pbh_cnd_online.user_agent'),
                    'Accept-Language' => 'pt-BR,pt;q=0.9',
                    'Referer' => $referer,
                ] + $extras));

            return $metodo === 'POST'
                ? $requisicao->asForm()->post($url, $corpo)
                : $requisicao->get($url);
        } catch (\Throwable $e) {
            Log::warning('pbh_cnd_online falhou', ['url' => $url, 'metodo' => $metodo, 'erro' => $e->getMessage()]);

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
