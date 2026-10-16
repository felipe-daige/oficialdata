<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\AnubisPassaporteFalhouAdmin;
use App\Services\Consultas\Anubis\AnubisFalhou;
use App\Services\Consultas\Anubis\PassaporteAnubis;
use App\Services\Consultas\Anubis\RenovadorAnubis;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Mantém vivo o passaporte do Anubis dos portais `pje-consulta-api` com `anubis: true` (TRT23).
 *
 * Roda no SCHEDULER, a cada 10 min (`runInBackground`): o scheduler monta `app/` — onde mora o
 * binário — e relê a agenda sozinho, então nada aqui exige reiniciar o container (o que derrubaria
 * a sessão gov.br do eproc). A decisão de renovar é do `PassaporteAnubis::precisaRenovar()`.
 *
 * Duas falhas seguidas com o passaporte vencendo em < 24 h → alerta ao admin, no máximo a cada 6 h.
 */
class PjeAnubisRenovarCommand extends Command
{
    protected $signature = 'pje:anubis-renovar
        {--portal=* : chave do portal (ex.: trt23); vazio = todos com anubis}
        {--forcar : renova mesmo com passaporte válido}';

    protected $description = 'Renova o passaporte do Anubis dos portais pje-consulta-api que o exigem';

    public function handle(PassaporteAnubis $passaporte, RenovadorAnubis $renovador): int
    {
        $codigo = self::SUCCESS;

        foreach ($this->portais() as $portal) {
            if (! $this->option('forcar') && ! $passaporte->precisaRenovar($portal)) {
                $this->line("{$portal}: passaporte válido até {$passaporte->expiraEm($portal)?->toIso8601String()}.");

                continue;
            }

            try {
                $solucao = $renovador->renovar($portal);
                Cache::forget(self::chaveFalhas($portal));

                if ($solucao === null) {
                    $this->info("{$portal}: a origem não pediu prova agora (sem Anubis).");
                    Log::info('Anubis: origem sem desafio', ['portal' => $portal]);

                    continue;
                }

                $this->info("{$portal}: renovado em {$solucao->segundos} s; vence {$passaporte->expiraEm($portal)?->toIso8601String()}.");
                Log::info('Anubis: passaporte renovado', ['portal' => $portal, 'segundos' => $solucao->segundos]);
            } catch (AnubisFalhou $e) {
                $codigo = self::FAILURE;
                $falhas = (int) Cache::get(self::chaveFalhas($portal), 0) + 1;
                Cache::put(self::chaveFalhas($portal), $falhas, now()->addDays(2));

                $this->error("{$portal}: {$e->getMessage()}");
                Log::warning('Anubis: renovação falhou', ['portal' => $portal, 'falhas' => $falhas, 'motivo' => $e->getMessage()]);

                $this->talvezAlertar($passaporte, $portal, $falhas, $e->getMessage());
            }
        }

        return $codigo;
    }

    /** @return list<string> */
    private function portais(): array
    {
        $pedidos = array_values(array_filter((array) $this->option('portal')));

        if ($pedidos !== []) {
            return $pedidos;
        }

        $portais = (array) config('consultas.providers.pje_consulta_api.portais', []);

        return array_keys(array_filter($portais, fn ($p) => is_array($p) && ($p['anubis'] ?? false)));
    }

    private function talvezAlertar(PassaporteAnubis $passaporte, string $portal, int $falhas, string $motivo): void
    {
        $expira = $passaporte->expiraEm($portal);

        if ($falhas < 2 || ($expira !== null && $expira->greaterThan(now()->addDay()))) {
            return;
        }

        if (! Cache::add("pje_consulta_api:anubis:{$portal}:alertado", 1, now()->addHours(6))) {
            return;
        }

        try {
            $admins = User::where('is_admin', true)->get();

            if ($admins->isNotEmpty()) {
                Notification::send($admins, new AnubisPassaporteFalhouAdmin($portal, $motivo, $falhas, $expira?->toIso8601String()));
            }
        } catch (\Throwable $e) {
            Log::warning('Falha ao avisar admin sobre o Anubis', ['erro' => $e->getMessage()]);
        }
    }

    private static function chaveFalhas(string $portal): string
    {
        return "pje_consulta_api:anubis:{$portal}:falhas";
    }
}
