<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Services\Consultas\Providers\Concerns\ColetaPaginasDaOrigem;
use App\Services\Consultas\Tcu\AltchaPow;
use App\Services\Consultas\WebCidadao\CertidaoPdfParser;
use DOMDocument;
use DOMElement;
use DOMXPath;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sistema Tributário Municipal de São Luís/MA (JSF com RichFaces 3): público, gratuito e sem login. A verificação é
 * o ALTCHA (prova de trabalho, `AltchaPow`), um desafio por envio. Duas operações, medidas em 02/01/2027
 * (docs/provedores/prefeituras/sao-luis-stm.md):
 *
 *  - com `documento`: a tela do carnê lista os imóveis do CPF/CNPJ (inscrição e endereço, 10 por página);
 *  - com `inscricao`: a certidão do imóvel. A Negativa recusada por débito tenta a Positiva com efeito de negativa.
 *
 * 🔴 A tela já voltou em branco, sem lista e sem mensagem, para um CNPJ que tem 23 imóveis. Sem a lista e sem a frase
 * da prefeitura nada se conclui: é `retry`, nunca "sem imóvel".
 */
class StmSaoLuisProvider implements ConsultaProvider
{
    use ColetaPaginasDaOrigem;

    private const TELA_IMOVEIS = '/credenciamento/jsp/emissaoIptu/emissaoIptu.jsf';

    private const TELA_CERTIDAO = '/credenciamento/jsp/emissaoCertidao/emissaoPublicaCertidao.jsf';

    /** Trava do laço: 60 páginas são 600 imóveis. Acima disso a lista sai marcada como parcial. */
    private const MAX_PAGINAS = 60;

    private string $base = '';

    private CookieJar $cookies;

    public function __construct(
        private AltchaPow $altcha = new AltchaPow,
        private CertidaoPdfParser $pdf = new CertidaoPdfParser,
    ) {
        $this->cookies = new CookieJar;
    }

    public function nome(): string
    {
        return 'stm_sao_luis';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();
        $this->cookies = new CookieJar;
        $this->base = rtrim((string) (($params['base_url'] ?? '') ?: config('consultas.providers.stm_sao_luis.base_url')), '/');

        $documento = preg_replace('/\D/', '', (string) ($params['documento'] ?? ''));
        $inscricao = preg_replace('/\D/', '', (string) ($params['inscricao'] ?? ''));

        return match (true) {
            $documento !== '' => $this->imoveis($documento),
            $inscricao !== '' => $this->certidao($inscricao, $params),
            default => $this->falha('fatal', 400, 'Consulta sem o CPF/CNPJ ou sem a inscrição do imóvel.'),
        };
    }

    private function imoveis(string $documento): RespostaProvider
    {
        $url = $this->base.self::TELA_IMOVEIS;
        $tela = $this->abrir($url, 'formIptu');

        if ($tela === null) {
            return $this->falha('retry', 0, 'O site da prefeitura de São Luís não abriu a busca de imóveis.');
        }

        $botao = $this->botao($tela['html'], 'Consultar Imóvel');

        // O campo só aceita CPF/CNPJ depois de trocar o tipo de consulta.
        $tela['campos']['formIptu:cmbTipoPessoa'] = '2';
        $tela = $this->acionar($url, $tela, $this->gatilho($tela['html'], 'formIptu:cmbTipoPessoa:1'));
        $campo = $tela === null ? null : $this->campoTexto($tela['html'], 0);

        if ($campo === null || $botao === null || ! $this->verificar($tela)) {
            return $this->falha('retry', 200, 'A busca de imóveis da prefeitura de São Luís mudou de formato ou não liberou a verificação.');
        }

        $tela['campos'][$campo] = $documento;
        $tela = $this->acionar($url, $tela, $botao);

        if ($tela === null) {
            return $this->falha('retry', 0, 'O site da prefeitura de São Luís não respondeu à busca de imóveis.');
        }

        $imoveis = $this->linhas($tela['html']);

        if ($imoveis === []) {
            $mensagem = $this->mensagem($tela['html']);

            return preg_match('/n[ãa]o\s+(?:foi|foram|h[áa]|existe|possui|encontrad|localizad|cadastrad)|nenhum/iu', $mensagem) === 1
                ? new RespostaProvider('nao_encontrado', 200, ['imoveis' => [], 'mensagem' => $mensagem], $mensagem, billable: false, price: 0.0, origemRespondeu: true)
                : $this->falha('retry', 200, $mensagem !== '' ? $mensagem : 'A prefeitura de São Luís não devolveu a lista nem disse que não há imóveis.');
        }

        $parcial = false;

        for ($pagina = 2; str_contains($tela['html'], "'page': '{$pagina}'"); $pagina++) {
            $paginador = preg_match("/Richfaces\\.Datascroller\\('([^']+)'/", $tela['html'], $m) === 1 ? $m[1] : null;

            if ($paginador === null || $pagina > self::MAX_PAGINAS) {
                $parcial = true;
                break;
            }

            $seguinte = $this->acionar($url, $tela, $paginador, [$paginador => (string) $pagina, 'ajaxSingle' => $paginador]);
            $novos = $seguinte === null ? [] : array_diff_key($this->linhas($seguinte['html']), $imoveis);

            // Página que não veio não vira lista completa.
            if ($novos === []) {
                return $this->falha('retry', 200, "A prefeitura de São Luís parou na página {$pagina} da lista de imóveis.");
            }

            $imoveis += $novos;
            $tela = $seguinte;
        }

        return new RespostaProvider('sucesso', 200, [
            'imoveis' => array_values($imoveis),
            'total' => count($imoveis),
            'parcial' => $parcial,
        ], billable: false, price: 0.0, origemRespondeu: true);
    }

    /** @param array<string, mixed> $params */
    private function certidao(string $inscricao, array $params): RespostaProvider
    {
        $contexto = [
            'inscricao' => $inscricao,
            'municipio' => trim((string) ($params['municipio'] ?? 'São Luís')),
            'uf' => strtoupper(trim((string) ($params['uf'] ?? 'MA'))),
        ];
        $recusa = '';

        // Sem débito sai a Negativa. Débito parcelado ou suspenso só sai no outro modelo.
        foreach (['/^CERTID[ÃA]O NEGATIVA/iu', '/^CERTID[ÃA]O POSITIVA COM EFEITO/iu'] as $modelo) {
            $tela = $this->pedirCertidao($inscricao, $modelo);

            if ($tela instanceof RespostaProvider) {
                return $tela;
            }

            if (str_contains($tela['html'], 'btImprimirCertidao')) {
                return $this->baixar($tela, $contexto);
            }

            $recusa = $this->mensagem($tela['html']);

            if (preg_match('/d[ée]bito|pend[êe]ncia|d[íi]vida/iu', $recusa) !== 1) {
                break;
            }
        }

        if ($recusa === '') {
            return $this->falha('retry', 200, 'A prefeitura de São Luís não emitiu a certidão nem disse o motivo.');
        }

        if (preg_match('/inv[áa]lid|n[ãa]o\s+(?:foi\s+)?(?:encontrad|localizad|cadastrad)/iu', $recusa) === 1) {
            return new RespostaProvider('nao_encontrado', 200, $contexto + ['mensagem' => $recusa], $recusa, billable: false, price: 0.0, origemRespondeu: true);
        }

        if (preg_match('/d[ée]bito|pend[êe]ncia|d[íi]vida/iu', $recusa) === 1) {
            return new RespostaProvider('sucesso', 200, $contexto + ['emitida' => false, 'status' => 'Positiva', 'mensagem' => $recusa], $recusa,
                billable: false, price: 0.0, origemRespondeu: true);
        }

        return $this->falha('fatal', 200, $recusa, $contexto, origemRespondeu: true);
    }

    /** @return array{html: string, campos: array<string, string>, form: string}|RespostaProvider */
    private function pedirCertidao(string $inscricao, string $modelo): array|RespostaProvider
    {
        $url = $this->base.self::TELA_CERTIDAO;
        $mudou = fn () => $this->falha('retry', 200, 'A tela da certidão da prefeitura de São Luís não abriu ou mudou de formato.');
        $html = (string) $this->pedir('GET', $url)?->body();
        $radio = preg_match('/<input type="radio"[^>]*name="([^"]+)" id="([^"]+)" value="3"/', $html, $r) === 1 ? $r : null;

        if ($radio === null) {
            return $mudou();
        }

        // O topo do site tem outro formulário com o mesmo endereço: vale o que tem a escolha do tipo.
        $form = explode(':', $radio[1])[0];

        $tela = ['html' => $html, 'campos' => $this->campos($html, $form), 'form' => $form];
        $tela['campos'][$radio[1]] = '3';
        $tela = $this->acionar($url, $tela, $this->gatilho($html, $radio[2]));
        $campo = $tela === null ? null : $this->campoTexto($tela['html'], 0);

        if ($campo === null || ! str_contains($tela['html'], 'Inscri')) {
            return $mudou();
        }

        // A lupa ao lado do campo carrega o imóvel: sem endereço, a inscrição não existe na prefeitura.
        $tela['campos'][$campo] = $inscricao;
        $lupa = preg_match('/class="btn btn-success add-on"[^>]*id="([^"]+)"/', $tela['html'], $l) === 1 ? $l[1] : null;
        $formulario = $this->xpath($tela['html']);
        $tela = $this->acionar($url, $tela, $lupa);

        if ($tela === null) {
            return $mudou();
        }

        if ($this->mensagem($tela['html']) !== '') {
            return $tela;
        }

        $tela['campos'][$campo] = $inscricao;
        $opcao = null;
        foreach ($formulario->query('//select[contains(@name, "colecaoModelos")]/option') as $o) {
            if (preg_match($modelo, trim($o->textContent)) === 1) {
                $opcao = [$o->parentNode->getAttribute('name'), $o->getAttribute('value')];
            }
        }
        $finalidade = null;
        foreach ($formulario->query('//input[@type="text" and @maxlength="280"]') as $i) {
            $finalidade = $i->getAttribute('name');
        }

        if ($opcao === null || $finalidade === null) {
            return $mudou();
        }

        $tela['campos'][$opcao[0]] = $opcao[1];
        $tela['campos'][$finalidade] = 'Conferência da situação fiscal do imóvel';
        $botao = $this->botao($html, 'Emitir certidão');

        if ($botao === null || ! $this->verificar($tela)) {
            return $mudou();
        }

        return $this->acionar($url, $tela, $botao) ?? $mudou();
    }

    /**
     * @param  array{html: string, campos: array<string, string>, form: string}  $tela
     * @param  array<string, string>  $contexto
     */
    private function baixar(array $tela, array $contexto): RespostaProvider
    {
        $xpath = $this->xpath($tela['html']);
        $form = $xpath->query('//form[.//*[contains(@id, "btImprimirCertidao")]]')->item(0);

        if (! $form instanceof DOMElement) {
            return $this->falha('retry', 200, 'A certidão foi emitida, mas o botão de impressão não foi reconhecido.');
        }

        $botao = $form->getAttribute('id').':btImprimirCertidao';
        $arquivo = $this->pedir('POST', $this->absoluta($form->getAttribute('action')), $this->campos($tela['html'], $form->getAttribute('id')) + [$botao => $botao]);
        $bytes = (string) $arquivo?->body();

        if (! str_starts_with($bytes, '%PDF')) {
            return $this->falha('retry', $arquivo?->status() ?? 0, 'A certidão do imóvel foi emitida, mas o arquivo não veio do site da prefeitura.');
        }

        $texto = TextoPdf::poppler($bytes);
        $texto = trim($texto) !== '' ? $texto : (string) $this->pdf->texto($bytes);

        // 🔴 Certidão de outro imóvel nunca é entregue.
        if (! str_contains((string) preg_replace('/\D/', '', $texto), $contexto['inscricao'])) {
            Log::warning('stm_sao_luis: certidão sem a inscrição pedida');

            return $this->falha('retry', 200, 'A certidão devolvida pela prefeitura não traz a inscrição pedida.');
        }

        return new RespostaProvider('sucesso', 200, $contexto + [
            'emitida' => true,
            'status' => preg_match('/POSITIVA\s+COM\s+EFEITO/iu', $texto) === 1 ? 'Positiva com efeito de negativa'
                : (preg_match('/CERTID[ÃA]O\s+NEGATIVA/iu', $texto) === 1 ? 'Negativa' : null),
            'numero_certidao' => $this->capturar($texto, '/N[ÚU]MERO\s+DA\s+CERTID[ÃA]O\s*:\s*([\d\/.-]+)/iu'),
            'emissao_data' => now('America/Sao_Paulo')->format('d/m/Y'),
            'data_validade' => $this->capturar($texto, '/Validade\s*:\s*(\d{2}\/\d{2}\/\d{4})/iu'),
            'codigo_autenticidade' => $this->capturar($texto, '/\b([0-9A-F]{32})\b/'),
            'cib' => $this->capturar($texto, '/CIB\s*:\s*([0-9A-Z]{8})\b/u'),
            'mensagem' => null,
            // Sobe base64 e é ARQUIVADO pelo job, que apaga a chave em seguida.
            'certidao_pdf_base64' => base64_encode($bytes),
            'certidao_pdf_sha256' => hash('sha256', $bytes),
            'certidao_texto' => $texto,
        ], billable: false, price: 0.0, origemRespondeu: true);
    }

    /** @return array{html: string, campos: array<string, string>, form: string}|null */
    private function abrir(string $url, string $form): ?array
    {
        $html = (string) $this->pedir('GET', $url)?->body();
        $campos = $this->campos($html, $form);

        return isset($campos['javax.faces.ViewState']) ? ['html' => $html, 'campos' => $campos, 'form' => $form] : null;
    }

    /**
     * Um clique do RichFaces: manda o formulário inteiro mais o parâmetro do botão. A resposta traz só o pedaço que
     * mudou, e por isso os campos novos se somam aos que já estavam na tela.
     *
     * @param  array{html: string, campos: array<string, string>, form: string}  $tela
     * @param  array<string, string>|null  $extras
     * @return array{html: string, campos: array<string, string>, form: string}|null
     */
    private function acionar(string $url, array $tela, ?string $alvo, ?array $extras = null): ?array
    {
        if ($alvo === null) {
            return null;
        }

        $resposta = $this->pedir('POST', $url, ['AJAXREQUEST' => '_viewRoot'] + ($extras ?? [$alvo => $alvo]) + $tela['campos']);

        if ($resposta === null || $resposta->status() >= 400) {
            return null;
        }

        // O A4J redireciona por cabeçalho: a tela seguinte vem numa leitura à parte.
        $destino = $resposta->header('Location');
        if (trim($resposta->body()) === '' || $resposta->header('Ajax-Response') === 'redirect') {
            $resposta = $destino !== '' ? $this->pedir('GET', $this->absoluta($destino, $url)) : null;
        }

        $html = (string) $resposta?->body();
        $novos = $this->campos($html);
        unset($novos['altcha']);

        return $html === '' ? null : ['html' => $html, 'campos' => $novos + $tela['campos'], 'form' => $tela['form']];
    }

    /** @param array{html: string, campos: array<string, string>, form: string} $tela */
    private function verificar(array &$tela): bool
    {
        $desafio = $this->pedir('GET', $this->base.'/credenciamento/altcha/desafio')?->json();
        $solucao = is_array($desafio) ? $this->altcha->resolver($desafio, 30) : null;

        if ($solucao === null) {
            return false;
        }

        $tela['campos']['altcha'] = $tela['campos'][$tela['form'].':altchaPayload'] = $solucao;

        return true;
    }

    /** @return array<string, array{inscricao: string, endereco: string}> */
    private function linhas(string $html): array
    {
        $imoveis = [];

        foreach ($this->xpath($html)->query('//tbody[contains(@id, "itImoveis:tb")]/tr') as $tr) {
            $celulas = $tr->getElementsByTagName('td');
            $inscricao = preg_replace('/\D/', '', (string) $celulas->item(0)?->textContent);

            if (strlen($inscricao) >= 10) {
                $imoveis['i'.$inscricao] = ['inscricao' => $inscricao, 'endereco' => $this->limpo((string) $celulas->item(1)?->textContent)];
            }
        }

        return $imoveis;
    }

    private function mensagem(string $html): string
    {
        $textos = [];
        foreach ($this->xpath($html)->query('//*[contains(@class, "pf-messages-") and contains(@class, "-detail")]') as $no) {
            $textos[] = $this->limpo($no->textContent);
        }

        $mensagem = implode(' ', array_unique(array_filter($textos)));

        // Parte das frases sai do site com o acento codificado duas vezes ("ImÃ³vel").
        if (str_contains($mensagem, 'Ã')) {
            $simples = mb_convert_encoding($mensagem, 'ISO-8859-1', 'UTF-8');
            $mensagem = mb_check_encoding($simples, 'UTF-8') ? $simples : $mensagem;
        }

        return (string) preg_replace('/^[A-Z]+\d+-\d+:\s*/', '', $mensagem);
    }

    /** @return array<string, string> */
    private function campos(string $html, ?string $form = null): array
    {
        $xpath = $this->xpath($html);
        $raiz = $form === null ? '//' : '//form[@id="'.$form.'"]//';
        $campos = [];

        foreach ($xpath->query($raiz.'input[@name] | '.$raiz.'select[@name]') as $no) {
            $tipo = strtolower($no->getAttribute('type'));
            if (($tipo === 'radio' || $tipo === 'checkbox') && ! $no->hasAttribute('checked')) {
                continue;
            }
            if (! $no->hasAttribute('disabled')) {
                $campos[$no->getAttribute('name')] = $no->getAttribute('value');
            }
        }

        return $campos;
    }

    private function campoTexto(string $html, int $indice): ?string
    {
        $no = $this->xpath($html)->query('//input[@type="text" and @name]')->item($indice);

        return $no instanceof DOMElement ? $no->getAttribute('name') : null;
    }

    private function botao(string $html, string $rotulo): ?string
    {
        foreach ($this->xpath($html)->query('//a[@id]') as $a) {
            if ($this->limpo($a->textContent) === $rotulo) {
                return $a->getAttribute('id');
            }
        }

        return null;
    }

    /** Parâmetro que o `onchange` do elemento manda: não é o id dele. */
    private function gatilho(string $html, string $id): ?string
    {
        $no = $this->xpath($html)->query('//*[@id="'.$id.'"]')->item(0);

        return $no instanceof DOMElement && preg_match("/'parameters':\\{'([^']+)'/", $no->getAttribute('onchange'), $m) === 1 ? $m[1] : null;
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.($html === '' ? '<p></p>' : $html), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($dom);
    }

    private function limpo(string $texto): string
    {
        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $texto));
    }

    private function capturar(string $texto, string $regex): ?string
    {
        return preg_match($regex, $texto, $m) === 1 ? trim($m[1]) : null;
    }

    /** O site publica endereços relativos e em http: a leitura fica sempre no https do próprio host. */
    private function absoluta(string $url, string $atual = ''): string
    {
        $caminho = (string) parse_url($url, PHP_URL_PATH);
        if (! str_starts_with($caminho, '/')) {
            $caminho = dirname((string) parse_url($atual, PHP_URL_PATH)).'/'.$caminho;
        }
        $consulta = parse_url($url, PHP_URL_QUERY);

        return $this->base.$caminho.($consulta ? '?'.$consulta : '');
    }

    /** @param array<string, string> $corpo */
    private function pedir(string $metodo, string $url, array $corpo = []): ?Response
    {
        try {
            $requisicao = Http::withOptions(['cookies' => $this->cookies, 'allow_redirects' => true])
                ->timeout((int) config('consultas.providers.stm_sao_luis.timeout', 40))
                ->withHeaders([
                    'User-Agent' => (string) config('consultas.providers.stm_sao_luis.user_agent'),
                    'Accept-Language' => 'pt-BR,pt;q=0.9',
                ]);

            return $metodo === 'POST' ? $requisicao->asForm()->post($url, $corpo) : $requisicao->get($url);
        } catch (\Throwable $e) {
            Log::warning('stm_sao_luis falhou', ['url' => preg_replace('/[;?].*/', '', $url), 'metodo' => $metodo, 'erro' => $e::class]);

            return null;
        }
    }

    /** @param array<string, mixed> $contexto */
    private function falha(string $status, int $http, string $mensagem, array $contexto = [], bool $origemRespondeu = false): RespostaProvider
    {
        return new RespostaProvider($status, $http, $contexto + ['mensagem' => $mensagem], $mensagem,
            billable: false, price: 0.0, origemRespondeu: $origemRespondeu);
    }
}
