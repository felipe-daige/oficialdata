<?php

namespace App\Jobs;

use App\Models\MatriculaLeitura;
use App\Services\Cartorio\LeituraMatriculaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Lê a matrícula no worker (docs/produtos/leitura-matricula.md §6). Uma tentativa: o retry do
 * Gemini já mora no cliente HTTP, e repetir aqui cobraria tokens de novo sobre o mesmo PDF.
 */
class LerMatriculaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    // Timeout do Gemini (180 s) × 3 tentativas, com folga.
    public int $timeout = 600;

    public function __construct(public int $leituraId) {}

    public function handle(LeituraMatriculaService $servico): void
    {
        $leitura = MatriculaLeitura::find($this->leituraId);

        if ($leitura !== null) {
            $servico->processar($leitura);
        }
    }

    public function failed(\Throwable $e): void
    {
        $leitura = MatriculaLeitura::find($this->leituraId);

        if ($leitura !== null && $leitura->emAndamento()) {
            $leitura->update(['status' => MatriculaLeitura::STATUS_FALHOU, 'motivo' => 'A leitura não terminou.']);
            app(LeituraMatriculaService::class)->estornar($leitura);
        }
    }
}
