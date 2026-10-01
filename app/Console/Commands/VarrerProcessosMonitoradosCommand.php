<?php

namespace App\Console\Commands;

use App\Jobs\VarrerLoteMonitoradoJob;
use App\Models\Processo;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Monitoramento\TribunalRouter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Seleciona os processos monitorados vencidos e DESPACHA a varredura por origem (fila de 2026-10-01).
 *
 * Até 2026-10-01 este comando varria síncrono, dentro do scheduler, 200 por tick: um TRT lento
 * segurava o e-SAJ inteiro atrás dele e o dia vencia todo no mesmo minuto. Agora ele só escolhe e
 * agrupa; quem cobra e consulta é o `VarrerLoteMonitoradoJob`, um por origem (`provider:tribunal`),
 * na fila `monitoramento`. O agrupamento por parte (`Processo::chaveDeVarredura`) segue inteiro
 * dentro de um job — é a alavanca de margem.
 *
 * ⚠️ **Cobrança e varredura continuam a MESMA lista, no mesmo instante** (regra de 2026-08-18): o
 * job cobra cada processo imediatamente antes de consultá-lo. Não há débito sem chamada.
 *
 * Ordem: prazo aberto primeiro (movimentação com `prazo_inicio_em` nos últimos 15 dias), depois o
 * mais atrasado. Cada rodada registra o atraso da fila em `Cache monitoramento:fila:ultima` e no
 * log `monitoramento.fila`.
 *
 * Spec: docs/produtos/monitoramento-processos/fila-varredura.md
 */
class VarrerProcessosMonitoradosCommand extends Command
{
    protected $signature = 'monitoramento:varrer-processos
        {--limite=2000 : teto de processos selecionados por execução}
        {--dry-run : mostra o que faria, sem despachar nem cobrar}';

    protected $description = 'Despacha a varredura dos processos monitorados vencidos, por origem';

    /** Grupos de varredura (chamadas) por job — um job curto não prende worker de certidão. */
    private const GRUPOS_POR_JOB = 20;

    /** Janela em que um prazo detectado ainda conta como "aberto" para furar a fila. */
    private const PRAZO_ABERTO_DIAS = 15;

    /** p95 do atraso que vira alerta no log. */
    private const ATRASO_ALERTA_MIN = 120;

    public function handle(TribunalRouter $router): int
    {
        $vencidos = $this->vencidos();

        if ($this->option('dry-run')) {
            $this->mostrarDryRun($vencidos);

            return self::SUCCESS;
        }

        // Fora quem já está na fila: a marca é do job, e cai no fim dele (ou no `failed()`).
        $marcas = Cache::many($vencidos->map(fn (Processo $p) => VarrerLoteMonitoradoJob::MARCA.$p->id)->all());
        $aDespachar = $vencidos->reject(fn (Processo $p) => ($marcas[VarrerLoteMonitoradoJob::MARCA.$p->id] ?? null) !== null)->values();

        if ($vencidos->isEmpty()) {
            $this->info('Nenhum processo vencido.');
        }

        $jobs = 0;

        foreach ($aDespachar->groupBy(fn (Processo $p) => $this->origemDe($router, $p)) as $origem => $daOrigem) {
            foreach ($daOrigem->groupBy(fn (Processo $p) => $p->chaveDeVarredura())->chunk(self::GRUPOS_POR_JOB) as $lote) {
                $ids = $lote->flatten(1)->map(fn (Processo $p) => $p->id)->values()->all();

                Cache::putMany(
                    array_fill_keys(array_map(fn ($id) => VarrerLoteMonitoradoJob::MARCA.$id, $ids), true),
                    VarrerLoteMonitoradoJob::MARCA_TTL_SEGUNDOS,
                );

                VarrerLoteMonitoradoJob::dispatch((string) $origem, $ids);
                $jobs++;
            }
        }

        $this->registrarMetricas($vencidos, $aDespachar->count(), $jobs);

        if ($vencidos->isNotEmpty()) {
            $this->info(sprintf('%d vencidos → %d despachados em %d jobs.', $vencidos->count(), $aDespachar->count(), $jobs));
        }

        return self::SUCCESS;
    }

    /** `provider:tribunal` — a unidade de concorrência da fila. */
    private function origemDe(TribunalRouter $router, Processo $processo): string
    {
        $fonte = $router->resolver($processo->numero_cnj, $processo->grau);
        $tribunal = $processo->tribunal ?? Processo::tribunalDoNumero($processo->numero_cnj) ?? '?';

        return ($fonte instanceof Fonte ? $fonte->provider() : 'sem-fonte').':'.$tribunal;
    }

    /** @param  \Illuminate\Support\Collection<int, Processo>  $vencidos */
    private function registrarMetricas($vencidos, int $despachados, int $jobs): void
    {
        $atrasos = $vencidos
            ->map(fn (Processo $p) => max(0, (int) round($p->proxima_varredura_em->diffInMinutes(now(), true))))
            ->sort()
            ->values();

        $percentil = fn (float $q) => $atrasos->isEmpty() ? 0 : $atrasos[(int) min($atrasos->count() - 1, floor($q * ($atrasos->count() - 1)))];

        $metricas = [
            'em' => now()->toIso8601String(),
            'vencidos' => $vencidos->count(),
            'despachados' => $despachados,
            'jobs' => $jobs,
            'atraso_p50_min' => $percentil(0.5),
            'atraso_p95_min' => $percentil(0.95),
            'atraso_max_min' => $atrasos->last() ?? 0,
        ];

        Cache::put('monitoramento:fila:ultima', $metricas, now()->addDay());

        if ($vencidos->isNotEmpty()) {
            Log::info('monitoramento.fila', $metricas);
        }

        if ($metricas['atraso_p95_min'] > self::ATRASO_ALERTA_MIN) {
            Log::warning('monitoramento.fila atrasada', $metricas);
        }
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Processo> */
    private function vencidos()
    {
        return Processo::query()
            ->where('monitorado', true)
            ->whereNotNull('proxima_varredura_em')
            ->where('proxima_varredura_em', '<=', now())
            // Pausa por COBERTURA e por SALDO são as duas repescáveis: a primeira é reavaliada
            // sem chamar o provider (gate da fonte), a segunda pela própria cobrança, que tenta
            // debitar e re-pausa se ainda faltar. Ambas já vêm com `proxima_varredura_em` em D+1,
            // então repescar aqui é uma tentativa por dia, não um laço. `migrado` NÃO entra:
            // o destino não é lido por nós (`MigracaoDeSistema`).
            //
            // O closure não é estilo: `orWhereNull` solto aqui vazaria do grupo e o OR passaria a
            // valer contra a query INTEIRA.
            ->where(fn ($q) => $q->whereNull('monitoramento_pausado_motivo')
                ->orWhereIn('monitoramento_pausado_motivo', ['cobertura', 'saldo']))
            // Prazo aberto fura a fila; depois, o mais atrasado. Data calculada no PHP — nunca
            // `CURRENT_DATE` do banco, que está em São Paulo (CLAUDE.md §timezone).
            ->orderByRaw(
                'CASE WHEN EXISTS (SELECT 1 FROM processo_movimentacoes m WHERE m.processo_id = processos.id AND m.prazo_inicio_em >= ?) THEN 0 ELSE 1 END',
                [now()->subDays(self::PRAZO_ABERTO_DIAS)->toDateString()],
            )
            ->orderBy('proxima_varredura_em')
            ->orderBy('id')
            ->with(['participante', 'cliente'])
            ->limit((int) $this->option('limite'))
            ->get();
    }

    /** @param  \Illuminate\Support\Collection<int, Processo>  $vencidos */
    private function mostrarDryRun($vencidos): void
    {
        if ($vencidos->isEmpty()) {
            $this->info('Nenhum processo vencido.');

            return;
        }

        $this->table(
            ['processo', 'tribunal', 'freq', 'venceu em'],
            $vencidos->map(fn (Processo $p) => [
                $p->numero_formatado, $p->tribunal, $p->frequencia_dias.'d',
                $p->proxima_varredura_em?->format('d/m H:i'),
            ])->all(),
        );
    }
}
