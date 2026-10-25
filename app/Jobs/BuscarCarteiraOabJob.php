<?php

namespace App\Jobs;

use App\Models\OabMonitorada;
use App\Services\Djen\CarteiraTribunalOab;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Carteira da OAB pela busca do próprio tribunal. ÚNICO por OAB: salvar estados várias vezes não
 * pode empilhar varreduras em portais públicos — rajada é como um portal ganha WAF. A trava vale
 * só enquanto ESPERA na fila: salvar estados durante a execução entra na fila depois, não se perde.
 */
class BuscarCarteiraOabJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 540;

    public int $tries = 2;

    public int $uniqueFor = 3600;

    public array $fontesPendentes = [];

    public function __construct(public int $oabId) {}

    public function uniqueId(): string
    {
        return (string) $this->oabId;
    }

    public function middleware(): array
    {
        return [(new \Illuminate\Queue\Middleware\WithoutOverlapping('carteira-oab:'.$this->oabId))->releaseAfter(30)->expireAfter(600)];
    }

    public function handle(CarteiraTribunalOab $carteira): void
    {
        if ($oab = OabMonitorada::find($this->oabId)) {
            // Conta só de alertas (Gratuito) não busca carteira: cobre a rebusca semanal e
            // qualquer outro disparo, porque a decisão fica aqui e não em cada chamador.
            $dono = \App\Models\User::find($oab->user_id);
            if ($dono !== null && app(\App\Services\Entitlements\EntitlementService::class)->oabSomenteAlertas($dono)) {
                return;
            }
            $resultado = $this->fontesPendentes === [] ? $carteira->buscar($oab)
                : $carteira->buscar($oab, $this->fontesPendentes);
            if ($resultado['continuar'] ?? false) {
                $proximo = new self($this->oabId);
                $proximo->fontesPendentes = $resultado['fontes_pendentes'] ?? [];
                dispatch($proximo)->delay(now()->addSeconds(5));
            }
        }
    }
}
