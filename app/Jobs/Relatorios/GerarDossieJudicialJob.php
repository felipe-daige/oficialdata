<?php

namespace App\Jobs\Relatorios;

use App\Models\RelatorioPedido;
use App\Services\Relatorios\AlvoRelatorio;
use App\Services\Relatorios\DossieJudicial;
use App\Services\Relatorios\LoteRelatorio;
use App\Services\Relatorios\MontarDossieJudicial;
use App\Services\Relatorios\RelatorioPedidoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class GerarDossieJudicialJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(public int $pedidoId) {}

    public function handle(LoteRelatorio $lotes, AlvoRelatorio $alvos, MontarDossieJudicial $montagem): void
    {
        $lock = Cache::lock('dossie-judicial-job:'.$this->pedidoId, 330);
        if (! $lock->get()) {
            $this->release(15);

            return;
        }
        try {
            $pedido = RelatorioPedido::find($this->pedidoId);
            if (! $pedido || ! DossieJudicial::ehJudicial($pedido) || ! $pedido->aberto()) {
                return;
            }
            // Contrato congelado do orçamento. Certidão negativa jamais decide se a busca roda.
            foreach (['certidoes' => RelatorioPedido::ETAPA_PRINCIPAL, 'processos' => RelatorioPedido::ETAPA_PROCESSOS] as $tipo => $etapa) {
                $plano = array_filter(data_get($pedido->composicao, 'judicial.lotes', []), fn ($k) => str_starts_with($k, $tipo.':'), ARRAY_FILTER_USE_KEY);
                if ($plano === []) {
                    continue;
                }
                if ($pedido->lotesDa($etapa) === []) {
                    DB::transaction(function () use ($pedido, $plano, $lotes, $alvos, $etapa) {
                        $pedido->update(['status' => RelatorioPedido::STATUS_PROCESSANDO, 'etapa' => $etapa, 'etapa_iniciada_em' => now()]);
                        foreach ($plano as $grupo => $fontes) {
                            $uf = explode(':', $grupo)[1];
                            $lotes->abrir($pedido, $alvos->montar($pedido, $uf === 'BR' ? $pedido->ufs[0] : $uf), $fontes, $etapa);
                        }
                    });
                    // As duas etapas são abertas independentemente, inclusive com emissão pendente.
                }
            }
            $pedido->refresh();
            if (! $lotes->fechados($pedido->todosLotes())) {
                self::dispatch($pedido->id)->delay(now()->addSeconds(max(15, (int) config('relatorios.espera_segundos', 15))));

                return;
            }
            $pedido->update(['etapa' => RelatorioPedido::ETAPA_MONTAGEM, 'etapa_iniciada_em' => now()]);
            $montagem->gerar($pedido);
        } finally {
            $lock->release();
        }
    }

    public function failed(\Throwable $e): void
    {
        DB::transaction(function () {
            $pedido = RelatorioPedido::whereKey($this->pedidoId)->lockForUpdate()->first();
            if ($pedido && DossieJudicial::ehJudicial($pedido) && $pedido->aberto()) {
                app(RelatorioPedidoService::class)->estornarTotal($pedido, 'Falha na montagem do dossiê judicial');
                $pedido->update(['status' => RelatorioPedido::STATUS_FALHOU, 'erro' => 'Não foi possível montar o dossiê. O valor foi devolvido ao saldo.', 'concluido_em' => now()]);
            }
        });
    }
}
