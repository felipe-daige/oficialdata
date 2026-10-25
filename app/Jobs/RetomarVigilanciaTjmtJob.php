<?php

namespace App\Jobs;

use App\Models\VigilanciaParte;
use App\Services\Monitoramento\ProgressoVigilanciaTjmt;
use App\Services\Monitoramento\RegistroExecucaoMonitoramento;
use App\Services\Monitoramento\VigilanciaPartes;
use App\Services\Monitoramento\VigilanciaTjmt;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RetomarVigilanciaTjmtJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 180;

    public int $uniqueFor = 3600;

    public function __construct(public int $vigilanciaId, public string $documento, public string $execucao)
    {
        $this->onQueue('monitoramento');
    }

    public function uniqueId(): string
    {
        return $this->vigilanciaId.':'.$this->execucao;
    }

    public function handle(VigilanciaPartes $motor): void
    {
        if (! $motor->habilitada()) {
            return;
        }
        $v = VigilanciaParte::with(['cliente', 'participante'])->find($this->vigilanciaId);
        if (! $v || $v->status !== VigilanciaParte::STATUS_ATIVA || ! VigilanciaTjmt::pendente($v)
            || $v->documento() !== $this->documento || $v->tjmt_coleta['id'] !== $this->execucao) {
            ProgressoVigilanciaTjmt::atualizar($this->vigilanciaId, $this->execucao, [], cancelada: true);

            return;
        }
        RegistroExecucaoMonitoramento::anotarCobranca(RegistroExecucaoMonitoramento::TIPO_PARTE,
            $v->id, 0, RegistroExecucaoMonitoramento::COBRANCA_CONTINUACAO);
        $motor->executar(collect([$v]));
    }
}
