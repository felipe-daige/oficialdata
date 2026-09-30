<?php

namespace App\Jobs;

use App\Models\OabMonitorada;
use App\Services\Djen\CarteiraTribunalOab;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Carteira da OAB pela busca do próprio tribunal. ÚNICO por OAB: salvar estados várias vezes não
 * pode empilhar varreduras em portais públicos — rajada é como um portal ganha WAF.
 */
class BuscarCarteiraOabJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 540;

    public int $tries = 2;

    public int $uniqueFor = 3600;

    public function __construct(public int $oabId) {}

    public function uniqueId(): string
    {
        return (string) $this->oabId;
    }

    public function handle(CarteiraTribunalOab $carteira): void
    {
        if ($oab = OabMonitorada::find($this->oabId)) {
            $carteira->buscar($oab);
        }
    }
}
