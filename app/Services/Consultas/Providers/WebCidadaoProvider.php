<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Providers\Concerns\ColetaPaginasDaOrigem;
use App\Services\Consultas\WebCidadao\CertidaoPdfParser;
use App\Support\Documento;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * WebCidadão (Memory Informática) — certidão de débitos municipais direto do sistema da prefeitura.
 *
 * Primo do `CetesbProvider` e do `SiamProvider`: origem pública, gratuita, sem login e sem
 * emolumento. A diferença é que aqui a origem **emite documento de verdade** — PDF com número de
 * controle, chave de autenticidade e QR de validação —, então o comprovante NÃO é nosso: é dela.
 *
 * 🔴 **Existe para o município que o provedor não cobre.** A `cnd_municipal` atende 78 prefeituras
 * pela InfoSimples; fora dessa lista o cliente ficava sem caminho nenhum (Piumhi/MG estava assim
 * desde que a UTAM pediu). Um município novo aqui é UMA LINHA de config, não classe nova — desde
 * que rode WebCidadão, que é o mesmo sistema em dezenas de cidades.
 *
 * 🔴 **O formulário é protegido por reCAPTCHA v2**, e é isso que torna esta origem cara de operar
 * apesar de gratuita: cada consulta gasta uma resolução do CapSolver (~US$ 0,0008, dinheiro nosso).
 * Falhar ali devolve `retry`, nunca `sucesso` com resultado vazio — captcha não resolvido não é
 * "nada consta".
 *
 * ⚠️ **Os ids do JSF são gerados (`j_idt72`, `j_idt112`…) e mudam a cada deploy da Memory.** Nada
 * aqui pode ter id fixo no código: tudo é lido do HTML a cada consulta, pelo que é ESTÁVEL — a
 * classe `cpfOuCnpj` do campo, o `javax.faces.ViewState`, e o `addSubmitParam` do botão. A primeira
 * versão fixou os ids e teria quebrado calada na primeira atualização do portal.
 *
 * ⚠️ **O POST vai `application/x-www-form-urlencoded`, não `multipart`** — apesar de o `<form>`
 * declarar `enctype="multipart/form-data"`. Medido em 2026-08-27: o Cloudflare da Memory derruba o
 * multipart com `403` e passa o urlencoded, que o JSF processa igual.
 *
 * Contrato medido e armadilhas: `docs/plataforma/camada-consultas/webcidadao.md`.
 */
class WebCidadaoProvider implements ConsultaProvider
{
    use ColetaPaginasDaOrigem;

    /** O portal manda o navegador nesta rota quando a certidão saiu. */
    private const ROTA_EXIBIR = '/pages/certidaodebitos/exibircertidaodebito.xhtml';

    private const ROTA_PDF = '/gerarPdf?pfdrid_c=true';

    public function __construct(
        private CapSolver $captcha = new CapSolver,
        private CertidaoPdfParser $parser = new CertidaoPdfParser,
    ) {}

    public function nome(): string
    {
        return 'webcidadao';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();

        $documento = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';
        $codAux = trim((string) ($params['cod_aux'] ?? ''));
        $municipio = trim((string) ($params['municipio'] ?? ''));
        $uf = strtoupper(trim((string) ($params['uf'] ?? '')));

        if ($documento === '' || $codAux === '') {
            return $this->falha('fatal', 400, 'Consulta sem documento ou sem o código do município.');
        }

        $base = rtrim((string) config('consultas.providers.webcidadao.base_url'), '/');
        $timeout = (int) config('consultas.providers.webcidadao.timeout', 45);
        $cookies = new \GuzzleHttp\Cookie\CookieJar;

        // 1) A tela da certidão. Traz o ViewState e os ids desta versão do portal.
        $entrada = $base.'/login?codAux='.urlencode($codAux).'&pagina=CERTIDAO_DEBITO';
        $tela = $this->pedir('GET', $entrada, [], $cookies, $timeout);

        if ($tela === null || $tela->status() >= 400) {
            return $this->falha('retry', $tela?->status() ?? 0, 'O sistema da prefeitura não abriu a tela da certidão.');
        }

        $this->coletarPagina('Formulário da certidão', 'GET', $entrada, ['codAux' => $codAux], $tela, principal: false);

        $formulario = $this->lerFormulario($tela->body());

        if ($formulario === null) {
            return $this->falha('retry', $tela->status(), 'A tela da certidão mudou de formato e não foi reconhecida.');
        }

        // 2) O captcha. Sem token não se envia nada: o POST voltaria a mesma tela, e "voltou a tela"
        //    é indistinguível de "não achou" — foi assim que a primeira medição se enganou.
        $token = $formulario['sitekey'] !== null
            ? $this->captcha->resolverRecaptchaV2($formulario['sitekey'], $formulario['url'])
            : null;

        if ($formulario['sitekey'] !== null && $token === null) {
            return $this->falha('retry', 0, 'Não foi possível responder ao captcha do sistema da prefeitura.');
        }

        // 3) O envio.
        $corpo = [
            $formulario['form'] => $formulario['form'],
            $formulario['campo'] => $documento,
            $formulario['botao'] => $formulario['botao'],
            'javax.faces.ViewState' => $formulario['view_state'],
        ];

        if ($formulario['radio'] !== null) {
            // Opção 0 = busca por CPF/CNPJ (as outras são inscrição imobiliária e econômica).
            $corpo[$formulario['radio']] = '0';
        }

        if ($token !== null) {
            $corpo['g-recaptcha-response'] = $token;
        }

        $envio = $this->pedir('POST', $formulario['url'], $corpo, $cookies, $timeout, $formulario['url']);

        if ($envio === null || $envio->status() >= 400) {
            return $this->falha('retry', $envio?->status() ?? 0, 'O sistema da prefeitura não respondeu à consulta.');
        }

        $this->coletarPagina(
            'Resposta da consulta',
            'POST',
            $formulario['url'],
            ['documento' => $documento, 'g-recaptcha-response' => '[omitido]'],
            $envio,
        );

        $aviso = $this->mensagemDoPortal($envio->body());

        // 4) Certidão emitida? O portal só oferece "Visualizar Certidão" quando ela existe.
        if (! $this->emitiu($envio->body())) {
            return $this->semCertidao($aviso, $documento, $municipio, $uf, $envio->status());
        }

        $exibir = $this->pedir('GET', $base.self::ROTA_EXIBIR, [], $cookies, $timeout, $formulario['url']);
        $pdf = $this->pedir('GET', $base.self::ROTA_PDF, [], $cookies, $timeout, $base.self::ROTA_EXIBIR);

        $bytes = $pdf?->body() ?? '';

        // O `%PDF` é a checagem que separa "documento" de "página de erro com HTTP 200" — o portal
        // devolve HTML quando a sessão expira, e gravar isso como certidão entregaria papel falso.
        if ($exibir === null || ! str_starts_with($bytes, '%PDF')) {
            return $this->falha('retry', $pdf?->status() ?? 0, 'A certidão foi emitida, mas o arquivo não veio do portal.');
        }

        $campos = $this->parser->extrair($bytes);
        $texto = $campos['texto'];
        unset($campos['texto']);

        return new RespostaProvider(
            'sucesso',
            200,
            $campos + [
                'documento' => $documento,
                'municipio' => $municipio,
                'uf' => $uf,
                'mensagem' => $aviso,
                // O PDF sobe base64 e é ARQUIVADO pelo job, que apaga a chave em seguida: certidão
                // inteira em jsonb incharia `consulta_resultados` sem servir a consulta nenhuma.
                'certidao_pdf_base64' => base64_encode($bytes),
                'certidao_pdf_sha256' => hash('sha256', $bytes),
                'certidao_texto' => $texto,
            ],
            billable: false,
            price: 0.0,
            paginas: $this->paginasColetadas(),
        );
    }

    /**
     * Lê da tela o que muda entre versões do portal. Id fixo aqui é dívida com data marcada.
     *
     * @return array{url: string, form: string, campo: string, botao: string, radio: string|null, view_state: string, sitekey: string|null}|null
     */
    private function lerFormulario(string $html): ?array
    {
        // O campo do documento é marcado por CLASSE (`cpfOuCnpj`), que é escolha de quem escreveu a
        // tela — ao contrário do id, que o JSF gera.
        if (! preg_match('/<input[^>]*class="[^"]*cpfOuCnpj[^"]*"[^>]*>/i', $html, $campoTag)
            || ! preg_match('/name="([^"]+)"/i', $campoTag[0], $campo)) {
            return null;
        }

        if (! preg_match('/name="javax\.faces\.ViewState"[^>]*value="([^"]+)"/i', $html, $viewState)
            && ! preg_match('/id="javax\.faces\.ViewState"[^>]*value="([^"]+)"/i', $html, $viewState)) {
            return null;
        }

        // 🔴 O formulário certo é o que CONTÉM o campo do documento — a tela tem mais de um.
        // Pegar o primeiro `addSubmitParam` da página submetia o diálogo de LOGIN (`j_idt16`,
        // botão "Entrar"), que responde `200` com a mesma tela: parecia consulta sem resultado.
        $formulario = $this->formularioDoCampo($html, $campo[1]);

        if ($formulario === null) {
            return null;
        }

        // O botão "Pesquisar" é um commandLink: o parâmetro que ACIONA a ação é o próprio id dele,
        // declarado no `addSubmitParam` do onclick. Sem ele o POST re-renderiza a tela sem pesquisar.
        $botao = $this->botaoDeEnvio($formulario['html'], $formulario['id']);

        if ($botao === null) {
            return null;
        }

        preg_match('/name="([^"]*customRadio)"/i', $formulario['html'], $radio);
        preg_match('/sitekey:"([^"]+)"/i', $html, $sitekey);

        $base = rtrim((string) config('consultas.providers.webcidadao.host', 'https://webcidadao.com.br'), '/');

        return [
            'url' => $formulario['action'] !== null ? $base.$formulario['action'] : $base.'/web-cidadao-web'.self::ROTA_EXIBIR,
            'form' => $formulario['id'],
            'campo' => $campo[1],
            'botao' => $botao,
            'radio' => $radio[1] ?? null,
            'view_state' => html_entity_decode($viewState[1]),
            'sitekey' => $sitekey[1] ?? null,
        ];
    }

    /**
     * O `<form>` que contém um dado campo, com id e action.
     *
     * @return array{id: string, action: string|null, html: string}|null
     */
    private function formularioDoCampo(string $html, string $campo): ?array
    {
        if (! preg_match_all('/<form\b[^>]*>.*?<\/form>/is', $html, $formularios)) {
            return null;
        }

        foreach ($formularios[0] as $formulario) {
            if (! str_contains($formulario, 'name="'.$campo.'"')
                || ! preg_match('/<form[^>]*\bid="([^"]+)"/i', $formulario, $id)) {
                continue;
            }

            preg_match('/<form[^>]*\baction="([^"]+)"/i', $formulario, $action);

            return ['id' => $id[1], 'action' => $action[1] ?? null, 'html' => $formulario];
        }

        return null;
    }

    /**
     * Id do commandLink de envio DENTRO do formulário da busca. Preferimos o rotulado
     * "Pesquisar"/"Consultar"; se o rótulo mudar, vale o primeiro envio daquele formulário — que
     * já não é o do login, porque o escopo aqui é o formulário certo.
     */
    private function botaoDeEnvio(string $formulario, string $formId): ?string
    {
        if (! preg_match_all("/addSubmitParam\(&#39;([^&]+)&#39;,\s*\{&#39;([^&]+)&#39;/", $formulario, $entidades, PREG_SET_ORDER)
            && ! preg_match_all("/addSubmitParam\('([^']+)',\s*\{'([^']+)'/", $formulario, $entidades, PREG_SET_ORDER)) {
            return null;
        }

        $candidatos = [];

        foreach ($entidades as $achado) {
            if ($achado[1] === $formId) {
                $candidatos[] = $achado[2];
            }
        }

        if ($candidatos === []) {
            return null;
        }

        foreach ($candidatos as $id) {
            if (preg_match('/id="'.preg_quote($id, '/').'"[^>]*>(?:(?!<\/a>).){0,400}(Pesquisar|Consultar|Emitir)/isu', $formulario) === 1) {
                return $id;
            }
        }

        return $candidatos[0];
    }

    /**
     * 🔴 "Visualizar Certidão" é o ÚNICO sinal confiável de emissão.
     *
     * A frase `Resposta da soma errada!` está no HTML desde o primeiro GET — é template de diálogo
     * escondido, não mensagem de erro. Procurá-la faria toda consulta parecer captcha reprovado,
     * inclusive as bem-sucedidas (medido em 2026-08-27, duas vezes).
     */
    private function emitiu(string $html): bool
    {
        return preg_match('/Visualizar\s+Certid/iu', $html) === 1
            || str_contains($html, 'exibircertidaodebito');
    }

    /** A mensagem que o portal mostra em cima da tela (`Growl` do PrimeFaces), quando mostra. */
    private function mensagemDoPortal(string $html): ?string
    {
        if (! preg_match('/msgs:\[(.*?)\]\}/s', $html, $bloco)
            || ! preg_match('/summary:"([^"]*)"/', $bloco[1], $m)) {
            return null;
        }

        // O PrimeFaces escreve a mensagem como literal JS: além das barras invertidas, ela traz
        // `\uXXXX` (o travessão de "CNPJ NÃO LOCALIZADO – PROCURE…" vem assim). `stripcslashes`
        // não conhece essa forma e deixava "u2013" no meio da frase que o cliente lê.
        $mensagem = preg_replace_callback(
            '/\\\\u([0-9a-fA-F]{4})/',
            fn ($u) => mb_convert_encoding(pack('n', hexdec($u[1])), 'UTF-8', 'UTF-16BE'),
            $m[1],
        ) ?? $m[1];

        $mensagem = trim(stripcslashes($mensagem));

        return $mensagem !== '' ? $mensagem : null;
    }

    /**
     * Sem certidão. O portal distingue dois casos, e eles NÃO são a mesma coisa: cadastro
     * inexistente (o alvo não é contribuinte daquele município) e recusa de emissão.
     */
    private function semCertidao(?string $aviso, string $documento, string $municipio, string $uf, int $status): RespostaProvider
    {
        $texto = mb_strtolower((string) $aviso);

        $naoCadastrado = $texto !== '' && (
            str_contains($texto, 'não localizado')
            || str_contains($texto, 'nao localizado')
            || str_contains($texto, 'não encontrado')
            || str_contains($texto, 'sem cadastro')
        );

        return new RespostaProvider(
            $naoCadastrado ? 'nao_encontrado' : 'retry',
            $status,
            ['documento' => $documento, 'municipio' => $municipio, 'uf' => $uf, 'mensagem' => $aviso],
            $aviso ?? 'O sistema da prefeitura não emitiu a certidão.',
            billable: false,
            price: 0.0,
            paginas: $this->paginasColetadas(),
        );
    }

    /** @param array<string, string> $corpo */
    private function pedir(
        string $metodo,
        string $url,
        array $corpo,
        \GuzzleHttp\Cookie\CookieJar $cookies,
        int $timeout,
        ?string $referer = null,
    ): ?Response {
        try {
            $requisicao = Http::withOptions(['cookies' => $cookies, 'allow_redirects' => true])
                ->timeout($timeout)
                ->withHeaders(array_filter([
                    'User-Agent' => (string) config(
                        'consultas.providers.webcidadao.user_agent',
                        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                    ),
                    'Accept-Language' => 'pt-BR,pt;q=0.9',
                    'Referer' => $referer,
                ]));

            return $metodo === 'POST'
                ? $requisicao->asForm()->post($url, $corpo)
                : $requisicao->get($url);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('webcidadao falhou', [
                'url' => $url, 'metodo' => $metodo, 'erro' => $e->getMessage(),
            ]);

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
