<?php

namespace App\Services\Monitoramento;

use App\Jobs\VarrerLoteMonitoradoJob;
use App\Models\Processo;
use App\Services\Consultas\Contracts\Fonte;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Despacha a varredura de processos monitorados por origem (`provider:tribunal`).
 *
 * Saiu do `monitoramento:varrer-processos` em 2026-10-21 para ser compartilhado com a confirmação
 * do lote colado, que cobra a primeira verificação no pedido e despacha com `prepago: true` — o
 * job então só lê, sem cobrar de novo. O agrupamento por parte (`chaveDeVarredura`) segue inteiro
 * dentro de um job: é a alavanca de margem da varredura.
 */
class DespachoVarredura
{
    /** Grupos de varredura (chamadas) por job — um job curto não prende worker de certidão. */
    public const GRUPOS_POR_JOB = 20;

    public function __construct(private TribunalRouter $router) {}

    /**
     * @param  Collection<int, Processo>  $processos
     * @return int quantos jobs saíram
     */
    public function despachar(Collection $processos, bool $prepago = false): int
    {
        $jobs = 0;

        foreach ($processos->groupBy(fn (Processo $p) => $this->origemDe($p)) as $origem => $daOrigem) {
            foreach ($daOrigem->groupBy(fn (Processo $p) => $p->chaveDeVarredura())->chunk(self::GRUPOS_POR_JOB) as $lote) {
                $ids = $lote->flatten(1)->map(fn (Processo $p) => $p->id)->values()->all();

                Cache::putMany(
                    array_fill_keys(array_map(fn ($id) => VarrerLoteMonitoradoJob::MARCA.$id, $ids), true),
                    VarrerLoteMonitoradoJob::MARCA_TTL_SEGUNDOS,
                );

                VarrerLoteMonitoradoJob::dispatch((string) $origem, $ids, $prepago);
                $jobs++;
            }
        }

        return $jobs;
    }

    /** `provider:tribunal` — a unidade de concorrência da fila. */
    public function origemDe(Processo $processo): string
    {
        $fonte = $this->router->resolver($processo->numero_cnj, $processo->grau);
        $tribunal = $processo->tribunal ?? Processo::tribunalDoNumero($processo->numero_cnj) ?? '?';

        return ($fonte instanceof Fonte ? $fonte->provider() : 'sem-fonte').':'.$tribunal;
    }
}
