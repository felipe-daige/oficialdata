<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Support\Documento;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * CND da SEFAZ-MT, pedida DIRETO no portal público. Servlet GeneXus atrás de um gate de captcha.
 *
 * Contrato medido em 2026-10-30: `docs/provedores/sefaz-mt/certidao-debitos.md`.
 *
 * 🔴 **O captcha de MT é de graça para nós, e é o único assim.** A entrada não devolve o formulário:
 * devolve um interstitial ("Verificação de segurança") servido pelo WAF na frente do site todo. O
 * `captcha.js` da página tenta **Cloudflare Turnstile** e cai para **reCAPTCHA v3** — os dois pagos.
 * Mas o serviço de captcha também aceita **`altcha`**, que é PROVA DE TRABALHO: a origem manda um
 * desafio assinado e quem resolve é a CPU de quem pede. Medido: `{"valid":true}` com a prova feita
 * aqui, e o formulário real liberado em seguida. Custo por ato: **R$ 0** e ~100 ms de CPU.
 *
 * ⚠️ `/auth/captcha/api/providers` responde `["cloudflare","altcha","google"]`, mas o `init()` do
 * `captcha.js` tem `["cloudflare","google"]` cravado no build. **Endpoint de capacidade não é
 * configuração** — o `altcha` só é alcançável porque falamos com o `validate` direto, sem o JS.
 *
 * 🔴 **O gate engole o body do POST.** Quando o intercept pega um POST, o WAF marca
 * `sfz_captcha_post_origin=1` e redireciona como GET — o servlet NÃO recebe o pedido, logo nada é
 * emitido. Por isso reenviar o POST depois de liberar é seguro, e é o que `consultar()` faz uma vez.
 * Reconhecer o interstitial é o que separa "não emitiu" de "emitiu e não li": a primeira coisa que
 * `desfecho()` faz é checar se a resposta é o gate.
 *
 * ⚠️ **Nenhum desfecho de emissão foi medido ainda** (nunca houve POST no formulário). Em aberto até
 * o primeiro ato: se o servlet exige o `cf-turnstile-response` (hoje **vestigial** — a página carrega
 * o `api.js` da Cloudflare mas não tem sitekey, elemento nem `render`, então o campo sai vazio
 * também num navegador) e se o POST devolve o PDF direto ou uma tela intermédia. Toda resposta que
 * não for PDF nem erro conhecido é `retry`: afirmar "nada consta" numa tela não reconhecida é o
 * falso negativo que o `certidao_tcu` cometeu em 2026-07-29.
 */
class SefazMtCndProvider implements ConsultaProvider
{
    /** Por que o gate não abriu, para o desfecho dizer a causa em vez de "não deu". */
    private ?string $motivo = null;

    /** O interstitial do WAF se anuncia pelo próprio script — e é o mesmo em GET e em POST. */
    private const GATE = '/auth\/captcha\/captcha\.js/i';

    /**
     * A página de RECUSA do F5 ASM, que não é o interstitial.
     *
     * 🔴 Medido em 30/10/2026: o endpoint do desafio tem **limite de taxa por IP**. Sondado umas
     * oito vezes em poucos minutos, passou a responder `429` e, antes disso, esta página de recusa
     * do ASM. Recuperou sozinho em ~100 s. Confundir isto com "gate não abre" manda procurar bug no
     * lugar errado — por isso o desfecho diz que foi excesso de pedidos nossos.
     */
    private const RECUSA_WAF = '/Request\s+Rejected|URL\s+was\s+rejected/i';

    public function nome(): string
    {
        return 'sefaz_mt_cnd';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $tipo = strtolower(trim((string) ($params['tipo'] ?? 'cnpj')));
        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));

        if (! in_array($tipo, ['cnpj', 'cpf'], true) || $documento === '') {
            return $this->falha('fatal', 400, 'A certidão da SEFAZ-MT precisa de CNPJ ou CPF.');
        }

        $cliente = $this->cliente(new CookieJar);

        if (($formulario = $this->abrirFormulario($cliente)) === null) {
            return $this->falha('retry', 0,
                $this->motivo ?? 'Não foi possível passar a verificação de segurança da SEFAZ-MT.');
        }

        $pedido = $this->url('pedido_url', 'https://www.sefaz.mt.gov.br/cnd/certidao/servlet/ServletRotdAberto');
        $campos = $this->camposDoPedido($tipo, $documento, $formulario);

        if (($resposta = $this->postar($cliente, $pedido, $campos)) === null) {
            return $this->falha('retry', 0, 'O portal da SEFAZ-MT não respondeu ao pedido da certidão.');
        }

        // O gate pode interceptar o POST e perder o body: nesse caso o servlet não viu o pedido.
        if (preg_match(self::GATE, $resposta->body()) === 1) {
            if (($motivo = $this->passarGate($cliente)) !== null) {
                return $this->falha('retry', $resposta->status(),
                    'A SEFAZ-MT interceptou o pedido na verificação de segurança. '.$motivo, origemRespondeu: true);
            }

            if (($resposta = $this->postar($cliente, $pedido, $campos)) === null) {
                return $this->falha('retry', 0, 'O portal da SEFAZ-MT não respondeu ao reenvio do pedido.');
            }
        }

        return $this->desfecho($resposta, $tipo, $documento);
    }

    /**
     * Abre o formulário, passando o gate quando ele aparecer. Devolve o HTML do formulário.
     *
     * O gate é por contexto (o 1º segmento do path, `cnd`), então a liberação precisa acontecer na
     * MESMA sessão de cookies em que o pedido vai sair.
     */
    private function abrirFormulario(PendingRequest $cliente): ?string
    {
        $entrada = $this->url('formulario_url',
            'https://www.sefaz.mt.gov.br/cnd/certidao/servlet/ServletRotdAberto?origem=60');

        if (($pagina = $this->obter($cliente, $entrada)) === null) {
            return null;
        }

        if (preg_match(self::GATE, $pagina) !== 1) {
            return $pagina;
        }

        if (($motivo = $this->passarGate($cliente)) !== null) {
            $this->motivo = $motivo;

            return null;
        }

        $pagina = $this->obter($cliente, $entrada);

        if ($pagina === null || preg_match(self::GATE, $pagina) === 1) {
            $this->motivo = 'A SEFAZ-MT liberou a verificação de segurança mas seguiu devolvendo a tela do captcha.';

            return null;
        }

        return $pagina;
    }

    /**
     * Resolve o desafio de prova de trabalho e troca por liberação no `validate`.
     *
     * A prova é `SHA-256(salt . n)` até casar com o `challenge`; o `signature` da origem volta
     * intacto no payload, porque é ele que prova que o desafio é mesmo dela.
     */
    private function passarGate(PendingRequest $cliente): ?string
    {
        try {
            $resposta = $cliente->get($this->url('desafio_url',
                'https://www.sefaz.mt.gov.br/auth/captcha/api/altcha/challenge'));
        } catch (\Throwable $e) {
            report($e);

            return 'O portal da SEFAZ-MT não respondeu ao desafio da verificação de segurança.';
        }

        if ($resposta->status() === 429 || preg_match(self::RECUSA_WAF, $resposta->body()) === 1) {
            return 'A SEFAZ-MT recusou o desafio da verificação de segurança por excesso de pedidos do nosso IP.';
        }

        $desafio = $this->desafio($resposta->json());

        if ($desafio === null) {
            return 'A SEFAZ-MT devolveu o desafio da verificação de segurança em formato não reconhecido.';
        }

        if (($numero = $this->provaDeTrabalho($desafio)) === null) {
            return 'A prova de trabalho da SEFAZ-MT não saiu dentro do teto de tentativas.';
        }

        $token = base64_encode((string) json_encode([
            'algorithm' => $desafio['algorithm'],
            'challenge' => $desafio['challenge'],
            'number' => $numero,
            'salt' => $desafio['salt'],
            'signature' => $desafio['signature'],
        ]));

        try {
            $liberacao = $cliente->asJson()->post(
                $this->url('validate_url', 'https://www.sefaz.mt.gov.br/auth/captcha/validate'),
                ['token' => $token, 'provider' => 'altcha', 'context' => $this->contexto()],
            );
        } catch (\Throwable $e) {
            report($e);

            return 'O portal da SEFAZ-MT não respondeu à liberação da verificação de segurança.';
        }

        // 🔴 `valid: false` com prova correta é o sintoma de a origem ter desligado o `altcha` no
        // servidor — aí MT muda de faixa de custo. É `retry`, nunca veredito.
        return $liberacao->json('valid') === true
            ? null
            : 'A SEFAZ-MT não aceitou a prova de trabalho da verificação de segurança.';
    }

    /**
     * O desafio assinado da origem. Só segue adiante se vier completo e com `SHA-256`.
     *
     * @return array{algorithm: string, challenge: string, salt: string, signature: string, maxnumber: int}|null
     */
    private function desafio(mixed $corpo): ?array
    {
        if (! is_array($corpo) || strtoupper((string) ($corpo['algorithm'] ?? '')) !== 'SHA-256') {
            return null;
        }

        foreach (['challenge', 'salt', 'signature'] as $campo) {
            if (! is_string($corpo[$campo] ?? null) || $corpo[$campo] === '') {
                return null;
            }
        }

        return [
            'algorithm' => (string) $corpo['algorithm'],
            'challenge' => (string) $corpo['challenge'],
            'salt' => (string) $corpo['salt'],
            'signature' => (string) $corpo['signature'],
            'maxnumber' => (int) ($corpo['maxnumber'] ?? 0),
        ];
    }

    /**
     * A prova de trabalho: o menor `n` cujo `SHA-256(salt . n)` bate com o desafio.
     *
     * 🔴 **O teto é NOSSO, não da origem.** O `maxnumber` vem de fora, e um valor absurdo viraria
     * um worker preso queimando CPU — o limite real é `consultas.providers.sefaz_mt.prova_maxima`.
     * Nas amostras de 30/10/2026 o desafio pediu 100.000 e a resposta saiu entre 41 e 65 mil
     * iterações, ~100 ms. Não achar dentro do teto é `retry`, nunca veredito.
     *
     * @param  array{challenge: string, salt: string, maxnumber: int}  $desafio
     */
    private function provaDeTrabalho(array $desafio): ?int
    {
        $teto = min(
            max($desafio['maxnumber'], 1),
            max((int) config('consultas.providers.sefaz_mt.prova_maxima', 200000), 1),
        );

        for ($n = 0; $n <= $teto; $n++) {
            if (hash('sha256', $desafio['salt'].$n) === $desafio['challenge']) {
                return $n;
            }
        }

        return null;
    }

    /**
     * Campos do formulário, com a GRAFIA EXATA medida em 30/10/2026.
     *
     * 🔴 **`origem` muda entre a URL e o POST**: a entrada é `?origem=60`, o formulário manda `76`.
     * Os ocultos vão como a própria página os devolveu (`origem`,
     * `indiceModlCertSelecionado`), e só caem no padrão medido se a página não os trouxer.
     *
     * `numeroDocumento` é o campo da tela (mascarado) e `numrDoctFinal` é o que o JS preenche no
     * submit, já limpo; `tipoDoctSele` é 1 para CPF e 2 para CNPJ. MT aceita **CNPJ alfanumérico**
     * (o `validaForm()` testa `/^[0-9A-Z]+$/` com 14 caracteres), e por isso o documento vai como
     * `Documento::normalizar` devolveu, sem arrancar letras.
     *
     * @return array<string, string>
     */
    private function camposDoPedido(string $tipo, string $documento, string $html): array
    {
        $ocultos = $this->camposOcultos($html);

        return [
            'origem' => $ocultos['origem'] ?? (string) config('consultas.providers.sefaz_mt.origem', '76'),
            'indiceModlCertSelecionado' => $ocultos['indiceModlCertSelecionado']
                ?? (string) config('consultas.providers.sefaz_mt.indice_modelo', '19'),
            'tipoDocumento' => $tipo === 'cpf' ? 'CPF' : 'CNPJ',
            'numeroDocumento' => $documento,
            'numrDoctFinal' => $documento,
            'tipoDoctSele' => $tipo === 'cpf' ? '1' : '2',
            'botaoSubmit' => '     OK     ',
            // Vestigial na página (sem sitekey nem render); vai vazio, como o navegador manda.
            'cf-turnstile-response' => '',
        ];
    }

    /**
     * A resposta do servlet → desfecho. Só o que foi medido decide; o resto é `retry`.
     *
     * 🔴 O restritivo (a origem responde sobre o alvo e se recusa a entregar o documento a terceiro)
     * é o terceiro desfecho obrigatório, e **nunca** vira débito nem veredito negativo. O padrão que
     * o reconhece em MT é HIPÓTESE até o primeiro ato e vive em
     * `consultas.providers.sefaz_mt.restrita_regex`, para mudar sem deploy.
     */
    private function desfecho(Response $resposta, string $tipo, string $documento): RespostaProvider
    {
        $corpo = $resposta->body();

        if (str_starts_with($corpo, '%PDF') || str_contains((string) $resposta->header('Content-Type'), 'application/pdf')) {
            return new RespostaProvider('sucesso', $resposta->status(),
                $this->rawPdf($corpo, $tipo, $documento),
                billable: false, price: 0.0, origemRespondeu: true);
        }

        $texto = $this->limpar($this->utf8($corpo));
        $restrita = (string) config('consultas.providers.sefaz_mt.restrita_regex', '');

        if ($restrita !== '' && $texto !== '' && preg_match($restrita, $texto) === 1) {
            return new RespostaProvider('sucesso', $resposta->status(), [
                'tipo_consulta' => $tipo,
                'documento' => $documento,
                'restrita_contribuinte' => true,
                'mensagem_origem' => $this->mensagem($texto),
            ], billable: false, price: 0.0, origemRespondeu: true);
        }

        return $this->falha('retry', $resposta->status(),
            $this->mensagem($texto) ?: 'O portal da SEFAZ-MT respondeu num formato não reconhecido.',
            origemRespondeu: true);
    }

    /**
     * O PDF É a certidão.
     *
     * ⚠️ **Estas expressões são HIPÓTESE**: nenhuma certidão de MT foi lida ainda. Em GO, BA e MS as
     * três primeiras tentativas de ler o documento "de cabeça" estavam erradas, e em MS o ato voltou
     * com a situação e nada mais. Conferir contra o documento real no primeiro ato e corrigir aqui.
     * Campo que não casar fica vazio: a fonte trata situação ilegível como INDETERMINADO, com o
     * documento anexado, em vez de chutar veredito.
     */
    private function rawPdf(string $pdf, string $tipo, string $documento): array
    {
        return array_filter([
            'tipo_consulta' => $tipo,
            'documento' => $documento,
            ...$this->camposDoTexto(TextoPdf::melhorEsforco($pdf, true)),
            'certidao_pdf_base64' => base64_encode($pdf),
            'certidao_pdf_sha256' => hash('sha256', $pdf),
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** Separado do PDF para ser testável no `app-test`, que não tem poppler. */
    private function camposDoTexto(string $bruto): array
    {
        $texto = preg_replace('/\s+/u', ' ', $bruto) ?? '';
        $emissao = $this->casar('/Emitida?\s+em:?\s*(\d{2}\/\d{2}\/\d{4})/iu', $texto)
            ?: $this->casar('/Data\s+(?:da\s+)?emiss.o:?\s*(\d{2}\/\d{2}\/\d{4})/iu', $texto);

        return [
            'situacao' => $this->casar('/CERTID.O\s+(NEGATIVA|POSITIVA(?:\s+COM\s+EFEITO\s+DE\s+NEGATIVA)?)/iu', $texto),
            'certidao_codigo' => $this->numeroDaCertidao($texto),
            'data_emissao' => $emissao,
            'data_validade' => $this->casar('/v.lida\s+at.\s*:?\s*(\d{2}\/\d{2}\/\d{4})/iu', $texto)
                ?: $this->validade($emissao, (int) $this->casar('/v.lida\s+por\s+(\d{1,3})\s+dias/iu', $texto)),
        ];
    }

    /**
     * O número da certidão, só com rótulo EXPLÍCITO e separador.
     *
     * 🔴 Em MS uma versão frouxa leu `EGATIVA` do título "CERTIDÃO NEGATIVA" e serviu isso como
     * número do documento. Em campo não medido, não achar é melhor que achar errado.
     */
    private function numeroDaCertidao(string $texto): string
    {
        foreach ([
            '/N[úu]mero\s+(?:da\s+certid[ãa]o|de\s+controle)\s*[:\-]\s*([\w.\/-]{6,})/iu',
            '/Certid[ãa]o\s+n[º°o]\.?\s*[:\-]?\s*(\d[\w.\/-]{5,})/iu',
            '/N[ÚU]M\.?\s*[:\-]\s*(\d+\/?\d*)/iu',
        ] as $regex) {
            if (($achado = $this->casar($regex, $texto)) !== '') {
                return $achado;
            }
        }

        return '';
    }

    /** A primeira frase útil da página, para a mensagem do desfecho — nunca a página inteira. */
    private function mensagem(string $texto): string
    {
        return mb_substr($texto, 0, 300);
    }

    /** Emissão + os dias declarados no documento. Sem um dos dois, vazio — não se inventa prazo. */
    private function validade(string $emissao, int $dias): string
    {
        if ($emissao === '' || $dias <= 0) {
            return '';
        }

        try {
            return Carbon::createFromFormat('d/m/Y', $emissao)->addDays($dias)->format('d/m/Y');
        } catch (\Throwable) {
            return '';
        }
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

            $valor = preg_match('/value="([^"]*)"/i', $tag, $achado) === 1
                ? html_entity_decode($achado[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')
                : '';

            // Oculto vazio na página não substitui o padrão medido do contrato.
            if ($valor !== '') {
                $campos[html_entity_decode($nome[1])] = $valor;
            }
        }

        return $campos;
    }

    private function obter(PendingRequest $cliente, string $url): ?string
    {
        try {
            return $this->utf8($cliente->get($url)->body());
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    private function postar(PendingRequest $cliente, string $url, array $campos): ?Response
    {
        try {
            return $cliente->asForm()->post($url, $campos);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** O contexto do gate é o 1º segmento do path do serviço (`cnd`), e é por ele que ele libera. */
    private function contexto(): string
    {
        $caminho = trim((string) parse_url($this->url('formulario_url', ''), PHP_URL_PATH), '/');

        return explode('/', $caminho)[0] ?: 'cnd';
    }

    private function utf8(string $corpo): string
    {
        if (str_starts_with($corpo, '%PDF')) {
            return $corpo;
        }

        return mb_check_encoding($corpo, 'UTF-8') ? $corpo : mb_convert_encoding($corpo, 'UTF-8', 'ISO-8859-1');
    }

    private function limpar(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ',
            html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private function casar(string $regex, string $texto): string
    {
        return preg_match($regex, $texto, $m) ? trim($m[1]) : '';
    }

    private function cliente(CookieJar $jar): PendingRequest
    {
        return Http::timeout((int) config('consultas.providers.sefaz_mt.timeout', 60))
            ->withHeaders([
                'User-Agent' => (string) config('consultas.providers.sefaz_mt.user_agent',
                    'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'),
                'Accept' => 'text/html,application/xhtml+xml,application/pdf',
                'Referer' => $this->url('formulario_url',
                    'https://www.sefaz.mt.gov.br/cnd/certidao/servlet/ServletRotdAberto?origem=60'),
            ])
            ->withOptions(['cookies' => $jar]);
    }

    private function url(string $chave, string $padrao): string
    {
        return (string) config("consultas.providers.sefaz_mt.{$chave}", $padrao);
    }

    private function falha(string $status, int $http, string $mensagem, ?bool $origemRespondeu = null): RespostaProvider
    {
        return new RespostaProvider($status, $http, [], $mensagem, billable: false, price: 0.0, origemRespondeu: $origemRespondeu);
    }
}
