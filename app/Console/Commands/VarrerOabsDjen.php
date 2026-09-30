<?php

namespace App\Console\Commands;

use App\Jobs\BackfillOabDjenJob;
use App\Jobs\VarrerOabDjenJob;
use App\Models\OabMonitorada;
use Illuminate\Console\Command;

/**
 * Agenda a janela do DJEN de cada OAB (`--dias=1` diário; `--dias=30` semanal = reconciliação de
 * cancelados) e retoma o histórico que parou: sem sinal de vida (`updated_at`) há 1 h e sem
 * `backfill_concluido_em`, a cadeia de passos se perdeu — as falhas esgotaram as tentativas.
 */
class VarrerOabsDjen extends Command
{
    protected $signature = 'oab:varrer-djen {--dias=1}';

    protected $description = 'Agenda a varredura do DJEN das OABs monitoradas e retoma históricos travados';

    public function handle(): int
    {
        $dias = max(1, (int) $this->option('dias'));

        OabMonitorada::where('status', 'ativa')->whereNotNull('backfill_concluido_em')->pluck('id')
            ->each(fn (int $id) => VarrerOabDjenJob::dispatch($id, $dias));

        OabMonitorada::where('status', 'ativa')->whereNull('backfill_concluido_em')->where('updated_at', '<', now()->subHour())
            ->pluck('id')->each(fn (int $id) => BackfillOabDjenJob::dispatch($id));

        return self::SUCCESS;
    }
}
