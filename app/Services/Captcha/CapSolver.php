<?php

namespace App\Services\Captcha;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Resolve o reCAPTCHA (v2 e v3) de um portal público, pelo CapSolver.
 *
 * Existe porque algumas prefeituras publicam a certidão de graça e protegem o formulário com
 * captcha — o gate não é comercial nem de credencial, é anti-robô. Sem isto a origem fica fora do
 * catálogo mesmo respondendo a HTTP direto, como aconteceu com Piumhi/MG por meses.
 *
 * 🔴 **Só para origem PÚBLICA, gratuita e sem login.** Não é chave-mestra: portal com credencial,
 * emolumento ou termo de uso que proíba automação continua fora — ali o captcha é a menor das
 * barreiras. A regra prática é a da camada de RPA: se a origem cobra ou identifica quem pede, o
 * caminho é convênio, não contorno.
 *
 * ⚠️ **Custa dinheiro NOSSO, por tentativa** (~US$ 0,0008 no v2, ~US$ 0,0012 no v3), e não entra no ledger do cliente:
 * o saldo debitado dele é o preço da fonte, que já embute isto. Falha de resolução NUNCA pode virar
 * cobrança — quem chama devolve `retry`, e o `RegistroCustoProvedor` fica com o registro do gasto.
 */
class CapSolver
{
    /** Erro que o chamador traduz em `retry` — captcha não resolvido é falha NOSSA, não do alvo. */
    public const ERRO = 'CAPTCHA_NAO_RESOLVIDO';

    public function __construct(private ?string $chave = null) {}

    public function configurado(): bool
    {
        return trim((string) ($this->chave ?? config('services.capsolver.key', ''))) !== '';
    }

    /**
     * Devolve o `g-recaptcha-response` para (siteKey, página), ou `null` se não resolveu.
     *
     * O token é de USO ÚNICO e vive ~120 s na origem: resolver antes da hora e guardar não
     * economiza nada — expira antes do próximo alvo.
     */
    public function resolverRecaptchaV2(string $siteKey, string $pageUrl, ?int $tetoSegundos = null): ?string
    {
        return $this->resolver([
            'type' => 'ReCaptchaV2TaskProxyLess',
            'websiteURL' => $pageUrl,
            'websiteKey' => $siteKey,
        ], $pageUrl, tetoSegundos: $tetoSegundos);
    }

    /**
     * Cria a tarefa de reCAPTCHA v2 e devolve o `taskId`, sem esperar pela solução.
     *
     * Par do {@see TwoCaptcha::criarTarefaRecaptchaV2()}, para a CORRIDA da
     * {@see RecaptchaV2Cascata}: disparar os dois de uma vez faz a latência ser a do mais rápido.
     */
    public function criarTarefaRecaptchaV2(string $siteKey, string $pageUrl): ?string
    {
        $chave = trim((string) ($this->chave ?? config('services.capsolver.key', '')));

        if ($chave === '') {
            return null;
        }

        $base = rtrim((string) config('services.capsolver.base_url', 'https://api.capsolver.com'), '/');

        try {
            $r = Http::timeout((int) config('services.capsolver.timeout', 30))
                ->asJson()
                ->post($base.'/createTask', ['clientKey' => $chave, 'task' => [
                    'type' => 'ReCaptchaV2TaskProxyLess',
                    'websiteURL' => $pageUrl,
                    'websiteKey' => $siteKey,
                ]]);

            $taskId = (string) ($r->json('taskId') ?? '');

            if ($taskId === '') {
                Log::warning('capsolver recusou a tarefa', [
                    'erro' => $r->json('errorDescription') ?? $r->json('errorCode'),
                ]);

                return null;
            }

            return $taskId;
        } catch (\Throwable $e) {
            Log::warning('capsolver falhou', ['erro' => $e->getMessage(), 'pagina' => $pageUrl]);

            return null;
        }
    }

    /**
     * Uma leitura do resultado, SEM dormir.
     *
     * @return array{pronto: bool, token: ?string, erro: ?string}
     */
    public function resultadoRecaptchaV2(string $taskId): array
    {
        $chave = trim((string) ($this->chave ?? config('services.capsolver.key', '')));
        $base = rtrim((string) config('services.capsolver.base_url', 'https://api.capsolver.com'), '/');

        try {
            $r = Http::timeout((int) config('services.capsolver.timeout', 30))
                ->asJson()
                ->post($base.'/getTaskResult', ['clientKey' => $chave, 'taskId' => $taskId]);

            if ((string) ($r->json('status') ?? '') === 'ready') {
                $token = (string) ($r->json('solution.gRecaptchaResponse') ?? '');

                return ['pronto' => true, 'token' => $token !== '' ? $token : null, 'erro' => null];
            }

            // `errorId: 1` é veredito, não espera.
            if ((int) ($r->json('errorId') ?? 0) === 1) {
                return ['pronto' => true, 'token' => null, 'erro' => (string) ($r->json('errorDescription') ?? $r->json('errorCode') ?? 'erro')];
            }

            return ['pronto' => false, 'token' => null, 'erro' => null];
        } catch (\Throwable $e) {
            return ['pronto' => false, 'token' => null, 'erro' => null];
        }
    }

    /**
     * Mesma ideia do v2, mas o v3 é INVISÍVEL e devolve um SCORE em vez de um veredito.
     *
     * Duas diferenças que mudam o código de quem chama:
     *
     * 1. **`$pageAction` faz parte da assinatura do token.** É a string que o site declara no
     *    `grecaptcha.execute(key, {action: '…'})`; token gerado com ação diferente da que o
     *    backend espera é recusado com o token "válido". Não inventar: ler do JS da origem.
     *    No RUPE/TJMG a ação medida é `submit` (mesma nas 4 telas).
     * 2. 🔴 **Token válido ≠ aprovado.** O Google devolve score 0..1 e é o SITE que decide o corte;
     *    um IP de datacenter tira score baixo e a origem pode recusar mesmo com token bem formado.
     *    Falha assim é NOSSA — devolve `retry`, nunca cobra e nunca vira veredito do alvo.
     *
     * `$scoreMinimo` só é enviado quando informado: é opcional no CapSolver e mandar um piso alto
     * encarece (ele repete até bater) sem garantir que a origem aceite.
     */
    public function resolverRecaptchaV3(
        string $siteKey,
        string $pageUrl,
        string $pageAction = 'submit',
        ?float $scoreMinimo = null,
    ): ?string {
        $task = [
            'type' => 'ReCaptchaV3TaskProxyLess',
            'websiteURL' => $pageUrl,
            'websiteKey' => $siteKey,
            'pageAction' => $pageAction,
        ];

        if ($scoreMinimo !== null) {
            $task['minScore'] = $scoreMinimo;
        }

        return $this->resolver($task, $pageUrl);
    }

    /**
     * reCAPTCHA **Enterprise v3** (score, por ação) resolvido por SAÍDA RESIDENCIAL.
     *
     * 🔴 Gêmeo do `resolverRecaptchaV2Enterprise` abaixo, e existe pela MESMA razão medida: do IP
     * de datacenter o token é bem formado e reprovado, porque o `createAssessment` da origem julga
     * a reputação do egresso, não o tipo do token. O caso que ensinou isso foi o Projudi do TJPR —
     * **o mesmo estado** do portal de certidões do PR, que usa `useEnterprise: true`.
     *
     * A `pageAction` é parte da assinatura: tem de ser a string que o JS da origem declara (no CDW
     * do PR, `CDWPORTAL_automatica`). Token com ação diferente é recusado parecendo válido.
     *
     * 🔴 **Com proxy, o pedido à origem tem de sair pelo MESMO egresso** usado aqui, senão o token
     * nasce num IP e é gasto em outro — e a origem recusa com a mesma cara de "captcha inválido".
     *
     * ⚠️ **Sem proxy, cai no `…ProxyLess` e o token nasce no IP da farm do solucionador.** Isso
     * existe porque a nossa saída residencial **recusa tunelar `.gov.br`** (medido em 31/10/2026:
     * `CONNECT tunnel failed, 403` em todo host `.gov.br`, enquanto `.jus.br` e `.org` passam).
     * Para uma origem `.gov.br` que julgue reputação, portanto, não há caminho residencial hoje:
     * ou o proxyless é aceito, ou falta egresso — e isso é decisão de infraestrutura, não de código.
     *
     * @param  array{tipo?: string, host?: string, porta?: int, usuario?: string, senha?: string}  $proxy
     *                                                                                                     vazio cai no proxyless
     */
    public function resolverRecaptchaV3Enterprise(
        string $siteKey,
        string $pageUrl,
        string $pageAction,
        array $proxy,
        ?float $scoreMinimo = null,
    ): ?string {
        $host = trim((string) ($proxy['host'] ?? ''));
        $porta = (int) ($proxy['porta'] ?? 0);
        $comProxy = $host !== '' && $porta > 0;

        $task = $comProxy
            ? [
                'type' => 'ReCaptchaV3EnterpriseTask',
                'proxyType' => $proxy['tipo'] ?? 'http',
                'proxyAddress' => $host,
                'proxyPort' => $porta,
                'proxyLogin' => (string) ($proxy['usuario'] ?? ''),
                'proxyPassword' => (string) ($proxy['senha'] ?? ''),
            ]
            // 🔴 Sem proxy NÃO é equivalente, e quem chama precisa saber: o token nasce no IP da
            // farm do solucionador. Origem que julgue reputação de egresso pode reprová-lo mesmo
            // bem formado. É contingência medível, não o caminho preferido.
            : ['type' => 'ReCaptchaV3EnterpriseTaskProxyLess'];

        $task += [
            'websiteURL' => $pageUrl,
            'websiteKey' => $siteKey,
            'pageAction' => $pageAction,
        ];

        if ($scoreMinimo !== null) {
            $task['minScore'] = $scoreMinimo;
        }

        return $this->resolver($task, $pageUrl);
    }

    /**
     * reCAPTCHA **Enterprise** (v2 invisível) resolvido por SAÍDA RESIDENCIAL.
     *
     * 🔴 Existe porque o proxyless NÃO passa aqui. Medido em 2026-09-21 no Projudi do TJPR
     * (`enterprise.js?render=`, botão `g-recaptcha` invisível, `data-action`): do IP de datacenter,
     * TODO token — v3, v3-enterprise, v2-enterprise — volta `"Verificação do Captcha inválida"`. É
     * SCORE, não tipo de token: o `createAssessment` do tribunal reprova a reputação do egresso.
     * Pela saída residencial o mesmo token é aceito e a busca por CPF/CNPJ retorna a relação. Por
     * isso o proxy é OBRIGATÓRIO e a `pageAction` acompanha o `data-action` da página.
     *
     * @param  array{tipo?: string, host?: string, porta?: int, usuario?: string, senha?: string}  $proxy
     */
    public function resolverRecaptchaV2Enterprise(
        string $siteKey,
        string $pageUrl,
        string $pageAction,
        array $proxy,
        // CEAT do TRT1 (2026-09-28): caixa VISÍVEL com `data-action`. Mandar `isInvisible: true` ali
        // devolve "Invalid input, please check captcha type or pageUrl and invisible".
        bool $invisivel = true,
    ): ?string {
        $host = trim((string) ($proxy['host'] ?? ''));
        $porta = (int) ($proxy['porta'] ?? 0);

        if ($host === '' || $porta <= 0) {
            Log::warning('reCAPTCHA Enterprise exige saída residencial e nenhuma foi configurada', ['pagina' => $pageUrl]);

            return null;
        }

        return $this->resolver([
            'type' => 'ReCaptchaV2EnterpriseTask',
            'websiteURL' => $pageUrl,
            'websiteKey' => $siteKey,
            'isInvisible' => $invisivel,
            'pageAction' => $pageAction,
            'proxyType' => $proxy['tipo'] ?? 'http',
            'proxyAddress' => $host,
            'proxyPort' => $porta,
            'proxyLogin' => (string) ($proxy['usuario'] ?? ''),
            'proxyPassword' => (string) ($proxy['senha'] ?? ''),
        ], $pageUrl);
    }

    /**
     * OCR de um captcha texto-em-imagem. Devolve o texto lido, ou `null` se não resolveu.
     *
     * 🔴 **Só para captcha PRÓPRIO de imagem de origem pública e gratuita** — hoje a CNDT do TST
     * (`RpaCndtProvider`), ~4-6 chars alfanuméricos minúsculos. Mesma disciplina do resto da classe:
     * custa ~US$ 0,001 NOSSO por tentativa, falha devolve `null`, e quem chama traduz em `retry` —
     * nunca vira cobrança do cliente nem veredito sobre o alvo.
     *
     * `ImageToTextTask` costuma responder no PRÓPRIO `createTask` (síncrono, sem `taskId`); o poll
     * de `getTaskResult` fica de reserva para quando o CapSolver enfileira.
     *
     * `$opcoes`:
     * - `case` (bool) — distinção maiúscula/minúscula; default do serviço é `false`, e o da CNDT é
     *   minúsculo, então não mandar `true` sem medir.
     * - `module` (string) — modelo do CapSolver (ex.: `common`, `queueit`); sem isto usa o comum.
     * - `score` (float 0.8-1) — confiança mínima; piso alto encarece (ele repete) sem garantir acerto.
     *
     * @param  array{case?:bool,module?:string,score?:float}  $opcoes
     */
    public function resolverImagem(string $base64, array $opcoes = []): ?string
    {
        $corpo = preg_replace('#^data:image/[^;]+;base64,#i', '', trim($base64));

        if ($corpo === '') {
            return null;
        }

        $task = ['type' => 'ImageToTextTask', 'body' => $corpo];

        if (array_key_exists('case', $opcoes)) {
            $task['case'] = (bool) $opcoes['case'];
        }
        if (! empty($opcoes['module'])) {
            $task['module'] = (string) $opcoes['module'];
        }
        if (isset($opcoes['score'])) {
            $task['score'] = (float) $opcoes['score'];
        }

        $texto = $this->resolver($task, 'imagem-ocr', 'text');

        return is_string($texto) && trim($texto) !== '' ? trim($texto) : null;
    }

    /**
     * Devolve o `h-captcha-response` do hCaptcha, ou `null` se não resolveu.
     *
     * 🔴 **hCaptcha SEM proxy não existe mais no CapSolver.** Medido em 2026-08-29 contra o sitekey
     * de DEMONSTRAÇÃO do próprio hCaptcha, não só contra a origem: `HCaptchaTaskProxyLess` devolve
     * `ERROR_INVALID_TASK_DATA — "We don't support this service"`, e `HCaptchaTurboTask` devolve
     * `"Missing proxy params"`. Ou seja: não é bloqueio do alvo, é o modo proxyless que acabou.
     *
     * 🔴 **O proxy tem de ser o MESMO por onde o navegador sai.** Token de hCaptcha nasce amarrado
     * ao endereço: resolver por um IP e navegar por outro devolve token bem formado que a origem
     * recusa — falha silenciosa, cara de "senha errada". Quem chama passa os campos da MESMA saída
     * por onde navega (`App\Support\Egresso::para(...)->campos()`).
     *
     * `$invisivel` espelha o `render=explicit` da origem: no gov.br o widget não aparece até o
     * submit, e marcar errado muda o desafio que o CapSolver resolve.
     *
     * @param  array{host?:string,porta?:int,usuario?:string,senha?:string,tipo?:string}  $proxy
     */
    public function resolverHCaptcha(
        string $siteKey,
        string $pageUrl,
        array $proxy,
        bool $invisivel = true,
    ): ?string {
        $host = trim((string) ($proxy['host'] ?? ''));
        $porta = (int) ($proxy['porta'] ?? 0);

        if ($host === '' || $porta <= 0) {
            Log::warning('hCaptcha exige proxy e nenhum foi configurado', ['pagina' => $pageUrl]);

            return null;
        }

        return $this->resolver([
            'type' => 'HCaptchaTurboTask',
            'websiteURL' => $pageUrl,
            'websiteKey' => $siteKey,
            'isInvisible' => $invisivel,
            'proxyType' => $proxy['tipo'] ?? 'http',
            'proxyAddress' => $host,
            'proxyPort' => $porta,
            'proxyLogin' => (string) ($proxy['usuario'] ?? ''),
            'proxyPassword' => (string) ($proxy['senha'] ?? ''),
        ], $pageUrl);
    }

    /**
     * Devolve o `cf-turnstile-response` do Cloudflare Turnstile, ou `null` se não resolveu.
     *
     * 🔴 **Proxy OBRIGATÓRIO, e é medição.** O Turnstile do TJSP (sitekey
     * `0x4AAAAAABC6galUOytMs1K-`) amarra o token ao ENDEREÇO que o resolveu. Medido em 2026-09-01:
     * com `AntiTurnstileTaskProxyLess` o CapSolver devolve um token bem formado, o POST sai do
     * nosso IP e o portal recusa **em silêncio** — a resposta é a página do formulário de volta,
     * com `200`, e o erro escondido num `<textarea id="txaInfraValidacao" style="display:none">`.
     * Com `AntiTurnstileTask` e o MESMO proxy BR usado no POST, resolve em ~3 s. É o mesmo padrão
     * que `docs/provedores/jucer/junta-comercial-ro.md` registrou para o hCaptcha.
     *
     * ⚠️ Quem chama precisa sair pelo MESMO proxy. Resolver aqui e navegar por outro endereço é
     * exatamente o caso que falha calado.
     *
     * ⚠️ No formulário do TJSP o campo `hdnInfraCaptcha` é cosmético: quem o backend valida é o
     * `cf-turnstile-response`.
     *
     * O `action` faz parte da assinatura quando o site declara um (`data-action`); não inventar —
     * ler do HTML da origem. O TJSP não declara, e por isso o parâmetro é opcional.
     *
     * @param  array{host?:string,porta?:int,usuario?:string,senha?:string,tipo?:string}  $proxy
     */
    public function resolverTurnstile(
        string $siteKey,
        string $pageUrl,
        array $proxy,
        ?string $action = null,
    ): ?string {
        $host = trim((string) ($proxy['host'] ?? ''));
        $porta = (int) ($proxy['porta'] ?? 0);

        if ($host === '' || $porta <= 0) {
            Log::warning('Turnstile exige proxy e nenhum foi configurado', ['pagina' => $pageUrl]);

            return null;
        }

        $task = [
            'type' => 'AntiTurnstileTask',
            'websiteURL' => $pageUrl,
            'websiteKey' => $siteKey,
            'proxyType' => $proxy['tipo'] ?? 'http',
            'proxyAddress' => $host,
            'proxyPort' => $porta,
            'proxyLogin' => (string) ($proxy['usuario'] ?? ''),
            'proxyPassword' => (string) ($proxy['senha'] ?? ''),
        ];

        if ($action !== null && $action !== '') {
            $task['metadata'] = ['action' => $action];
        }

        // O Turnstile devolve a solução em `token`, não em `gRecaptchaResponse`.
        return $this->resolver($task, $pageUrl, 'token');
    }

    /**
     * Turnstile SEM proxy, para a origem que NÃO amarra o token ao IP que o resolveu.
     *
     * ⚠️ Não é o caso geral: o docblock de {@see self::resolverTurnstile()} registra que o TJSP
     * recusa em silêncio o token resolvido assim. Medido em 2026-09-17 no eproc do TJRJ (sitekey
     * `0x4AAAAAABrT2I820M7cd07z`): token do CapSolver, POST do nosso IP, relação de 1.000
     * processos. Usar só em portal que tenha essa medição — a escolha mora na config do portal.
     */
    public function resolverTurnstileSemProxy(string $siteKey, string $pageUrl, ?string $action = null): ?string
    {
        $task = [
            'type' => 'AntiTurnstileTaskProxyLess',
            'websiteURL' => $pageUrl,
            'websiteKey' => $siteKey,
        ];

        if ($action !== null && $action !== '') {
            $task['metadata'] = ['action' => $action];
        }

        return $this->resolver($task, $pageUrl, 'token');
    }

    /**
     * Devolve o valor do cookie `aws-waf-token` do AWS WAF, ou `null` se não resolveu.
     *
     * 🔴 **Não é token de formulário: é COOKIE.** Quem consome não põe num campo — põe no
     * cabeçalho `Cookie` (ou em `page.setCookie`) e navega. É a diferença que faz o WAF do Portal
     * da Transparência sair de `202`/`405` de corpo vazio para a página de verdade.
     *
     * 🔴 **Proxy OBRIGATÓRIO, e é medição.** Com `AntiAwsWafTaskProxyLess` o CapSolver devolve um
     * cookie bem formado que funciona por alguns minutos e depois passa a levar `202`/`405` sem
     * explicação — o WAF amarra o token ao ENDEREÇO que o resolveu, mesmo padrão já registrado
     * para o hCaptcha da JUCER e o Turnstile do TJSP. Com `AntiAwsWafTask` e o MESMO proxy BR por
     * onde o consumo sai, resolve em ~3-4 s e vale dos dois lados (medido em 2026-09-05: o mesmo
     * cookie passou pelo IP direto e pelo proxy).
     *
     * ⚠️ O cookie tem vida curta e orçamento de requisições — quem consome precisa tratar `202`/
     * `405` como "pegue outro", nunca como veredito da consulta.
     *
     * @param  array{host?:string,porta?:int,usuario?:string,senha?:string,tipo?:string}  $proxy
     */
    public function resolverAwsWaf(string $pageUrl, array $proxy): ?string
    {
        $host = trim((string) ($proxy['host'] ?? ''));
        $porta = (int) ($proxy['porta'] ?? 0);

        if ($host === '' || $porta <= 0) {
            Log::warning('AWS WAF exige proxy e nenhum foi configurado', ['pagina' => $pageUrl]);

            return null;
        }

        return $this->resolver([
            'type' => 'AntiAwsWafTask',
            'websiteURL' => $pageUrl,
            'proxyType' => $proxy['tipo'] ?? 'http',
            'proxyAddress' => $host,
            'proxyPort' => $porta,
            'proxyLogin' => (string) ($proxy['usuario'] ?? ''),
            'proxyPassword' => (string) ($proxy['senha'] ?? ''),
        ], $pageUrl, 'cookie');
    }

    /**
     * Cria a tarefa e espera o token. Único ponto que fala com o CapSolver — o que varia entre v2,
     * v3, hCaptcha e OCR de imagem é só o corpo de `task` e o campo da solução, e é por isso que as
     * entradas públicas são finas.
     *
     * `$caminhoSolucao` é a chave dentro de `solution`: `gRecaptchaResponse` para os captchas de
     * token, `text` para o `ImageToTextTask`. O OCR responde SÍNCRONO (a solução já vem no
     * `createTask`, sem `taskId`) — por isso o curto-circuito antes do poll.
     */
    private function resolver(array $task, string $pageUrl, string $caminhoSolucao = 'gRecaptchaResponse', ?int $tetoSegundos = null): ?string
    {
        $chave = trim((string) ($this->chave ?? config('services.capsolver.key', '')));

        if ($chave === '') {
            Log::warning('capsolver sem chave configurada', ['pagina' => $pageUrl]);

            return null;
        }

        $base = rtrim((string) config('services.capsolver.base_url', 'https://api.capsolver.com'), '/');
        $timeout = (int) config('services.capsolver.timeout', 30);

        try {
            $criacao = Http::timeout($timeout)
                ->asJson()
                ->post($base.'/createTask', [
                    'clientKey' => $chave,
                    'task' => $task,
                ]);

            // Curto-circuito do OCR: `ImageToTextTask` devolve a solução no PRÓPRIO `createTask`,
            // sem `taskId`. Insistir no poll de um task que não existe só gastaria requisição.
            if ((int) ($criacao->json('errorId') ?? 0) === 0) {
                $direto = $criacao->json('solution.'.$caminhoSolucao);

                if (is_string($direto) && trim($direto) !== '') {
                    return trim($direto);
                }
            }

            $taskId = (string) ($criacao->json('taskId') ?? '');

            if ($taskId === '') {
                Log::warning('capsolver recusou a tarefa', [
                    'tipo' => $task['type'] ?? null,
                    'http' => $criacao->status(),
                    'erro' => $criacao->json('errorDescription') ?? $criacao->json('errorCode'),
                ]);

                return null;
            }

            return $this->aguardar($base, $chave, $taskId, $timeout, $caminhoSolucao, $tetoSegundos);
        } catch (\Throwable $e) {
            Log::warning('capsolver falhou', ['erro' => $e->getMessage(), 'pagina' => $pageUrl]);

            return null;
        }
    }

    /**
     * Poll do resultado. O v2 resolve em ~15-30 s (medido) e o v3 costuma ser mais rápido, porque
     * não há imagem para clicar; o teto existe porque a alternativa é prender o worker
     * indefinidamente numa fonte que vale R$ 1,00. Os dois tipos devolvem `gRecaptchaResponse`.
     */
    private function aguardar(string $base, string $chave, string $taskId, int $timeout, string $caminhoSolucao = 'gRecaptchaResponse', ?int $tetoSegundos = null): ?string
    {
        $intervalo = max(1, (int) config('services.capsolver.intervalo_segundos', 3));

        // Teto por CHAMADA (cascata) vence o global: desistir cedo é o ponto, não o efeito colateral.
        $limite = $tetoSegundos !== null
            ? max($intervalo, $tetoSegundos)
            : max(10, (int) config('services.capsolver.espera_maxima_segundos', 120));
        $tentativas = (int) ceil($limite / $intervalo);

        for ($i = 0; $i < $tentativas; $i++) {
            sleep($intervalo);

            $resposta = Http::timeout($timeout)
                ->asJson()
                ->post($base.'/getTaskResult', ['clientKey' => $chave, 'taskId' => $taskId]);

            $estado = (string) ($resposta->json('status') ?? '');

            if ($estado === 'ready') {
                $token = (string) ($resposta->json('solution.'.$caminhoSolucao) ?? '');

                return $token !== '' ? $token : null;
            }

            // `errorId: 1` é veredito, não espera: insistir só queima tempo do worker.
            if ((int) ($resposta->json('errorId') ?? 0) === 1) {
                Log::warning('capsolver devolveu erro', [
                    'erro' => $resposta->json('errorDescription') ?? $resposta->json('errorCode'),
                ]);

                return null;
            }
        }

        Log::warning('capsolver estourou a espera', ['task' => $taskId, 'limite_s' => $limite]);

        return null;
    }
}
