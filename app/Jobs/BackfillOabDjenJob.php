<?php

namespace App\Jobs;

use App\Models\OabMonitorada;
use App\Services\Djen\VarreduraOab;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class BackfillOabDjenJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 3600;

    public int $tries = 3;

    public function __construct(public int $oabId) {}

    public function handle(VarreduraOab $varredura): void
    {
        if ($oab = OabMonitorada::find($this->oabId)) {
            $varredura->backfill($oab);
        }
    }
}
