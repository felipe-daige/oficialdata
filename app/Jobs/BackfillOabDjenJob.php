<?php

namespace App\Jobs;

use App\Models\OabMonitorada;
use App\Services\Djen\DjenIndisponivel;
use App\Services\Djen\VarreduraOab;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * UM PASSO do histórico do DJEN de uma OAB; o passo seguinte vem como novo job, com o cursor.
 *
 * 🔴 Em passos porque o worker mata job com mais de 600 s (`--timeout=600`) e uma OAB grande leva
 * ~1 h: um job único morria no meio, recomeçava da página 1 e nunca terminava. `UntilProcessing`:
 * a trava cai quando o passo começa, para ele poder agendar o seguinte.
 */
class BackfillOabDjenJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Orçamento do passo (240 s) + pior página (3 × 60 s) + folga, abaixo dos 600 s do worker. */
    public int $timeout = 540;

    /** Cada `release()` conta tentativa: DJEN fora por algumas horas não pode matar o histórico. */
    public int $tries = 30;

    public function __construct(public int $oabId, public ?array $cursor = null) {}

    public function uniqueId(): string
    {
        return (string) $this->oabId;
    }

    public function handle(VarreduraOab $varredura): void
    {
        $oab = OabMonitorada::find($this->oabId);
        if ($oab === null) {
            return;
        }

        try {
            $proximo = $varredura->passo($oab, $this->cursor, (int) config('djen.paginas_por_passo', PHP_INT_MAX));
        } catch (DjenIndisponivel) {
            $this->release(120);

            return;
        }

        if ($proximo !== null) {
            self::dispatch($this->oabId, $proximo);
        }
    }
}
