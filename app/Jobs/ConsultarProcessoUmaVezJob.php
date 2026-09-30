<?php

namespace App\Jobs;

use App\Models\Processo;
use App\Services\Monitoramento\ConsultaUnicaProcesso;
use App\Services\Monitoramento\VarreduraProcessos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

/**
 * A leitura da consulta única (`ConsultaUnicaProcesso`), já paga. Roda a MESMA varredura do
 * monitoramento: ela grava ficha e movimentações, estorna quando o tribunal não responde e emite o
 * desfecho do cartão de espera. Não liga `monitorado`.
 */
class ConsultarProcessoUmaVezJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 540;

    /** Uma tentativa: a varredura já trata a falha do tribunal (estorno + desfecho). */
    public int $tries = 1;

    public function __construct(public int $processoId) {}

    public function handle(VarreduraProcessos $varredura): void
    {
        $processo = Processo::withoutGlobalScopes()->with(['participante', 'cliente', 'user'])->find($this->processoId);

        try {
            if ($processo !== null) {
                $varredura->executar(collect([$processo]));
            }
        } finally {
            if ($processo !== null) {
                Cache::forget(ConsultaUnicaProcesso::chaveTrava($processo));
            }
        }
    }
}
