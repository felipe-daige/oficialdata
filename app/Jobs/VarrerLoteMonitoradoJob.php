<?php

namespace App\Jobs;

use App\Models\Processo;
use App\Services\Monitoramento\CobrancaMonitoramento;
use App\Services\Monitoramento\VarreduraProcessos;
use App\Services\Provedores\RegistroCustoProvedor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Um lote da varredura de processos monitorados, de UMA origem (fila de 2026-10-01).
 *
 * O `monitoramento:varrer-processos` deixou de varrer dentro do scheduler: ele seleciona os
 * vencidos e despacha um job destes por origem (`provider:tribunal`). Origens diferentes andam em
 * paralelo nos workers; a mesma origem, uma de cada vez (`WithoutOverlapping`) — é a concorrência
 * que degrada portal público (ver `EsajProvider::comPortalExclusivo`).
 *
 * 🔴 A cobrança acontece AQUI, imediatamente antes da consulta, e não no despacho: a reserva de
 * 15 min da `CobrancaMonitoramento` não sobreviveria à espera na fila. O que impede o despacho
 * duplo é a marca `monitoramento:despachado:{id}`, apagada no fim — e no `failed()`, para o
 * processo voltar no tick seguinte.
 *
 * Spec: docs/produtos/monitoramento-processos/fila-varredura.md
 */
class VarrerLoteMonitoradoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const MARCA = 'monitoramento:despachado:';

    /** Quanto a marca de despacho segura o processo fora da seleção. */
    public const MARCA_TTL_SEGUNDOS = 3 * 3600;

    /** Esperar a vez da origem conta como tentativa; o teto real é `retryUntil()`. */
    public int $tries = 0;

    public int $timeout = 900;

    /** @param  list<int>  $processoIds */
    public function __construct(public string $origem, public array $processoIds)
    {
        $this->onQueue('monitoramento');
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('monitoramento:origem:'.$this->origem))
                ->releaseAfter(30)
                ->expireAfter($this->timeout + 60),
        ];
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addSeconds(self::MARCA_TTL_SEGUNDOS);
    }

    public function handle(VarreduraProcessos $varredura, CobrancaMonitoramento $cobranca, RegistroCustoProvedor $custo): void
    {
        $inicio = microtime(true);

        try {
            $processos = Processo::query()
                ->whereIn('id', $this->processoIds)
                ->with(['participante', 'cliente', 'user'])
                ->get();

            // Cobra cada um antes de consultar; só quem pagou entra na chamada. Quem não pagou
            // (saldo, cobertura, desligado no meio) já foi reagendado pela própria cobrança.
            $aptos = $processos
                ->filter(fn (Processo $p) => $cobranca->cobrarProcesso($p) === CobrancaMonitoramento::COBRADO)
                ->map(fn (Processo $p) => $p->fresh(['participante', 'cliente', 'user']))
                ->values();

            $resultado = ['chamadas' => 0, 'movimentacoes_novas' => 0];

            if ($aptos->isNotEmpty()) {
                // Origem no ledger de custo. `accountId` fica de fora: a varredura agrupa contas.
                $custo->contexto('monitoramento');

                try {
                    $resultado = $varredura->executar($aptos);
                } finally {
                    $custo->esquecerContexto();
                }
            }

            Log::info('monitoramento.fila.lote', [
                'origem' => $this->origem,
                'processos' => count($this->processoIds),
                'cobrados' => $aptos->count(),
                'chamadas' => $resultado['chamadas'],
                'movimentacoes_novas' => $resultado['movimentacoes_novas'],
                'segundos' => round(microtime(true) - $inicio, 1),
            ]);
        } finally {
            $this->soltarMarcas();
        }
    }

    public function failed(?\Throwable $e): void
    {
        $this->soltarMarcas();
    }

    private function soltarMarcas(): void
    {
        foreach ($this->processoIds as $id) {
            Cache::forget(self::MARCA.$id);
        }
    }
}
