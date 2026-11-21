<?php

namespace App\Services\Captcha;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Resolve **hCaptcha** pelo 2Captcha.
 *
 * Existe porque o CapSolver — que resolve o reCAPTCHA do TJMG e do WebCidadão e continua fazendo
 * isso — **descontinuou o hCaptcha**. Medido em 2026-08-29: os seis nomes de tarefa
 * (`HCaptchaTask`, `HCaptchaTaskProxyLess`, `HCaptchaTurboTask`, `…TurboTaskProxyLess`,
 * `HCaptchaEnterpriseTask`, `…EnterpriseTaskProxyLess`) devolvem `ERROR_INVALID_TASK_DATA —
 * "This service is not supported"`, inclusive contra o sitekey de DEMONSTRAÇÃO do próprio hCaptcha.
 * Não é bloqueio do alvo: o serviço acabou.
 *
 * Quem usa isto hoje é o Login Único do gov.br (`sitekey 93b08d40-…`), porta de entrada de todo
 * portal que autentica por lá — a JUCER é o primeiro.
 *
 * 🔴 **Só para origem onde o captcha é a ÚNICA barreira anti-robô, e onde o acesso é legítimo.** A
 * regra do `CapSolver` vale igual aqui: portal com credencial, emolumento ou termo que proíba
 * automação continua fora — ali o caminho é convênio, não contorno.
 *
 * ⚠️ **Custa dinheiro NOSSO, por tentativa** (~R$ 0,015 no hCaptcha) e não entra no ledger do
 * cliente. Falha de resolução nunca pode virar cobrança: quem chama devolve `retry`.
 */
class TwoCaptcha
{
    /** Mesmo contrato de erro do CapSolver — quem chama traduz em `retry`, nunca em veredito. */
    public const ERRO = 'CAPTCHA_NAO_RESOLVIDO';

    public function __construct(private ?string $chave = null) {}

    public function configurado(): bool
    {
        return trim((string) ($this->chave ?? config('services.twocaptcha.key', ''))) !== '';
    }

    /**
     * @deprecated 2026-11-03 Comprar token de hCaptcha ACABOU no mercado: CapSolver e 2Captcha
     * tiraram o produto do catálogo (sem linha na tabela de preços, fora do índice da API,
     * páginas dedicadas em 404), e o endpoint legado que a conta ainda alcança não tem fila
     * atrás — o retorno virou "Workers could not solve the Captcha" crônico. Não é falta de
     * saldo. **Alvo novo não usa este método**: vença o desafio na própria aba, que além de
     * funcionar é mais barato e mais aceito (o token comprado carrega o IP e o navegador de quem
     * resolveu, e a origem recusa). Receita e armadilhas no §2.7 do playbook; driver em
     * `docker/rpa/src/hcaptcha-canvas.js`; classificadores em {@see classificarGrade} e
     * {@see resolverCoordenadas}. Único consumidor restante: `TjrjCertidoesProvider`.
     *
     * Devolve o `h-captcha-response`, ou `null` se não resolveu.
     *
     * 🔴 **Com proxy configurado, o token nasce do MESMO IP por onde o navegador sai.** hCaptcha
     * amarra o token ao endereço: resolver por um IP e navegar por outro devolve token bem formado
     * que a origem recusa — e o sintoma é indistinguível de "certificado recusado". Sem proxy, cai
     * no modo `Proxyless` (que o 2Captcha ainda oferece, ao contrário do CapSolver) — serve de
     * contingência, com taxa de aceitação menor.
     *
     * `$invisivel` espelha o `render=explicit` da origem: o widget do gov.br só aparece no submit,
     * e marcar errado muda o desafio que o serviço resolve.
     *
     * ⚠️ **`$tetoSegundos` existe porque o serviço VARIA muito.** O padrão são 180 s
     * (`services.twocaptcha.espera_maxima_segundos`), e no hCaptcha do TJRJ isso derrubou 2 de 3
     * tentativas em 2026-09-17 — sempre por estouro de espera, nunca por recusa (o mesmo sitekey
     * havia resolvido em 68 s horas antes). Quem chama sabe se vale esperar mais: onde falhar só
     * custa TEMPO (o protocolo não cobra e a conferência é grátis), esperar é melhor que desistir.
     *
     * 🔴 **`$userAgent` não é enfeite.** O token do hCaptcha carrega o UA de quem resolveu: se o
     * navegador que ENVIA anuncia outro, a origem responde "Captcha inválido" com o token perfeito
     * na mão (`ERL0033800` no gov.br, medido em 2026-08-29). Quem chama passa o MESMO UA que o
     * contêiner de RPA usa — ele vem na resposta do `abrir`.
     *
     * @param  array{ativo?:bool,host?:string,porta?:int,usuario?:string,senha?:string,tipo?:string}  $proxy
     */
    public function resolverHCaptcha(
        string $siteKey,
        string $pageUrl,
        array $proxy = [],
        bool $invisivel = true,
        ?string $userAgent = null,
        ?int $tetoSegundos = null,
    ): ?string {
        $host = trim((string) ($proxy['host'] ?? ''));
        $porta = (int) ($proxy['porta'] ?? 0);
        $comProxy = ($proxy['ativo'] ?? false) && $host !== '' && $porta > 0;

        $task = [
            'type' => $comProxy ? 'HCaptchaTask' : 'HCaptchaTaskProxyless',
            'websiteURL' => $pageUrl,
            'websiteKey' => $siteKey,
            'isInvisible' => $invisivel,
        ];

        if (filled($userAgent)) {
            $task['userAgent'] = $userAgent;
        }

        if ($comProxy) {
            $task['proxyType'] = $proxy['tipo'] ?? 'http';
            $task['proxyAddress'] = $host;
            $task['proxyPort'] = $porta;
            $task['proxyLogin'] = (string) ($proxy['usuario'] ?? '');
            $task['proxyPassword'] = (string) ($proxy['senha'] ?? '');
        }

        return $this->resolver($task, $pageUrl, tetoSegundos: $tetoSegundos);
    }

    /**
     * O token do Turnstile da PÁGINA DE DESAFIO do Cloudflare ("Um momento…"), ou `null`.
     *
     * Não é o Turnstile de formulário: o desafio exige os parâmetros que a página passa ao
     * `turnstile.render` (`action`, `cData`, `chlPageData`) e o MESMO user-agent do navegador que vai
     * receber o token pelo callback. Medido no TJPB em 16/11/2026: token devolvido em ~12 s, o
     * Cloudflare emitiu o `cf_clearance` para a nossa aba (US$ 0,0075). Autorizado pelo Felipe.
     */
    public function resolverTurnstileDesafio(
        string $siteKey,
        string $pageUrl,
        string $action,
        string $cData,
        string $pageData,
        ?string $userAgent = null,
    ): ?string {
        $task = [
            'type' => 'TurnstileTaskProxyless',
            'websiteURL' => $pageUrl,
            'websiteKey' => $siteKey,
            'action' => $action,
            'data' => $cData,
            'pagedata' => $pageData,
        ];

        if (filled($userAgent)) {
            $task['userAgent'] = $userAgent;
        }

        return $this->resolver($task, $pageUrl);
    }

    /**
     * Devolve o `g-recaptcha-response` do reCAPTCHA v2 checkbox, ou `null` se não resolveu.
     *
     * Sem proxy configurado cai em `RecaptchaV2TaskProxyless` (o 2Captcha ainda oferece). Com proxy,
     * o token nasce do MESMO IP por onde o request seguinte sai.
     *
     * @param  array{ativo?:bool,host?:string,porta?:int,usuario?:string,senha?:string,tipo?:string}  $proxy
     */
    public function resolverRecaptchaV2(
        string $siteKey,
        string $pageUrl,
        array $proxy = [],
        ?string $userAgent = null,
        ?int $tetoSegundos = null,
    ): ?string {
        $host = trim((string) ($proxy['host'] ?? ''));
        $porta = (int) ($proxy['porta'] ?? 0);
        $comProxy = ($proxy['ativo'] ?? false) && $host !== '' && $porta > 0;

        $task = [
            'type' => $comProxy ? 'RecaptchaV2Task' : 'RecaptchaV2TaskProxyless',
            'websiteURL' => $pageUrl,
            'websiteKey' => $siteKey,
        ];

        if (filled($userAgent)) {
            $task['userAgent'] = $userAgent;
        }

        if ($comProxy) {
            $task['proxyType'] = $proxy['tipo'] ?? 'http';
            $task['proxyAddress'] = $host;
            $task['proxyPort'] = $porta;
            $task['proxyLogin'] = (string) ($proxy['usuario'] ?? '');
            $task['proxyPassword'] = (string) ($proxy['senha'] ?? '');
        }

        return $this->resolver($task, $pageUrl, tetoSegundos: $tetoSegundos);
    }

    /**
     * Cria a tarefa de reCAPTCHA v2 e devolve o `taskId`, sem esperar pela solução.
     *
     * Existe para a CORRIDA da {@see RecaptchaV2Cascata}: com os dois solvers disparados de uma vez,
     * a latência vira a do MAIS RÁPIDO em vez da soma das esperas. Quem chama é responsável por
     * consultar {@see self::resultadoRecaptchaV2()} até obter veredito.
     */
    public function criarTarefaRecaptchaV2(string $siteKey, string $pageUrl): ?string
    {
        $chave = trim((string) ($this->chave ?? config('services.twocaptcha.key', '')));

        if ($chave === '') {
            return null;
        }

        $base = rtrim((string) config('services.twocaptcha.base_url', 'https://api.2captcha.com'), '/');

        try {
            $r = Http::timeout((int) config('services.twocaptcha.timeout', 30))
                ->acceptJson()
                ->post($base.'/createTask', ['clientKey' => $chave, 'task' => [
                    'type' => 'RecaptchaV2TaskProxyless',
                    'websiteURL' => $pageUrl,
                    'websiteKey' => $siteKey,
                ]]);

            $taskId = (string) ($r->json('taskId') ?? '');

            if ($taskId === '') {
                Log::warning('2captcha recusou a tarefa', ['erro' => $r->json('errorDescription') ?? $r->body()]);

                return null;
            }

            return $taskId;
        } catch (\Throwable $e) {
            Log::warning('2captcha inalcançável', ['erro' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Uma leitura do resultado, SEM dormir. `pronto` distingue "ainda processando" (false, sem
     * erro) de "acabou" — com `token` quando resolveu e `erro` quando o serviço desistiu.
     *
     * @return array{pronto: bool, token: ?string, erro: ?string}
     */
    public function resultadoRecaptchaV2(string $taskId): array
    {
        $chave = trim((string) ($this->chave ?? config('services.twocaptcha.key', '')));
        $base = rtrim((string) config('services.twocaptcha.base_url', 'https://api.2captcha.com'), '/');

        try {
            $r = Http::timeout((int) config('services.twocaptcha.timeout', 30))
                ->acceptJson()
                ->post($base.'/getTaskResult', ['clientKey' => $chave, 'taskId' => $taskId]);

            $status = (string) ($r->json('status') ?? '');

            if ($status === 'ready') {
                $token = (string) ($r->json('solution.gRecaptchaResponse') ?? $r->json('solution.token') ?? '');

                return ['pronto' => true, 'token' => $token !== '' ? $token : null, 'erro' => null];
            }

            if ($status !== 'processing') {
                return ['pronto' => true, 'token' => null, 'erro' => (string) ($r->json('errorDescription') ?? 'estado desconhecido')];
            }

            return ['pronto' => false, 'token' => null, 'erro' => null];
        } catch (\Throwable $e) {
            // Falha de rede numa leitura não é veredito: a próxima volta pode responder.
            return ['pronto' => false, 'token' => null, 'erro' => null];
        }
    }

    /**
     * OCR de um captcha texto-em-imagem. Devolve o texto lido, ou `null` se não resolveu.
     *
     * Contingência do `CapSolver::resolverImagem` — mesmo contrato, mesma família `ImageToTextTask`
     * (`body` = base64 sem o prefixo `data:`, solução em `solution.text`). Quem chama alterna pelo
     * provedor configurado; falha devolve `null` e o chamador traduz em `retry`, nunca em cobrança.
     *
     * `$opcoes`: `case` (bool, distinção maiúscula/minúscula) · `module` (modelo) · `min`/`max`
     * (tamanho da resposta).
     *
     * @param  array{case?:bool,module?:string,min?:int,max?:int}  $opcoes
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
        // Tamanho da resposta, quando o captcha é de tamanho fixo: o operador não devolve 3 letras
        // para um desafio de 4 (Bombeiros SP, 2026-10-01: 2 de 4 erros eram de tamanho).
        if (isset($opcoes['min'])) {
            $task['minLength'] = (int) $opcoes['min'];
        }
        if (isset($opcoes['max'])) {
            $task['maxLength'] = (int) $opcoes['max'];
        }

        $texto = $this->resolver($task, 'imagem-ocr', 'solution.text');

        return is_string($texto) && trim($texto) !== '' ? trim($texto) : null;
    }

    /**
     * Aponta **onde clicar** numa imagem única, em coordenadas de pixel.
     *
     * É a irmã de `classificarGrade` para o desafio que NÃO é grade. Medido no portal de certidões
     * do TJPA em 2026-11-03: lá o hCaptcha serve um `canvas` 500×470 único, com zero elementos
     * `.task-image` no DOM, e a resposta é uma lista de pontos. Reusar `classificarGrade` ali
     * devolve "o hCaptcha não abriu desafio" **com o desafio aberto na tela**, porque ela procura
     * nove ladrilhos que não existem.
     *
     * 🔴 Vale a mesma razão de ser de `classificarGrade`, e é ela que faz o caminho funcionar: o
     * serviço externo só OLHA a imagem e aponta; quem move o mouse, quem conversa com o
     * hcaptcha.com e quem recebe o token é a nossa própria aba. Comprar o token pronto deixou de
     * ser alternativa — CapSolver e 2Captcha tiraram o hCaptcha do catálogo (medido 2026-11-03), e
     * o endpoint legado que sobra responde "Workers could not solve" por não ter fila atrás.
     * Por isso aqui não há proxy nem User-Agent: é classificação de imagem, não emissão de token.
     *
     * 🔴 **`$maxCliques` não é refinamento.** Enunciado no singular ("Clique no ícone que é
     * diferente") tem UMA resposta, e sem o limite o trabalhador devolveu 2 e 3 pontos e derrubou
     * a rodada — medido no TJPA. Quem chama sabe ler o enunciado; passe o limite quando ele for
     * singular.
     *
     * ⚠️ As coordenadas voltam no referencial da IMAGEM enviada. Quem clica converte para a
     * página pela caixa do elemento recortado; não presuma 1:1 sem conferir o `devicePixelRatio`.
     *
     * @param  string  $imagem  PNG em base64 da área do desafio
     * @param  string  $instrucao  o enunciado, literal, como a origem o escreveu
     * @param  int|null  $maxCliques  teto de pontos, quando o enunciado pede um só
     * @return list<array{x:int,y:int}>|null pontos, ou `null` se não classificou
     */
    public function resolverCoordenadas(string $imagem, string $instrucao, ?int $maxCliques = null): ?array
    {
        $task = [
            'type' => 'CoordinatesTask',
            'body' => $imagem,
            'comment' => $instrucao,
            'minClicks' => 1,
        ];

        if ($maxCliques !== null && $maxCliques > 0) {
            $task['maxClicks'] = $maxCliques;
        }

        // Poll RÁPIDO, como na grade e pela mesma razão: o desafio fica ABERTO na nossa aba
        // enquanto o serviço pensa, e o hCaptcha o fecha sozinho depois de algumas dezenas de
        // segundos. Medido no TJPA: resposta em 7-18 s. Requisição de status não é cobrada.
        $pontos = $this->resolver($task, 'coordenadas-hcaptcha', 'solution.coordinates', intervalo: 2);

        if (! is_array($pontos)) {
            return null;
        }

        $limpos = [];

        foreach ($pontos as $p) {
            if (! is_array($p) || ! isset($p['x'], $p['y'])) {
                continue;
            }

            $x = (int) $p['x'];
            $y = (int) $p['y'];

            // Coordenada negativa é resposta corrompida, e clicar fora da área derruba a rodada
            // inteira sem dizer por quê — a mesma lição do índice fora da grade.
            if ($x >= 0 && $y >= 0) {
                $limpos[] = ['x' => $x, 'y' => $y];
            }
        }

        return $limpos;
    }

    /**
     * Classifica uma grade de ladrilhos e devolve **quais clicar**, 1-based.
     *
     * 🔴 **Este é o caminho que funciona no gov.br, e `resolverHCaptcha` acima é o que NÃO
     * funciona.** Comprar o token pronto entrega um `h-captcha-response` bem formado que a origem
     * recusa (`ERL0033800` pelo certificado, `ERL0000900` pelo CPF — medido em 2026-08-29 nos dois
     * modos, com proxy e proxyless): o token carrega a sessão, o IP e o navegador da farm. Aqui o
     * serviço externo só OLHA nove imagens e diz os índices; quem clica, quem conversa com o
     * hcaptcha.com e quem recebe o token é a nossa própria aba, no contêiner de RPA.
     *
     * Por isso não há proxy nem User-Agent nesta chamada: nada aqui é amarrado a uma sessão.
     * É classificação de imagem, não emissão de token.
     *
     * `$referencia` é o PNG de 90×90 recortado da TELA do desafio (não baixado pela URL — a URL
     * serve uma tira de 90×360 com as quatro variantes empilhadas). Vai como `imgInstructions`, e
     * é o que faz "clique nos conceitos apresentados na referência" ter resposta.
     *
     * @param  string  $grade  PNG em base64 da grade inteira
     * @param  string|null  $referencia  PNG em base64 da imagem de referência, quando houver
     * @return list<int>|null índices 1-based, ou `null` se não classificou
     */
    public function classificarGrade(
        string $grade,
        string $instrucao,
        ?string $referencia = null,
        int $linhas = 3,
        int $colunas = 3,
    ): ?array {
        $task = [
            'type' => 'GridTask',
            'body' => $grade,
            'rows' => $linhas,
            'columns' => $colunas,
            'comment' => $instrucao,
        ];

        if (filled($referencia)) {
            $task['imgInstructions'] = $referencia;
        }

        // 🔴 Poll RÁPIDO aqui, ao contrário do token. A grade fica aberta na nossa aba enquanto o
        // classificador pensa, e o hCaptcha fecha o desafio sozinho depois de algumas dezenas de
        // segundos — cada 5 s de intervalo ocioso é 5 s a menos de janela para responder. Grade sai
        // em 10-25 s medidos, então perguntar de 2 em 2 s recupera quase meio minuto num login de
        // 3 rodadas, e o custo é requisição de status, que não é cobrada.
        $cliques = $this->resolver($task, 'grade-hcaptcha', 'solution.click', intervalo: 2);

        if (! is_array($cliques)) {
            return null;
        }

        // Rodada sem nenhum ladrilho válido existe (o hCaptcha usa a resposta vazia como
        // verificação), mas índice fora da grade é resposta corrompida — e clicar nele derruba a
        // rodada inteira sem dizer por quê.
        $limpos = [];

        foreach ($cliques as $i) {
            $n = (int) $i;

            if ($n >= 1 && $n <= $linhas * $colunas) {
                $limpos[] = $n;
            }
        }

        return $limpos;
    }

    /**
     * Cria a tarefa e espera o token. Único ponto que fala com o 2Captcha.
     *
     * A API v2 é a mesma família do Anti-Captcha (`createTask`/`getTaskResult`), e NÃO é a `in.php`
     * antiga — quem procurar exemplo velho na internet vai achar a outra e ela responde texto
     * puro, não JSON.
     */
    private function resolver(array $task, string $pageUrl, string $caminhoSolucao = 'token', ?int $intervalo = null, ?int $tetoSegundos = null): mixed
    {
        $chave = trim((string) ($this->chave ?? config('services.twocaptcha.key', '')));

        if ($chave === '') {
            Log::warning('2captcha sem chave; captcha não será resolvido', ['pagina' => $pageUrl]);

            return null;
        }

        $base = rtrim((string) config('services.twocaptcha.base_url', 'https://api.2captcha.com'), '/');
        $timeout = (int) config('services.twocaptcha.timeout', 30);

        try {
            $criacao = Http::timeout($timeout)
                ->acceptJson()
                ->post($base.'/createTask', ['clientKey' => $chave, 'task' => $task]);

            $taskId = (string) ($criacao->json('taskId') ?? '');

            if ($taskId === '') {
                Log::warning('2captcha recusou a tarefa', [
                    'tipo' => $task['type'] ?? null,
                    'http' => $criacao->status(),
                    'erro' => $criacao->json('errorDescription') ?? $criacao->body(),
                ]);

                return null;
            }

            return $this->aguardar($base, $chave, $taskId, $timeout, $caminhoSolucao, $intervalo, $tetoSegundos);
        } catch (\Throwable $e) {
            Log::warning('2captcha inalcançável', ['erro' => $e->getMessage()]);

            return null;
        }
    }

    private function aguardar(string $base, string $chave, string $taskId, int $timeout, string $caminhoSolucao = 'token', ?int $intervaloForcado = null, ?int $tetoSegundos = null): mixed
    {
        $intervalo = max(1, $intervaloForcado ?? (int) config('services.twocaptcha.intervalo_segundos', 5));

        // 🔴 O teto por CHAMADA (cascata) não obedece ao piso de 30 s do teto global: o objetivo
        // dele é justamente desistir cedo e passar a vez ao próximo solver. Sem teto por chamada,
        // vale o global de sempre.
        $limite = $tetoSegundos !== null
            ? max($intervalo, $tetoSegundos)
            : max(30, (int) config('services.twocaptcha.espera_maxima_segundos', 180));
        $fim = time() + $limite;

        // hCaptcha invisível costuma sair em 15-40 s; a primeira leitura vem depois de uma pausa
        // porque perguntar imediatamente só gasta requisição.
        while (time() < $fim) {
            sleep($intervalo);

            $s = Http::timeout($timeout)
                ->acceptJson()
                ->post($base.'/getTaskResult', ['clientKey' => $chave, 'taskId' => $taskId]);

            $status = (string) ($s->json('status') ?? '');

            if ($status === 'ready') {
                if ($caminhoSolucao !== 'token') {
                    return $s->json($caminhoSolucao);
                }

                return (string) ($s->json('solution.gRecaptchaResponse') ?? $s->json('solution.token') ?? '') ?: null;
            }

            if ($status !== 'processing') {
                Log::warning('2captcha falhou na resolução', [
                    'task' => $taskId,
                    'erro' => $s->json('errorDescription') ?? $s->body(),
                ]);

                return null;
            }
        }

        Log::warning('2captcha estourou a espera', ['task' => $taskId, 'limite_s' => $limite]);

        return null;
    }
}
