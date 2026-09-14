<?php

namespace App\Services\Consultas;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ThrottleProvider
{
    /**
     * Quantos segundos esperar na fila antes de desistir DA PAUSA — nunca da consulta.
     *
     * O lock é segurado DURANTE a espera, então o enésimo da fila leva ~(n−1) × janela só para
     * adquirir: a fila comporta ~(espera / janela + 1) chamadas concorrentes. Com 10 s e janela de
     * 1 s, são ~11 — contra 3 workers, a folga de hoje.
     *
     * Configurável pelo mesmo motivo do `espera_portal_s` do portão do e-SAJ: é dimensionamento de
     * fila, e quem escalar worker precisa poder acompanhar sem deploy. `ThrottleProviderTest` cobra
     * a folga contra a concorrência real a cada mudança de `rps`.
     */
    private function esperaFilaS(): int
    {
        return max(1, (int) config('consultas.throttle.espera_fila_s', 10));
    }

    /** Espera o necessário para respeitar a janela mínima entre chamadas ao provider. */
    public function aguardar(string $provider): void
    {
        $rps = (float) config("consultas.providers.{$provider}.rate_limit_por_segundo", 0);
        if ($rps <= 0) {
            return; // sem limite (ex: minhareceita)
        }

        $janelaMs = (int) ceil(1000 / $rps);
        $key = "consultas:throttle:{$provider}";

        $espera = $this->esperaFilaS();
        $lock = Cache::lock("{$key}:lock", $espera);

        // 🔴 Fila cheia CEDE a pausa; nunca derruba a consulta (2026-09-14).
        //
        // `block()` lança `LockTimeoutException` ao estourar a espera, e ninguém a capturava no
        // caminho principal (`ProcessarConsultaJob::consultarFonte`, cujo laço de fontes não tem
        // `try`): a exceção subia e matava o job de uma consulta **já paga**, com o dinheiro
        // voltando só pelo caminho lento do `consultas:expirar-travados`.
        //
        // Medido no stress de 2026-09-14: 15 processos concorrentes com janela de 1 s → 12 passaram
        // e **3 estouraram** em ~10 s, exatamente onde a conta manda (tolerância = 10 × rps + 1).
        //
        // ⚠️ Seguir sem a pausa pode furar a cadência combinada com o provedor — e é o mal MENOR,
        // de propósito: a origem responde a isso com um código que já sabemos tratar (`retry`, com
        // auto-retry e estorno), enquanto o job morto não entrega nem devolve. É a mesma escolha do
        // portão por portal do e-SAJ (`EsajProvider::comPortalExclusivo`), e os dois mecanismos de
        // espera do motor passam a degradar do mesmo jeito em vez de um ceder e o outro explodir.
        //
        // Não é alcançável na topologia de hoje — 3 workers contra 11 toleradas —, e
        // `ThrottleProviderTest` cobra essa folga a cada mudança de `rps`. Isto é a rede por baixo.
        try {
            $lock->block($espera);
        } catch (LockTimeoutException) {
            Log::warning('throttle: fila cheia, consulta seguiu SEM a pausa', [
                'provider' => $provider,
                'janela_ms' => $janelaMs,
                'espera_s' => $espera,
            ]);

            return;
        }

        try {
            $ultimaMs = (int) Cache::get($key, 0);
            $agoraMs = (int) (microtime(true) * 1000);
            $faltaMs = ($ultimaMs + $janelaMs) - $agoraMs;
            if ($faltaMs > 0) {
                usleep($faltaMs * 1000);
                $agoraMs += $faltaMs;
            }
            Cache::put($key, $agoraMs, 60);
        } finally {
            $lock->release();
        }
    }
}
