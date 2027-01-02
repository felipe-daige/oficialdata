<?php

namespace App\Jobs;

use App\Models\Processo;
use App\Services\Monitoramento\ConsultaUnicaProcesso;
use App\Services\Monitoramento\ProgressoVarredura;
use App\Services\Monitoramento\VarreduraProcessos;
use App\Services\SaldoService;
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

    public function __construct(public int $processoId, public ?float $preco = null) {}

    public function handle(VarreduraProcessos $varredura): void
    {
        $processo = Processo::withoutGlobalScopes()->with(['participante', 'cliente', 'user'])->find($this->processoId);

        try {
            if ($processo !== null) {
                $varredura->executar(collect([$processo]), $this->preco ?? null);
            }
        } finally {
            if ($processo !== null) {
                Cache::forget(ConsultaUnicaProcesso::chaveTrava($processo));
            }
        }
    }

    public function failed(): void
    {
        $processo = Processo::comArquivados()->find($this->processoId);
        if ($processo !== null) {
            $progresso = ProgressoVarredura::ler((int) $processo->user_id, (int) $processo->id);
            if (! ($progresso['concluido'] ?? false)) {
                // Sem desfecho, a varredura não chegou a devolver: quem pagou não pode ficar sem leitura e sem o valor.
                $preco = $this->preco ?? 0.0;
                if ($preco > 0) {
                    app(SaldoService::class)->add($processo->user, $preco, 'monitoramento_processo_refund',
                        "Estorno da verificação de {$processo->numero_formatado}: a consulta foi interrompida", $processo);
                }
                app(ProgressoVarredura::class)->falhar([$processo], 'A consulta foi interrompida.', $preco > 0);
            }
            Cache::forget(ConsultaUnicaProcesso::chaveTrava($processo));
        }
    }
}
