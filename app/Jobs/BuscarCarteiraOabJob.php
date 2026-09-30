<?php

namespace App\Jobs;

use App\Models\OabMonitorada;
use App\Services\Djen\CarteiraTribunalOab;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class BuscarCarteiraOabJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 3600;

    public int $tries = 2;

    public function __construct(public int $oabId) {}

    public function handle(CarteiraTribunalOab $carteira): void
    {
        if ($oab = OabMonitorada::find($this->oabId)) {
            $carteira->buscar($oab);
        }
    }
}
