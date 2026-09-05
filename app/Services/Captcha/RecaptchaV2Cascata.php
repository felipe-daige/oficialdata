<?php

namespace App\Services\Captcha;

use Illuminate\Support\Facades\Log;

/**
 * Resolve um reCAPTCHA v2 disputando os solvers em CORRIDA: dispara a tarefa em todos de uma vez e
 * devolve o token do primeiro que responder.
 *
 * ## Por que corrida, e não fila
 *
 * Medido em 2026-09-03 contra o sitekey do CNJ improbidade, 5 amostras de cada:
 *
 * | solver    | amostras (s)                    | mediana | pior |
 * |-----------|---------------------------------|---------|------|
 * | 2Captcha  | 5,2 · 5,3 · 5,3 · 61,6 · 77,0   | ~5      | 77   |
 * | CapSolver | 4,4 · 15,8 · 17,0 · 17,0 · 21,1 | ~17     | 21   |
 *
 * O 2Captcha é fila HUMANA: entrega em ~5 s quase sempre e ocasionalmente prende o worker por mais
 * de um minuto. O CapSolver é ML — mais lento na mediana, mas sem a cauda. Nenhum sozinho serve.
 *
 * 🔴 **A primeira tentativa foi uma cascata SEQUENCIAL (teto curto no primeiro, o segundo depois) e
 * ela SOMA as esperas em vez de cortá-las.** Medido em produção: 20,7 s do 2Captcha estourando o
 * teto + 38,0 s do CapSolver = 58,7 s — pior do que ter chamado só o CapSolver. Três consultas
 * seguidas deram 61,5 · 27,8 · 34,4 s. Em corrida, a latência é a do MAIS RÁPIDO
 * (`min`), não a soma: o caso bom continua ~5 s e o ruim fica no teto do CapSolver.
 *
 * ⚠️ **A corrida paga os dois tokens, sempre** (~R$ 0,02 contra R$ 0,01). É deliberado: a fonte
 * vende a R$ 1,00 e o que estava caro era o worker parado, não o token. Quem quiser o
 * comportamento antigo põe um solver só na config.
 *
 * Config em `services.captcha_recaptcha_v2`: `solvers` (ordem = desempate quando os dois ficam
 * prontos na mesma volta), `intervalo_segundos` e `teto_segundos`. Solver sem chave é PULADO em
 * silêncio — contingência não contratada não é erro. Nenhum resolveu → `null`, e quem chama traduz
 * em `retry`/fallback, NUNCA em veredito.
 */
class RecaptchaV2Cascata
{
    public function __construct(
        private ?TwoCaptcha $twocaptcha = null,
        private ?CapSolver $capsolver = null,
    ) {}

    /**
     * Devolve o `g-recaptcha-response` do primeiro solver que resolver, ou `null` se nenhum resolveu.
     *
     * `$solvers` sobrescreve a config — serve ao teste e a quem tenha perfil de latência próprio.
     *
     * @param  list<string>|null  $solvers
     */
    public function resolver(string $siteKey, string $pageUrl, ?array $solvers = null, ?int $tetoSegundos = null): ?string
    {
        $cfg = (array) config('services.captcha_recaptcha_v2', []);
        $solvers ??= (array) ($cfg['solvers'] ?? ['twocaptcha']);
        $intervalo = max(1, (int) ($cfg['intervalo_segundos'] ?? 2));
        $teto = max($intervalo, $tetoSegundos ?? (int) ($cfg['teto_segundos'] ?? 90));

        $t0 = microtime(true);
        $corrida = [];

        // Largada: dispara TODOS antes de esperar qualquer um. Criar tarefa é uma requisição curta;
        // esperar é que custa. Disparar dentro do laço de espera devolveria a soma que a corrida
        // veio eliminar.
        foreach ($solvers as $nome) {
            $solver = $this->instancia((string) $nome);

            if ($solver === null || ! $solver->configurado()) {
                continue;
            }

            $taskId = $solver->criarTarefaRecaptchaV2($siteKey, $pageUrl);

            if ($taskId !== null) {
                $corrida[(string) $nome] = ['solver' => $solver, 'task' => $taskId];
            }
        }

        if ($corrida === []) {
            Log::warning('recaptcha v2: nenhum solver disponível', ['solvers' => $solvers]);

            return null;
        }

        while (microtime(true) - $t0 < $teto) {
            sleep($intervalo);

            foreach ($corrida as $nome => $competidor) {
                $r = $competidor['solver']->resultadoRecaptchaV2($competidor['task']);

                if (! $r['pronto']) {
                    continue;
                }

                if (($r['token'] ?? null) !== null) {
                    Log::info('recaptcha v2 resolvido', [
                        'solver' => $nome,
                        'segundos' => round(microtime(true) - $t0, 1),
                        'concorrentes' => count($corrida),
                    ]);

                    return $r['token'];
                }

                // Desistiu: sai da corrida para não gastar leitura, mas os outros seguem.
                Log::warning('recaptcha v2: solver desistiu', ['solver' => $nome, 'erro' => $r['erro']]);
                unset($corrida[$nome]);
            }

            if ($corrida === []) {
                return null;
            }
        }

        Log::warning('recaptcha v2: corrida estourou o teto', [
            'teto_s' => $teto,
            'solvers' => array_keys($corrida),
        ]);

        return null;
    }

    private function instancia(string $nome): TwoCaptcha|CapSolver|null
    {
        return match ($nome) {
            'twocaptcha' => $this->twocaptcha ??= app(TwoCaptcha::class),
            'capsolver' => $this->capsolver ??= app(CapSolver::class),
            default => null,
        };
    }
}
