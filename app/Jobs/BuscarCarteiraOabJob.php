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

    private ?string $alvoAoAgendar = null;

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
            if ($oab->status !== 'ativa') {
                return;
            }

            // Enquanto a continuação espera, o uniqueId impede enfileirar outra seleção.
            // Se o alvo mudou, esta entrega atende o pedido atual desde a primeira fonte.
            $alvo = $oab->assinaturaCarteira();
            $pendentes = $this->alvoAoAgendar !== null && $this->alvoAoAgendar !== $alvo ? [] : $this->fontesPendentes;
            $uuid = $this->job?->uuid();
            if ($uuid !== null && in_array('BA', $oab->estados ?? [$oab->uf], true)) {
                $resultado = $carteira->buscar($oab, $pendentes, hash('sha256', $uuid.$alvo));
            } else {
                $resultado = $pendentes === [] ? $carteira->buscar($oab) : $carteira->buscar($oab, $pendentes);
            }
            if ($resultado['continuar'] ?? false) {
                $proximo = new self($this->oabId);
                $proximo->alvoAoAgendar = $alvo;
                $proximo->fontesPendentes = $resultado['fontes_pendentes'] ?? [];
                dispatch($proximo)->delay(now()->addSeconds(5));
            }
        }
    }
}
