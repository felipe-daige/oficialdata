<?php

namespace App\Jobs;

use App\Models\ConsultaPendencia;
use App\Services\Consultas\Saude\ReprocessarPendencias;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Um job por lote mantém o aviso agrupado e evita duplicatas entre passagens do scheduler. */
class ReprocessarPendenciasParceiroJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public int $timeout = 900;

    /** @param array<int, bool> $pendencias id da pendência => é a sonda da fonte */
    public function __construct(public int $loteId, public array $pendencias) {}

    public function uniqueId(): string
    {
        return (string) $this->loteId;
    }

    public function handle(ReprocessarPendencias $reteste): void
    {
        $resolvidas = collect();
        foreach ($this->pendencias as $id => $sonda) {
            // Enquanto o job esperava, o pedido pode ter vencido, sido resolvido ou reagendado.
            $pendencia = ConsultaPendencia::vencidas()->where('referencia_id', $this->loteId)->find($id);
            if ($pendencia === null || $pendencia->expira_em?->lte(now())) {
                continue;
            }

            if ($reteste->processar($pendencia, $sonda)) {
                $resolvidas->push($pendencia);
            }
        }
        $reteste->notificar($resolvidas);
    }
}
