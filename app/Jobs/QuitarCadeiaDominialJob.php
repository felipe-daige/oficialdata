<?php

namespace App\Jobs;

use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\CadeiaDominialRobo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Quitação da cadeia dominial: o único ato pago dela. `tries = 1` e sem `failed()` que repita:
 * falha depois do envio vira conferência humana no {@see CadeiaDominialRobo}, nunca outro clique.
 */
class QuitarCadeiaDominialJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 420;

    public function __construct(public int $pedidoId)
    {
        $this->onQueue('rpa');
    }

    public function handle(CadeiaDominialRobo $robo): void
    {
        if ($p = CertidaoPedido::find($this->pedidoId)) {
            $robo->quitar($p);
        }
    }

    /** Morte do processo no meio da chamada: pode ter clicado. Conferência humana, sem repetir. */
    public function failed(?\Throwable $e): void
    {
        if ($p = CertidaoPedido::find($this->pedidoId)) {
            app(\App\Services\Consultas\Cartorio\OrcamentoCadeiaDominial::class)
                ->marcarConferenciaHumana($p, ['estado' => 'JOB_FALHOU', 'motivo' => (string) $e?->getMessage()]);
        }
    }
}
