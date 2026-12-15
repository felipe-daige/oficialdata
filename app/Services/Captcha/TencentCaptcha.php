<?php

namespace App\Services\Captcha;

use Illuminate\Support\Facades\Http;

/** API documentada em docs/provedores/tjba/sistemas.md. */
class TencentCaptcha
{
    /**
     * @param  array{tipo?: string, host?: string, porta?: int, usuario?: string, senha?: string}|null  $proxy
     *                                                                                                          a saída da consulta
     */
    public function resolver(string $appId, string $url, ?array $proxy = null): ?array
    {
        return $this->resolverVarios($appId, $url, 1, $proxy)[0];
    }

    /**
     * Envia `$quantidade` tarefas de uma vez e acompanha todas juntas: o tempo total é o de UMA
     * resolução (~25 s), não a soma. Devolve uma posição por tarefa, `null` onde falhou.
     *
     * 🔴 `$proxy` = a saída que a CONSULTA usa. O Projudi do TJBA (16/11/2026) passou a encerrar a
     * sessão ("A sessão expirou") quando o ticket nasce num IP e é gasto em outro; resolvido pela
     * mesma saída residencial pegajosa, o ticket passa. Sem proxy, a tarefa sai como sempre saiu.
     *
     * @param  array{tipo?: string, host?: string, porta?: int, usuario?: string, senha?: string}|null  $proxy
     */
    public function resolverVarios(string $appId, string $url, int $quantidade, ?array $proxy = null, ?float $prazo = null): array
    {
        $solucoes = array_fill(0, max(1, $quantidade), null);
        $key = (string) config('services.twocaptcha.key');
        if ($key === '') {
            return $solucoes;
        }
        try {
            $ids = [];
            $tarefa = ['key' => $key, 'method' => 'tencent', 'app_id' => $appId, 'pageurl' => $url,
                'captcha_script' => 'https://ca.turing.captcha.qcloud.com/TCaptcha-global.js', 'json' => 1];
            if (trim((string) ($proxy['host'] ?? '')) !== '' && (int) ($proxy['porta'] ?? 0) > 0) {
                $usuario = (string) ($proxy['usuario'] ?? '');
                $tarefa['proxy'] = ($usuario !== '' ? $usuario.':'.(string) ($proxy['senha'] ?? '').'@' : '')
                    .$proxy['host'].':'.(int) $proxy['porta'];
                $tarefa['proxytype'] = strtoupper((string) ($proxy['tipo'] ?? 'http'));
            }
            foreach (array_keys($solucoes) as $i) {
                $restante = $prazo === null ? 30 : $prazo - microtime(true);
                if ($restante <= 0) {
                    break;
                }
                $r = Http::asForm()->timeout(min(30, $restante))->post('https://2captcha.com/in.php', $tarefa)->json();
                if (($r['status'] ?? null) === 1 && is_scalar($r['request'] ?? null)) {
                    $ids[$i] = (string) $r['request'];
                }
            }
            $deadline = microtime(true) + (int) config('services.twocaptcha.espera_maxima_segundos', 180);
            if ($prazo !== null) {
                $deadline = min($deadline, $prazo);
            }
            $intervalo = max(1, (int) config('services.twocaptcha.intervalo_segundos', 5));
            while ($ids !== [] && microtime(true) < $deadline) {
                $pausa = $prazo === null ? $intervalo : min($intervalo, max(0, $deadline - microtime(true)));
                usleep((int) ($pausa * 1_000_000));
                foreach ($ids as $i => $id) {
                    $restante = $prazo === null ? 30 : $deadline - microtime(true);
                    if ($restante <= 0) {
                        break 2;
                    }
                    $r = Http::timeout(min(30, $restante))->get('https://2captcha.com/res.php', [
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
