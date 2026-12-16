<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\DocumentoEstadualApi;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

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
 * Negativa original medida em31/10 e pelaAPI em02/11/2026. O campo `cf-turnstile-response`
 * veio vazio nas amostras e a resposta passou por requerimento/espera, descritos abaixo.
 * Positiva/restrição próprias continuam pendentes. Toda resposta que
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
    private const RECUSA_WAF = '/Request\s+Rejected|URL\s+was\s+rejected|Requisi[çc][ãa]o\s+Bloqueada|acesso foi temporariamente bloqueado/iu';

    /**
     * A tela de espera do requerimento: `<meta refresh>` com os segundos e, QUANDO HOUVER, a URL.
     *
     * 🔴 **MT é ASSÍNCRONO, e isso só apareceu no primeiro ato (31/10/2026).** O POST não devolve
     * a certidão: devolve "REQUERIMENTO", uma tela sem corpo que manda voltar em 15 s. Tratar essa
     * tela como desfecho desconhecido é o erro caro aqui — a certidão ESTÁ sendo emitida, e
     * desistir dela deixa o ato pago na origem sem documento na nossa mão.
     *
     * 🔴 **A `url=` é OPCIONAL, e exigi-la quebrou o MT inteiro (medido em 10/11/2026).** No ato de
     * 31/10 a tela trazia `content="15;url=...ServletRotdAberto?numeroSolicitacaoCnd=N"`. Hoje ela
     * traz apenas `content="15"` — refresh sem destino, que em HTML significa *recarregue ESTA
     * mesma URL*. Com o `;\s*url=` obrigatório o `preg_match` falhava, `aguardarRequerimento()`
     * devolvia a própria tela de espera e ela caía no desfecho desconhecido: `retry` em 0,47 s,
     * **com o requerimento já aberto na origem**. Era o pior desfecho possível — ato feito,
     * documento abandonado — e fazia a UF parecer não homologada quando o que mudou foi o `content`.
     */
    private const ESPERA = '/<meta[^>]*http-equiv=["\']?refresh["\']?[^>]*content=["\']?\s*(\d+)\s*(?:;\s*url=([^"\'>]+))?/i';

    /**
     * A tela de espera SEM `url=`, reconhecida pelo que ela tem de próprio.
     *
     * Exigida só no caso sem destino: com a `url=` opcional, o padrão de `ESPERA` passa a casar
     * qualquer `meta refresh` da origem, e seguir às cegas um refresh de página de erro gastaria as
     * quatro voltas antes de desistir. Os dois marcadores são do REQUERIMENTO e foram medidos na
     * tela de 10/11/2026: o título do bloco e o GIF de "aguarde".
     */
    private const ESPERA_SEM_URL = '/REQUERIMENTO|aguarde\.gif/i';

    /** O número de solicitação que a origem cria para o ato — protocolo dela, vai no raw. */
    private ?string $solicitacao = null;

    public function nome(): string
    {
        return 'sefaz_mt_cnd';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->motivo = null;
        $this->solicitacao = null;
        $api = ($params['somente_um_ato'] ?? false) === true;
        $tipo = strtolower(trim((string) ($params['tipo'] ?? 'cnpj')));
        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));

        if (! in_array($tipo, ['cnpj', 'cpf'], true) || $documento === '') {
            return $this->falha('fatal', 400, 'A certidão da SEFAZ-MT precisa de CNPJ ou CPF.');
        }

        if (trim((string) config('rpa.sefaz_mt.base_url', '')) !== '') {
            return $this->consultarRpa($tipo, $documento, $params);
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
            if ($api) {
                return $this->falha('retry', $resposta->status(),
                    'A verificação da SEFAZ-MT interceptou o pedido; não reenviamos o ato pela API.', origemRespondeu: true);
            }
            if (($motivo = $this->passarGate($cliente)) !== null) {
                return $this->falha('retry', $resposta->status(),
                    'A SEFAZ-MT interceptou o pedido na verificação de segurança. '.$motivo, origemRespondeu: true);
            }

            if (($resposta = $this->postar($cliente, $pedido, $campos)) === null) {
                return $this->falha('retry', 0, 'O portal da SEFAZ-MT não respondeu ao reenvio do pedido.');
            }
        }

        // 🔴 Dedup DA ORIGEM: quando já existe certidão no prazo, o servlet não entrega o PDF —
        // devolve a tela "Caro Contribuinte" com duas opções. Medido em 31/10/2026.
        $vigente = false;

        if ($this->ehTelaDedup($resposta->body())) {
            $vigente = $this->reemitirVigente();

            if (($resposta = $this->resolverDedup($cliente, $resposta->body(), $vigente)) === null) {
                return $this->falha('retry', 0,
                    'A SEFAZ-MT não respondeu à escolha entre reimprimir a certidão vigente e emitir uma nova.');
            }
        }

        if (($resposta = $this->aguardarRequerimento($cliente, $resposta)) === null) {
            return $this->falha('retry', 0,
                'A SEFAZ-MT abriu o requerimento da certidão mas não entregou o resultado'
                .($this->solicitacao !== null ? " (solicitação {$this->solicitacao})" : '').'.',
                origemRespondeu: true);
        }

        return $this->desfecho($resposta, $tipo, $documento, $vigente, $api);
    }

    private function consultarRpa(string $tipo, string $documento, array $params): RespostaProvider
    {
        $pedido = $params['pedido_id'] ?? null;
        $responsavel = (string) ($params['responsavel_api_id'] ?? '');
        $formato = $tipo === 'cpf' ? '/^\\d{11}$/D' : '/^[A-Z0-9]{12}\\d{2}$/D';
        if (! is_string($pedido) || ! \Illuminate\Support\Str::isUuid($pedido)
            || ! preg_match('/^[1-9]\\d{0,15}$/D', $responsavel) || ! preg_match($formato, $documento)) {
            return $this->falha('fatal', 400, 'A emissão pelo robô da SEFAZ-MT exige documento e pedido vinculados ao responsável.');
        }

        $r = app(RpaClient::class)->sefazMtCertidao($documento, $pedido, $responsavel);
        $http = (int) ($r['http'] ?? 0);

        if (($r['estado'] ?? '') !== 'SUCESSO') {
            $mensagem = match ($r['codigo'] ?? null) {
                'MT_SEFAZ_SEGURA' => 'O Sefaz Segura bloqueou a operação.',
                'MT_CAPTCHA_PRESENTE' => 'A SEFAZ-MT apresentou um CAPTCHA e a operação foi interrompida.',
                default => 'O robô da SEFAZ-MT não entregou uma certidão conferível.',
            };

            return $this->falhaRpa($http, $mensagem);
        }

        $base64 = $r['pdf_base64'] ?? null;
        $pdf = is_string($base64) && strlen($base64) <= 7_000_000 ? base64_decode($base64, true) : false;
        if (! in_array($r['posts'] ?? null, [1, 2], true) || ($r['formato_original'] ?? '') !== 'PDF' || ($r['pdf_tipo'] ?? '') !== 'ORIGINAL'
            || ($r['documento_origem'] ?? '') !== $documento || ! is_string($r['sha256'] ?? null)
            || ! is_string($pdf) || ! str_starts_with($pdf, '%PDF-') || strlen($pdf) > 5 * 1024 * 1024
            || ! hash_equals($r['sha256'], hash('sha256', $pdf))) {
            return $this->falhaRpa($http, 'A SEFAZ-MT não entregou um PDF original conferível.');
        }

        $raw = $this->rawPdf($pdf, $tipo, $documento);
        if (empty($raw['certidao_codigo']) || ($r['certidao_numero'] ?? null) !== $raw['certidao_codigo']) {
            return $this->falhaRpa($http, 'O número lido no PDF da SEFAZ-MT diverge do resultado do robô.');
        }

        $validado = DocumentoEstadualApi::conferir('MT', $pdf, $documento, $raw, $http);

        return $validado->status === 'sucesso' ? $validado : $this->falhaRpa($http, (string) $validado->mensagem);
    }

    private function falhaRpa(int $http, string $mensagem): RespostaProvider
    {
        return new RespostaProvider('retry', $http, [], $mensagem.' Confira o pedido anterior.',
            billable: false, price: 0.0, semRetentativa: true);
    }

    /**
     * Segue a tela de espera até a origem entregar o resultado.
     *
     * A espera é a que a PRÓPRIA página pede, limitada por um teto NOSSO: o `content` vem de fora,
     * e um valor absurdo prenderia um worker. Cada volta é um GET, não um ato novo — o requerimento
     * já foi aberto, e repetir o POST é que emitiria certidão duplicada.
     */
    private function aguardarRequerimento(PendingRequest $cliente, Response $resposta): ?Response
    {
        $tentativas = max((int) config('consultas.providers.sefaz_mt.espera_tentativas', 4), 1);
        $teto = max((int) config('consultas.providers.sefaz_mt.espera_maxima_s', 20), 1);

        for ($volta = 0; $volta < $tentativas; $volta++) {
            if (preg_match(self::ESPERA, $resposta->body(), $achado) !== 1) {
                return $resposta;
            }

            $destino = $this->destinoDaEspera($resposta, $achado);

            if ($destino === null) {
                return $resposta;
            }

            $this->solicitacao = $this->casar('/numeroSolicitacaoCnd=(\d+)/i', $destino) ?: $this->solicitacao;

            sleep(min(max((int) $achado[1], 1), $teto));

            if (($seguinte = $this->obterResposta($cliente, $destino)) === null) {
                return null;
            }

            $resposta = $seguinte;
        }

        // Estourou o teto de voltas: a certidão pode estar pronta mais tarde, então é `retry`.
        return preg_match(self::ESPERA, $resposta->body()) === 1 ? null : $resposta;
    }

    /**
     * Para onde voltar depois da espera — a `url=` do refresh ou, sem ela, a MESMA URL.
     *
     * `null` quando não há destino confiável: refresh sem `url=` numa tela que não é o REQUERIMENTO,
     * ou tela de espera legítima cuja URL efetiva o cliente não soube dizer. Devolver `null` faz o
     * laço entregar a resposta como está, e ela segue para a classificação — que chama `retry`, e
     * nunca veredito, o que é o desfecho honesto para uma tela não reconhecida.
     *
     * @param  array<int, string>  $achado  o casamento de `ESPERA`: [0] tudo, [1] segundos, [2] url
     */
    private function destinoDaEspera(Response $resposta, array $achado): ?string
    {
        $url = trim((string) ($achado[2] ?? ''));

        if ($url !== '') {
            return $this->absoluta(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        if (preg_match(self::ESPERA_SEM_URL, $resposta->body()) !== 1) {
            return null;
        }

        // Refresh sem destino recarrega a própria URL, e a sessão de cookies é que carrega o
        // requerimento — por isso basta repetir o GET. Nunca o POST: repeti-lo emitiria uma
        // segunda certidão, que é ato pago novo na origem.
        $efetiva = trim((string) $resposta->effectiveUri());

        return $efetiva !== '' ? $efetiva : null;
    }

    /** URL do `meta refresh` é relativa à raiz; o host vem da URL do pedido. */
    private function absoluta(string $url): string
    {
        if (str_starts_with($url, 'http')) {
            return $url;
        }

        $base = $this->url('pedido_url', 'https://www.sefaz.mt.gov.br/cnd/certidao/servlet/ServletRotdAberto');
        $partes = parse_url($base);

        return ($partes['scheme'] ?? 'https').'://'.($partes['host'] ?? 'www.sefaz.mt.gov.br')
            .'/'.ltrim($url, '/');
    }

    /**
     * A tela de dedup da origem: já existe CND/CPEND no prazo de validade.
     *
     * Reconhecida pelas DUAS funções que só ela tem (`clickReimprimir`/`clickEmitirNova`), não pelo
     * texto — texto de portal muda de redação sem avisar, e errar aqui devolveria `retry` num ato
     * que a origem já atendeu.
     */
    private function ehTelaDedup(string $corpo): bool
    {
        return preg_match('/clickReimprimir\s*\(|clickEmitirNova\s*\(/i', $corpo) === 1;
    }

    /**
     * Escolhe entre reimprimir a vigente e emitir uma nova, do jeito que a própria tela manda.
     *
     * 🔴 `origem` é o DESPACHANTE DE ETAPA do servlet, e os quatro valores foram medidos:
     * `60` entrada · `76` enviar documento · **`57` reimprimir vigente** (GET, pela sessão) ·
     * **`62` emitir nova** (re-POST do mesmo form com `origem` trocado).
     *
     * 🔴 Aqui o padrão é EMITIR NOVA, ao contrário do MS, e por medição: o `origem=57` NÃO
     * devolve o PDF — abre um segundo formulário ("Reimpressão de CND e CPEND · Selecione o tipo
     * de documento") que recomeça o fluxo, enquanto `62` é um re-POST só. Reimprimir também traz a
     * data de expedição ORIGINAL (o MS voltou documento de 23 dias antes, em 30/10/2026), e o ato
     * em MT custa R$ 0. Ligar `reemitir_vigente` exige implementar esse segundo formulário.
     */
    private function resolverDedup(PendingRequest $cliente, string $corpo, bool $vigente): ?Response
    {
        $pedido = $this->url('pedido_url', 'https://www.sefaz.mt.gov.br/cnd/certidao/servlet/ServletRotdAberto');

        if ($vigente) {
            $reimpressao = (string) config('consultas.providers.sefaz_mt.origem_reimpressao', '57');

            // GET cru: a resposta é PDF, e `obter()` converteria o binário para UTF-8.
            return $this->obterResposta($cliente, $pedido.'?origem='.$reimpressao);
        }

        // Emitir nova: a tela reenvia o PRÓPRIO form dela, só trocando `origem` para 62.
        $campos = array_merge(
            array_fill_keys($this->nomesOcultos($corpo), ''),
            $this->camposOcultos($corpo),
            ['origem' => (string) config('consultas.providers.sefaz_mt.origem_nova', '62')],
        );

        return $this->postar($cliente, $pedido, $campos);
    }

    private function reemitirVigente(): bool
    {
        return (bool) config('consultas.providers.sefaz_mt.reemitir_vigente', false);
    }

    private function obterResposta(PendingRequest $cliente, string $url): ?Response
    {
        try {
            return $cliente->get($url);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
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

        if (preg_match(self::RECUSA_WAF, $this->limpar($pagina)) === 1) {
            $this->motivo = 'O Sefaz Segura bloqueou a entrada. Nenhum pedido foi enviado.';

            return null;
        }

        if (preg_match(self::GATE, $pagina) === 1) {
            if (($motivo = $this->passarGate($cliente)) !== null) {
                $this->motivo = $motivo;

                return null;
            }

            $pagina = $this->obter($cliente, $entrada);
            if ($pagina === null || preg_match(self::GATE, $pagina) === 1) {
                $this->motivo = 'A SEFAZ-MT liberou a verificação de segurança mas seguiu devolvendo a tela do captcha.';

                return null;
            }
        }

        if (preg_match(self::RECUSA_WAF, $this->limpar($pagina)) === 1) {
            $this->motivo = 'O Sefaz Segura bloqueou a entrada. Nenhum pedido foi enviado.';

            return null;
        }

        if (! $this->conferirFormulario($pagina, $entrada)) {
            $this->motivo = 'O formulário de emissão da SEFAZ-MT está ausente ou divergente. Nenhum pedido foi enviado.';

            return null;
        }

        return $pagina;
    }

    private function conferirFormulario(string $pagina, string $entrada): bool
    {
        if (trim($pagina) === '') {
            return false;
        }

        $dom = new \DOMDocument;
        if (! $dom->loadHTML($pagina, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return false;
        }

        $xpath = new \DOMXPath($dom);
        $form = $xpath->query('//form[@id="form" and @action and translate(@method, "POST", "post")="post"]'
            .'[.//input[@name="origem" and @value="76"] and .//input[@name="numrDoctFinal"]'
            .' and .//input[@name="tipoDocumento"] and .//input[@name="numeroDocumento"]'
            .' and .//input[@name="botaoSubmit" and @type="submit"]]')->item(0);
        if (! $form instanceof \DOMElement || $form->getAttribute('action') === '') {
            return false;
        }

        $pedido = $this->url('pedido_url', 'https://www.sefaz.mt.gov.br/cnd/certidao/servlet/ServletRotdAberto');

        try {
            return (string) UriResolver::resolve(new Uri($entrada), new Uri($form->getAttribute('action'))) === $pedido;
        } catch (\InvalidArgumentException) {
            return false;
        }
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
            $resposta = $cliente->acceptJson()->get($this->url('desafio_url',
                'https://www.sefaz.mt.gov.br/auth/captcha/api/altcha/challenge'));
        } catch (\Throwable $e) {
            report($e);

            return 'O portal da SEFAZ-MT não respondeu ao desafio da verificação de segurança.';
        }

        if ($resposta->status() === 429) {
            return 'A SEFAZ-MT recusou o desafio da verificação de segurança por excesso de pedidos do nosso IP.';
        }

        // Recusa do F5 sem 429: a origem barrou o pedido, e o motivo não é cadência. Não chutar
        // "limite de taxa" aqui — em 30/10 esse chute custou meio dia de investigação errada.
        if (preg_match(self::RECUSA_WAF, $resposta->body()) === 1) {
            return 'A SEFAZ-MT barrou o pedido do desafio da verificação de segurança no firewall.';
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

        // 🔴 O envio é FIEL ao que o navegador manda, e as duas metades disso foram medidas em
        // 31/10/2026 lendo o `validaForm()` da página:
        //
        // 1. os ocultos VAZIOS vão junto (`codgMenu`, `nomeMenu`, `barraMenu`, `codgTemporario`).
        //    Omiti-los é o que um cliente HTTP faz por descuido, e nenhum navegador faz;
        // 2. o `botaoSubmit` NÃO vai. O `onSubmit` chama `desabilitarBotoes()` antes do
        //    `form.submit()`, e controle desabilitado não é enviado — o servlet nunca vê o botão.
        //
        // Mandar o botão e engolir os vazios foi o que devolveu a tela "REQUERIMENTO" no ato das
        // 00:08 de 31/10, em vez da certidão.
        $campos = array_fill_keys($this->nomesOcultos($html), '');

        return array_merge($campos, [
            'origem' => $ocultos['origem'] ?? (string) config('consultas.providers.sefaz_mt.origem', '76'),
            'indiceModlCertSelecionado' => $ocultos['indiceModlCertSelecionado']
                ?? (string) config('consultas.providers.sefaz_mt.indice_modelo', '19'),
            'tipoDocumento' => $tipo === 'cpf' ? 'CPF' : 'CNPJ',
            'numeroDocumento' => $documento,
            'numrDoctFinal' => $documento,
            'tipoDoctSele' => $tipo === 'cpf' ? '1' : '2',
        ]);
    }

    /**
     * A resposta do servlet → desfecho. Só o que foi medido decide; o resto é `retry`.
     *
     * 🔴 O restritivo (a origem responde sobre o alvo e se recusa a entregar o documento a terceiro)
     * é o terceiro desfecho obrigatório, e **nunca** vira débito nem veredito negativo. O padrão que
     * o reconhece em MT é HIPÓTESE até o primeiro ato e vive em
     * `consultas.providers.sefaz_mt.restrita_regex`, para mudar sem deploy.
     */
    private function desfecho(Response $resposta, string $tipo, string $documento, bool $vigente = false, bool $api = false): RespostaProvider
    {
        $corpo = $resposta->body();

        if (str_starts_with($corpo, '%PDF') || str_contains((string) $resposta->header('Content-Type'), 'application/pdf')) {
            if ($api) {
                return \App\Services\Consultas\Pdf\DocumentoEstadualApi::conferir('MT', $corpo, $documento,
                    $this->rawPdf($corpo, $tipo, $documento, $vigente), $resposta->status());
            }

            return new RespostaProvider('sucesso', $resposta->status(),
                $this->rawPdf($corpo, $tipo, $documento, $vigente),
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

        // 🔴 Tela não reconhecida é o desfecho cego: sem o corpo em mão, mapear a origem vira
        // adivinhação paga em atos. Guardar o HTML é o que separa "não sei" de "não sei AINDA".
        $guardado = $this->guardarTelaDesconhecida($corpo);

        return $this->falha('retry', $resposta->status(),
            ($this->mensagem($texto) ?: 'O portal da SEFAZ-MT respondeu num formato não reconhecido.')
                .($guardado !== null ? " [tela guardada em {$guardado}]" : ''),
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
    private function rawPdf(string $pdf, string $tipo, string $documento, bool $vigente = false): array
    {
        return array_filter([
            'tipo_consulta' => $tipo,
            'documento' => $documento,
            // Reimpressão traz a data de expedição ORIGINAL, não a de hoje.
            'reemissao_vigente' => $vigente ?: null,
            'numero_solicitacao' => $this->solicitacao,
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
            // Conferido no documento real de 31/10/2026: o código que a origem usa para verificar
            // autenticidade é SEPARADO do número da CND, e é ele que o site pede na conferência.
            'codigo_autenticacao' => $this->casar('/N.mero\s+de\s+Autentica..o:?\s*([A-Z0-9]{8,})/iu', $texto),
            'hora_emissao' => $this->casar('/Hora\s+da\s+emiss.o:?\s*(\d{2}:\d{2}(?::\d{2})?)/iu', $texto),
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
            // 🔴 MEDIDO no documento real de 31/10/2026: MT escreve `CND Nº 0065617687` no
            // cabeçalho, sem a palavra "certidão" perto. Nenhum dos padrões genéricos pegava, e o
            // ato voltou sem número — a quarta UF seguida em que ler "de cabeça" errou.
            '/CND\s*N[ºO°o]\.?\s*[:\-]?\s*([\w.\/-]{6,})/iu',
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
    /**
     * Os nomes de TODO campo oculto da página, inclusive os que vêm vazios — o navegador os
     * envia assim mesmo, e o servlet GeneXus conta com a presença deles.
     */
    private function nomesOcultos(string $html): array
    {
        preg_match_all('/<input[^>]*>/i', $html, $tags);
        $nomes = [];

        foreach ($tags[0] as $tag) {
            if (preg_match('/type=["\']?hidden/i', $tag) === 1
                && preg_match('/name=["\']?([^"\'\s>]+)/i', $tag, $nome) === 1) {
                $nomes[] = html_entity_decode($nome[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        return $nomes;
    }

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

    /**
     * Guarda a página que não soubemos classificar, para o próximo mapeamento não custar um ato.
     *
     * Não é segredo nem dado de terceiro: é tela pública da origem, no máximo com o NOSSO alvo.
     */
    private function guardarTelaDesconhecida(string $corpo): ?string
    {
        if (! (bool) config('consultas.providers.sefaz_mt.guardar_tela_desconhecida', true)) {
            return null;
        }

        try {
            $caminho = 'cnd-estadual-desconhecida/mt-'.now()->format('Ymd-His').'-'
                .substr(hash('sha256', $corpo), 0, 8).'.html';
            Storage::disk('local')->put($caminho, $corpo);

            return $caminho;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Texto visível da página.
     *
     * 🔴 `script` e `style` saem ANTES do `strip_tags`, que remove a tag e preserva o conteúdo.
     * Sem isto o código JS da página entra no texto: suja a mensagem ao operador e, pior, pode
     * casar com a regex do desfecho restritivo e virar veredito tirado de um comentário de código.
     */
    private function limpar(string $html): string
    {
        $visivel = (string) preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html);

        return trim((string) preg_replace('/\s+/u', ' ',
            html_entity_decode(strip_tags($visivel), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private function casar(string $regex, string $texto): string
    {
        return preg_match($regex, $texto, $m) ? trim($m[1]) : '';
    }

    private function cliente(CookieJar $jar): PendingRequest
    {
        // 🔴 O User-Agent diz QUEM SOMOS, e isso é de propósito. Até 31/10/2026 ele se dizia
        // "Chrome 131" e o F5 da SEFAZ-MT recusava todo pedido nosso, enquanto o `curl` do MESMO
        // contêiner — que se identifica como `curl/8` — era atendido no mesmo minuto. Um ASM
        // pontua justamente a incoerência: alega ser Chrome e não traz nada de Chrome. Vale aqui a
        // lição que a CND Federal já cobrou caro: o que passa é o cliente HONESTO, sem disfarce.
        // Se a origem recusar quem se identifica, ela está nos dizendo não, e a resposta é parar.
        return Http::timeout((int) config('consultas.providers.sefaz_mt.timeout', 60))
            ->withHeaders([
                'User-Agent' => (string) config('consultas.providers.sefaz_mt.user_agent',
                    'OficialData/1.0 (+https://oficialdata.com.br)'),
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
