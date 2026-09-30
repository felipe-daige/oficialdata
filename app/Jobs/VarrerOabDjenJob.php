<?php

namespace App\Jobs;

use App\Models\OabMonitorada;
use App\Services\Djen\DjenIndisponivel;
use App\Services\Djen\NotificadorIntimacoesOab;
use App\Services\Djen\VarreduraOab;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Janela recente do DJEN de UMA OAB — um job por OAB para que a falha de uma não derrube a
 * varredura das outras. Avisa página a página (ver `VarreduraOab::janela`).
 */
class VarrerOabDjenJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 540;

    public int $tries = 3;

    public int $uniqueFor = 7200;

    public function __construct(public int $oabId, public int $dias) {}

    public function uniqueId(): string
    {
        return $this->oabId.':'.$this->dias;
    }

    public function handle(VarreduraOab $varredura, NotificadorIntimacoesOab $notificador): void
    {
        $oab = OabMonitorada::find($this->oabId);
        if ($oab === null) {
            return;
        }

        $fim = now('America/Sao_Paulo')->toDateString();
        $inicio = now('America/Sao_Paulo')->subDays($this->dias)->toDateString();

        try {
            $varredura->janela($oab, $inicio, $fim, fn (array $novas) => $notificador->notificar($oab, $novas));
        } catch (DjenIndisponivel) {
            $this->release(600);
        }
    }
}
