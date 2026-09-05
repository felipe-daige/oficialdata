<?php

namespace App\Jobs;

use App\Models\VigilanciaParte;
use App\Services\Monitoramento\CobrancaMonitoramento;
use App\Services\Monitoramento\VigilanciaPartes;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Cobra o primeiro ciclo e faz a linha de base sem esperar o scheduler horário. */
class VarrerVigilanciasParteJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    /** @param  list<int>  $vigilanciaIds */
    public function __construct(public array $vigilanciaIds) {}

    public function handle(CobrancaMonitoramento $cobranca, VigilanciaPartes $vigilancias): void
    {
        $ativas = VigilanciaParte::query()
            ->whereIn('id', $this->vigilanciaIds)
            ->where('status', VigilanciaParte::STATUS_ATIVA)
            // Retry do job não repete a chamada das assinaturas que já formaram a linha de base.
            ->whereNull('ultima_varredura_em')
            ->with(['participante', 'cliente'])
            ->get();

        $aptas = $ativas->filter(function (VigilanciaParte $vigilancia) use ($cobranca): bool {
            $resultado = $cobranca->cobrarVigilancia($vigilancia, reservarVarredura: true);

            return in_array($resultado, [
                CobrancaMonitoramento::COBRADO,
                CobrancaMonitoramento::VIGENTE,
            ], true);
        })->map(fn (VigilanciaParte $vigilancia) => $vigilancia->fresh(['participante', 'cliente']));

        if ($aptas->isNotEmpty()) {
            $vigilancias->executar($aptas);
        }
    }
}
