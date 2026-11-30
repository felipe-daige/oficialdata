<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Providers\Concerns\ColetaPaginasDaOrigem;
use App\Services\Consultas\WebCidadao\CertidaoPdfParser;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Tributos Web (Smarapd/SIL), sistema tributário de prefeitura: certidão negativa de débitos do
 * IMÓVEL pela inscrição imobiliária.
 *
 * Primo do `WebCidadaoProvider`: origem pública, gratuita e sem login, que emite documento da
 * própria prefeitura. Município novo no mesmo sistema é UMA LINHA de config
 * (`consultas.cnd_imovel_municipal.municipios`), não classe nova. Pelo censo de 26/11/2026 é o
 * fornecedor de maior população entre os sistemas municipais identificados: Vila Velha, Serra,
 * Cariacica e Guarapari no ES, e 18 cidades de SP.
 *
 * 🔴 **Ele roda no domínio da PREFEITURA**, não num host do fornecedor (`…/tbw/loginWeb.jsp`). Por
 * isso a base vem do município, e o caminho do servlet e do captcha é lido da tela, nunca fixado.
 *
 * Protocolo, medido em Vila Velha em 26/11/2026 (`docs/provedores/prefeituras/tributos-web.md`):
 *
 *  1. GET `{base}/loginWeb.jsp?execobj=ServicosWebSite&tab=tabCertNegImovel` abre a sessão (cookie).
 *  2. GET `{captcha}` (`/tbw/getCaptcha.jpg`) na MESMA sessão: captcha de IMAGEM, não reCAPTCHA.
 *  3. POST no `action` do form (`/tbw/servlet/controle`) com `cmd=&parametros=&submitedType=fastSubmit
 *     &tag={prefixo}btngerar` + os campos do form. Resposta em texto: `true¬{id}` ou `false¬{msg}`.
 *  4. POST `cmd=checkrel&parametros={id}` → `true` quando o relatório está pronto.
 *  5. POST `cmd=finalizar&parametros=ExecRel,{id}&submitedType=toNewWin` → 302 para
 *     `/tbw/resultados/{código}.pdf`.
 * 🔴 Os passos 4 e 5 vão com TODOS os campos do formulário, como o `fastSubmit`/`toNewWin` do
 * portal: sem eles o servlet responde `<error>null</error>` (medido em Vila Velha, 28/11/2026,
 * primeira emissão real: `{id}` = `CertidaoNegativadeDebito`, certidão nº 273801/2026).
 *
 * ⚠️ **Os passos 4 e 5 vêm do JavaScript do portal (`retornoi25` + `jsSubmit.js`) e ainda não foram
 * exercidos com inscrição real.** Por isso o `%PDF` é exigido antes de chamar qualquer coisa de
 * certidão, e o que não for PDF volta `retry` com a página arquivada para inspeção.
 *
 * ⚠️ O prefixo dos campos (`i25`) é gerado pelo sistema a partir da posição da aba, e pode mudar
 * entre municípios ou versões: é lido do `id` do botão `…btngerar`, nunca fixado.
 */
class TributosWebProvider implements ConsultaProvider
{
    use ColetaPaginasDaOrigem;

    public function __construct(
        private CapSolver $captcha = new CapSolver,
        private CertidaoPdfParser $pdf = new CertidaoPdfParser,
    ) {}

    public function nome(): string
    {
        return 'tributos_web';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();

        $inscricao = trim(preg_replace('/\s+/', ' ', (string) ($params['inscricao'] ?? '')) ?? '');
        $base = rtrim(trim((string) ($params['base_url'] ?? '')), '/');
        $aba = trim((string) ($params['aba'] ?? 'tabCertNegImovel')) ?: 'tabCertNegImovel';
        $municipio = trim((string) ($params['municipio'] ?? ''));
        $documentoDono = preg_replace('/\D/', '', (string) ($params['documento_proprietario'] ?? '')) ?? '';
        $uf = strtoupper(trim((string) ($params['uf'] ?? '')));

        if ($inscricao === '' || $base === '') {
            return $this->falha('fatal', 400, 'Consulta sem a inscrição do imóvel ou sem o município atendido.');
        }

        $timeout = (int) config('consultas.providers.tributos_web.timeout', 45);
        $tentativas = max(1, (int) config('consultas.providers.tributos_web.tentativas_captcha', 2));
        $cookies = new CookieJar;

        // 1) A aba da certidão. Abre a sessão e traz o form, o prefixo dos campos e o captcha.
        $entrada = $base.'/loginWeb.jsp?execobj=ServicosWebSite&tab='.urlencode($aba);
        $tela = $this->pedir('GET', $entrada, [], $cookies, $timeout);

        if ($tela === null || $tela->status() >= 400) {
            return $this->falha('retry', $tela?->status() ?? 0, 'O sistema da prefeitura não abriu a tela da certidão do imóvel.');
        }

        $this->coletarPagina('Formulário da certidão do imóvel', 'GET', $entrada, ['tab' => $aba], $tela, principal: false);

        $form = $this->lerFormulario($tela->body(), $base);

        if ($form === null) {
            return $this->falha('retry', $tela->status(), 'A tela da certidão do imóvel mudou de formato e não foi reconhecida.');
        }

        // Variante com o documento do dono (Mogi das Cruzes, Itaquaquecetuba, Cariacica, Sertãozinho,
        // Cubatão): o servidor procura o PAR inscrição + CPF/CNPJ do proprietário, e com o campo vazio
        // responde "não localizado" para todo imóvel (medido em 29 e 30/11/2026). Sem documento, não
        // adianta gastar captcha.
        $comDono = array_key_exists($form['prefixo'].'cnpj', $form['campos']);

        if ($comDono && $documentoDono === '') {
            return $this->falha('fatal', 400, 'Esta prefeitura só emite a certidão do imóvel com o CPF/CNPJ do proprietário junto da inscrição.');
        }

        // 2 e 3) Captcha + envio. Captcha errado tem resposta própria da origem ("Texto da imagem
        //        incorreto."), então dá para tentar de novo com imagem nova sem confundir com
        //        "não achou". Cada tentativa custa uma resolução (~US$ 0,0008).
        $retorno = null;
        $envio = null;

        for ($tentativa = 1; $tentativa <= $tentativas; $tentativa++) {
            $imagem = $this->pedir('GET', $form['captcha'].'?'.mt_rand(), [], $cookies, $timeout, $entrada);

            if ($imagem === null || $imagem->status() >= 400 || $imagem->body() === '') {
                return $this->falha('retry', $imagem?->status() ?? 0, 'O sistema da prefeitura não entregou a imagem do captcha.');
            }

            $texto = $this->captcha->resolverImagem(base64_encode($imagem->body()));

            if ($texto === null) {
                return $this->falha('retry', 0, 'Não foi possível ler o captcha do sistema da prefeitura.');
            }

            $corpo = [
                'cmd' => '',
                'parametros' => '',
                'submitedType' => 'fastSubmit',
                'tag' => $form['prefixo'].'btngerar',
            ] + array_merge($form['campos'], [
                $form['prefixo'].'inscricao' => $inscricao,
                $form['prefixo'].'captchafield' => $texto,
            ], $comDono ? [$form['prefixo'].'cnpj' => $documentoDono] : []);

            $envio = $this->pedir('POST', $form['action'], $corpo, $cookies, $timeout, $entrada);

            if ($envio === null || $envio->status() >= 400) {
                return $this->falha('retry', $envio?->status() ?? 0, 'O sistema da prefeitura não respondeu ao pedido da certidão.');
            }

            $retorno = $this->lerRetorno($envio->body());

            if ($retorno === null || $retorno['ok'] || ! $this->captchaRecusado($retorno['valor'])) {
                break;
            }
        }

        $this->coletarPagina(
            'Resposta do pedido da certidão',
            'POST',
            $form['action'],
            ['inscricao' => $inscricao, 'captcha' => '[omitido]'],
            $envio,
        );

        if ($retorno === null) {
            return $this->falha('retry', $envio?->status() ?? 0, 'A resposta do sistema da prefeitura não foi reconhecida.');
        }

        $contexto = ['inscricao' => $inscricao, 'municipio' => $municipio, 'uf' => $uf];

        if (! $retorno['ok']) {
            return $this->recusa($retorno['valor'], $contexto, $envio?->status() ?? 200, $comDono);
        }

        // 4) O relatório está pronto? O portal pergunta antes de abrir a janela do PDF, mandando o
        //    formulário inteiro (inscrição e captcha inclusos) junto com o comando.
        $id = $retorno['valor'];
        $doFormulario = array_diff_key($corpo, array_flip(['cmd', 'parametros', 'submitedType', 'tag']));
        $pronto = $this->pedir('POST', $form['action'], array_merge($doFormulario, [
            'cmd' => 'checkrel', 'parametros' => $id, 'submitedType' => 'fastSubmit', 'tag' => '',
        ]), $cookies, $timeout, $entrada);

        if ($pronto === null || trim($pronto->body()) !== 'true') {
            $this->coletarPagina('Verificação do relatório', 'POST', $form['action'], ['cmd' => 'checkrel'], $pronto);

            return $this->falha('retry', $pronto?->status() ?? 0, 'A prefeitura aceitou o pedido, mas não liberou o documento da certidão.');
        }

        // 5) O documento.
        $documento = $this->pedir('POST', $form['action'], array_merge($doFormulario, [
            'cmd' => 'finalizar', 'parametros' => 'ExecRel,'.$id, 'submitedType' => 'toNewWin', 'tag' => '',
        ]), $cookies, $timeout, $entrada);

        $bytes = $this->pdfDe($documento, $base, $cookies, $timeout, $entrada);

        // `%PDF` separa documento de "página de erro com HTTP 200". Gravar HTML como certidão
        // entregaria papel falso ao comprador.
        if ($bytes === null) {
            $this->coletarPagina('Documento da certidão (não veio PDF)', 'POST', $form['action'], ['cmd' => 'finalizar'], $documento);

            return $this->falha('retry', $documento?->status() ?? 0, 'A certidão do imóvel foi gerada, mas o arquivo não veio do portal.');
        }

        $texto = $this->pdf->texto($bytes);

        // 🔴 Certidão de outra inscrição nunca é entregue: o comprador levaria a do vizinho. O
        // parser lê o texto fora de ordem, então procura-se a inscrição em qualquer ponto.
        if (! $this->textoTemInscricao($texto, $inscricao)) {
            Log::warning('tributos_web: certidão sem a inscrição pedida', ['inscricao' => $inscricao, 'municipio' => $municipio]);

            return $this->falha('retry', 200, 'A certidão devolvida pela prefeitura não traz a inscrição pedida.');
        }

        return new RespostaProvider(
            'sucesso',
            200,
            $contexto + [
                'emitida' => true,
                'status' => $this->statusDoTexto($texto),
                'numero_certidao' => $this->capturar($texto, '/N[úu]mero da Certid[ãa]o\s*:?\s*([0-9][0-9.\/-]{2,30})/iu')
                    ?? $this->capturar($texto, '/Certid[ãa]o\s+(?:N[ºo°.]*|N[úu]mero)\s*:?\s*([0-9][0-9.\/-]{2,30})/iu'),
                'emissao_data' => $this->capturar($texto, '/(?:emitid[ao]|emiss[ãa]o)[^0-9]{0,40}(\d{2}\/\d{2}\/\d{4})/iu'),
                // Vila Velha: o parser põe a data ANTES do rótulo ("28/12/2026 Esta Certidão é
                // valida até:"), então vale também a data colada antes dele.
                'data_validade' => $this->capturar($texto, '/(?:v[áa]lid[ao]|validade)[^0-9]{0,40}(\d{2}\/\d{2}\/\d{4})/iu')
                    ?? $this->capturar($texto, '/(\d{2}\/\d{2}\/\d{4})\s+Esta Certid[ãa]o [ée] v[áa]lida/iu'),
                'codigo_autenticidade' => $this->capturar($texto, '/(?:autenticidade|c[óo]digo de controle|verifica[çc][ãa]o)\s*:?\s*([A-Z0-9.-]{6,60})/iu'),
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
     * O que muda entre municípios e versões: o `action` do form, o prefixo dos campos da aba, o
     * caminho do captcha e os campos ocultos que o portal reenvia em todo `fastSubmit`.
     *
     * @return array{action: string, prefixo: string, captcha: string, campos: array<string, string>}|null
     */
    public function lerFormulario(string $html, string $base): ?array
    {
        if (! preg_match('/<form\b[^>]*\bid=[\'"]form[\'"][^>]*>/i', $html, $tagForm)
            || ! preg_match('/\baction=[\'"]([^\'"]+)[\'"]/i', $tagForm[0], $action)) {
            return null;
        }

        if (! preg_match('/\bid=[\'"](i\d+)btngerar[\'"]/i', $html, $prefixo)) {
            return null;
        }

        $p = $prefixo[1];

        if (! preg_match('/name=[\'"]'.$p.'inscricao[\'"]/i', $html)
            || ! preg_match('/name=[\'"]'.$p.'captchafield[\'"]/i', $html)
            || ! preg_match('/\bsrc=[\'"]([^\'"]*getCaptcha[^\'"?]*)/i', $html, $captcha)) {
            return null;
        }

        $campos = [];

        foreach ($this->inputs($html) as $nome => $valor) {
            // `cmd`, `parametros`, `submitedType` e `tag` vão na frente, com o valor do envio. O
            // servlet lê o PRIMEIRO valor de um nome repetido; aqui eles nem chegam a repetir.
            if (in_array($nome, ['cmd', 'parametros', 'submitedType', 'tag'], true)) {
                continue;
            }

            $campos[$nome] = $valor;
        }

        return [
            'action' => $this->absoluta($action[1], $base),
            'prefixo' => $p,
            'captcha' => $this->absoluta(html_entity_decode($captcha[1]), $base),
            'campos' => $campos,
        ];
    }

    /**
     * Campos que o `getObjetos()` do portal manda sem lista explícita: inputs com nome, menos rádio,
     * checkbox e botão. É o mesmo corpo que funcionou no teste de 26/11.
     *
     * @return array<string, string>
     */
    private function inputs(string $html): array
    {
        preg_match_all('/<input\b[^>]*>/i', $html, $tags);

        $campos = [];

        foreach ($tags[0] as $tag) {
            if (! preg_match('/\bname=[\'"]([^\'"]+)[\'"]/i', $tag, $nome)) {
                continue;
            }

            if (preg_match('/\btype=[\'"](radio|checkbox|button|submit|image)[\'"]/i', $tag)) {
                continue;
            }

            preg_match('/\bvalue=[\'"]([^\'"]*)[\'"]/i', $tag, $valor);
            $campos[$nome[1]] ??= html_entity_decode($valor[1] ?? '');
        }

        return $campos;
    }

    /**
     * `true¬{id}` ou `false¬{mensagem}`. O separador é o `¬` (U+00AC); o portal antigo pode
     * responder em Latin-1, então a resposta é normalizada para UTF-8 antes de partir.
     *
     * @return array{ok: bool, valor: string}|null
     */
    public function lerRetorno(string $corpo): ?array
    {
        $corpo = trim($corpo);

        if (! mb_check_encoding($corpo, 'UTF-8')) {
            $corpo = mb_convert_encoding($corpo, 'UTF-8', 'ISO-8859-1');
        }

        if (! preg_match('/^(true|false)¬(.*)$/su', $corpo, $m)) {
            return null;
        }

        // Mogi e Cariacica mandam a frase em HTML com entidades e um `¬` sobrando no fim.
        $valor = $m[1] === 'true' ? trim($m[2]) : trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\0\x0B¬");

        return ['ok' => $m[1] === 'true', 'valor' => $valor];
    }

    private function captchaRecusado(string $mensagem): bool
    {
        $m = mb_strtolower($mensagem);

        return str_contains($m, 'imagem incorret') || str_contains($m, 'captcha');
    }

    /**
     * A prefeitura respondeu e NÃO emitiu. Três desfechos, e eles não são a mesma coisa:
     *
     *  - inscrição inexistente ("Nenhum cadastro foi encontrado.", medido) → `nao_encontrado`;
     *  - recusa por débito do imóvel → veredito sobre o imóvel, entregue como certidão POSITIVA sem
     *    documento. ⚠️ A frase exata ainda não foi medida: casa-se por "débito/dívida/pendência";
     *  - qualquer outra frase → `fatal` sem veredito (não cobra), com a frase da origem preservada.
     *    Captcha ainda errado depois das tentativas cai em `retry`.
     *
     * "Foram encontradas/detectadas restrições" (Cariacica e Mogi, 30/11/2026, imóveis de leilão com
     * IPTU atrasado) também é recusa por débito.
     *
     * @param  array{inscricao: string, municipio: string, uf: string}  $contexto
     */
    private function recusa(string $mensagem, array $contexto, int $http, bool $comDono = false): RespostaProvider
    {
        $m = mb_strtolower($mensagem);

        if ($this->captchaRecusado($mensagem)) {
            return $this->falha('retry', $http, 'O captcha do sistema da prefeitura não foi aceito.');
        }

        if (str_contains($m, 'nenhum cadastro') || str_contains($m, 'não encontrad') || str_contains($m, 'nao encontrad')
            || str_contains($m, 'inexistente') || str_contains($m, 'não localizad') || str_contains($m, 'nao localizad')) {
            if ($comDono) {
                $mensagem .= ' Confira a inscrição e se o CPF/CNPJ consultado é o do dono no cadastro da prefeitura.';
            }

            return new RespostaProvider(
                'nao_encontrado',
                $http,
                $contexto + ['mensagem' => $mensagem],
                $mensagem,
                billable: false,
                price: 0.0,
                paginas: $this->paginasColetadas(),
                origemRespondeu: true,
            );
        }

        if (preg_match('/d[ée]bito|d[íi]vida|pend[êe]ncia|em aberto|restri[çc]/u', $m) === 1) {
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

        return new RespostaProvider(
            'fatal',
            $http,
            $contexto + ['mensagem' => $mensagem],
            $mensagem !== '' ? $mensagem : 'O sistema da prefeitura não emitiu a certidão do imóvel.',
            billable: false,
            price: 0.0,
            paginas: $this->paginasColetadas(),
            origemRespondeu: true,
        );
    }

    /**
     * Os bytes do PDF. A janela do `toNewWin` pode responder o próprio PDF ou uma página que o
     * embute/redireciona; no segundo caso segue-se UM link, e só se ele também for PDF.
     */
    private function pdfDe(?Response $resposta, string $base, CookieJar $cookies, int $timeout, string $referer): ?string
    {
        if ($resposta === null || $resposta->status() >= 400) {
            return null;
        }

        $corpo = $resposta->body();

        if (str_starts_with($corpo, '%PDF')) {
            return $corpo;
        }

        if (! preg_match('/(?:src|href|data)\s*=\s*[\'"]([^\'"]+)[\'"]|location(?:\.href)?\s*=\s*[\'"]([^\'"]+)[\'"]/i', $corpo, $link)) {
            return null;
        }

        $alvo = html_entity_decode($link[1] !== '' ? $link[1] : ($link[2] ?? ''));

        if ($alvo === '' || str_starts_with($alvo, 'javascript:') || str_starts_with($alvo, '#')) {
            return null;
        }

        $seguinte = $this->pedir('GET', $this->absoluta($alvo, $base), [], $cookies, $timeout, $referer);
        $bytes = $seguinte?->body() ?? '';

        return str_starts_with($bytes, '%PDF') ? $bytes : null;
    }

    /**
     * Tipo da certidão pelo TEXTO do PDF. ⚠️ Gerador ainda não medido: se o texto não for legível
     * ou não disser o tipo, o status fica `null` e a fonte entrega "emitida, tipo não lido", nunca
     * "Negativa" por suposição.
     */
    private function statusDoTexto(string $texto): ?string
    {
        $t = mb_strtoupper($texto);

        return match (true) {
            str_contains($t, 'POSITIVA COM EFEITO') => 'Positiva com efeito de negativa',
            str_contains($t, 'CERTIDÃO POSITIVA') || str_contains($t, 'CERTIDAO POSITIVA') => 'Positiva',
            str_contains($t, 'CERTIDÃO NEGATIVA') || str_contains($t, 'CERTIDAO NEGATIVA') => 'Negativa',
            default => null,
        };
    }

    /** A inscrição pedida aparece no texto, com ou sem pontos e espaços entre os dígitos. */
    private function textoTemInscricao(string $texto, string $inscricao): bool
    {
        $digitos = preg_replace('/\D/', '', $inscricao) ?? '';

        if ($digitos === '') {
            return false;
        }

        $padrao = '/(?<!\d)'.implode('[.\s\/-]*', str_split($digitos)).'(?!\d)/u';

        return preg_match($padrao, $texto) === 1;
    }

    private function capturar(string $texto, string $regex): ?string
    {
        return preg_match($regex, $texto, $m) === 1 ? trim($m[1]) : null;
    }

    private function absoluta(string $caminho, string $base): string
    {
        if (preg_match('#^https?://#i', $caminho)) {
            return $caminho;
        }

        $partes = parse_url($base);
        $origem = ($partes['scheme'] ?? 'https').'://'.($partes['host'] ?? '').(isset($partes['port']) ? ':'.$partes['port'] : '');

        return str_starts_with($caminho, '/') ? $origem.$caminho : $base.'/'.$caminho;
    }

    /** @param array<string, string> $corpo */
    private function pedir(
        string $metodo,
        string $url,
        array $corpo,
        CookieJar $cookies,
        int $timeout,
        ?string $referer = null,
    ): ?Response {
        try {
            $requisicao = Http::withOptions(['cookies' => $cookies, 'allow_redirects' => true])
                ->timeout($timeout)
                ->withHeaders(array_filter([
                    'User-Agent' => (string) config(
                        'consultas.providers.tributos_web.user_agent',
                        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                    ),
                    'Accept-Language' => 'pt-BR,pt;q=0.9',
                    'Referer' => $referer,
                ]));

            return $metodo === 'POST'
                ? $requisicao->asForm()->post($url, $corpo)
                : $requisicao->get($url);
        } catch (\Throwable $e) {
            Log::warning('tributos_web falhou', ['url' => $url, 'metodo' => $metodo, 'erro' => $e->getMessage()]);

            return null;
        }
    }

    private function falha(string $status, int $http, string $mensagem): RespostaProvider
    {
        return new RespostaProvider(
            $status,
            $http,
            ['mensagem' => $mensagem],
            $mensagem,
            billable: false,
            price: 0.0,
            paginas: $this->paginasColetadas(),
        );
    }
}
