<?php

namespace App\Services\Captcha;

use Illuminate\Support\Facades\Http;

/** API documentada em docs/provedores/tjba/sistemas.md. */
class TencentCaptcha
{
    public function resolver(string $appId, string $url): ?array
    {
        return $this->resolverVarios($appId, $url, 1)[0];
    }

    /**
     * Envia `$quantidade` tarefas de uma vez e acompanha todas juntas: o tempo total é o de UMA
     * resolução (~25 s), não a soma. Devolve uma posição por tarefa, `null` onde falhou.
     */
    public function resolverVarios(string $appId, string $url, int $quantidade): array
    {
        $solucoes = array_fill(0, max(1, $quantidade), null);
        $key = (string) config('services.twocaptcha.key');
        if ($key === '') {
            return $solucoes;
        }
        try {
            $ids = [];
            foreach (array_keys($solucoes) as $i) {
                $r = Http::asForm()->timeout(30)->post('https://2captcha.com/in.php', [
                    'key' => $key, 'method' => 'tencent', 'app_id' => $appId, 'pageurl' => $url,
                    'captcha_script' => 'https://ca.turing.captcha.qcloud.com/TCaptcha-global.js', 'json' => 1,
                ])->json();
                if (($r['status'] ?? null) === 1 && is_scalar($r['request'] ?? null)) {
                    $ids[$i] = (string) $r['request'];
                }
            }
            $deadline = microtime(true) + (int) config('services.twocaptcha.espera_maxima_segundos', 180);
            while ($ids !== [] && microtime(true) < $deadline) {
                sleep(max(1, (int) config('services.twocaptcha.intervalo_segundos', 5)));
                foreach ($ids as $i => $id) {
                    $r = Http::timeout(30)->get('https://2captcha.com/res.php', [
                        'key' => $key, 'action' => 'get', 'id' => $id, 'json' => 1,
                    ])->json();
                    if (($r['status'] ?? null) === 1) {
                        $s = $r['request'] ?? null;
                        $solucoes[$i] = is_array($s) && in_array($s['ret'] ?? null, [0, '0'], true)
                            && (string) ($s['appid'] ?? '') === $appId
                            && is_string($s['ticket'] ?? null) && $s['ticket'] !== ''
                            && is_string($s['randstr'] ?? null) && $s['randstr'] !== '' ? $s : null;
                        unset($ids[$i]);
                    } elseif (($r['request'] ?? '') !== 'CAPCHA_NOT_READY') {
                        unset($ids[$i]);
                    }
                }
            }
        } catch (\Throwable) {
            // Nunca registrar a URL do polling: contém a chave do solver.
        }

        return $solucoes;
    }
}
