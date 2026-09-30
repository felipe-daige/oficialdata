<?php

namespace App\Console\Commands;

use App\Models\OabMonitorada;
use App\Services\Djen\NotificadorIntimacoesOab;
use App\Services\Djen\VarreduraOab;
use Illuminate\Console\Command;

/** Janela do DJEN por OAB. `--dias=1` diário (ontem+hoje); `--dias=30` semanal = reconciliação de cancelados. */
class VarrerOabsDjen extends Command
{
    protected $signature = 'oab:varrer-djen {--dias=1}';

    protected $description = 'Varre o DJEN das OABs monitoradas e alerta intimações novas';

    public function handle(VarreduraOab $varredura, NotificadorIntimacoesOab $notificador): int
    {
        $fim = now('America/Sao_Paulo')->toDateString();
        $inicio = now('America/Sao_Paulo')->subDays((int) $this->option('dias'))->toDateString();

        OabMonitorada::where('status', 'ativa')->whereNotNull('backfill_concluido_em')->orderBy('id')
            ->each(function (OabMonitorada $oab) use ($varredura, $notificador, $inicio, $fim) {
                $notificador->notificar($oab, $varredura->janela($oab, $inicio, $fim));
            });

        return self::SUCCESS;
    }
}
