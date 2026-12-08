<?php

namespace App\Console\Commands;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\RelatorioPedido;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Acorda os pedidos do Vigia até a escritura com algo a fazer: rodada vencida, rodada aberta
 * esperando os lotes, ou véspera chegada. Quem faz o trabalho é o `GerarRelatorioJob`.
 */
class VigiarRelatoriosCommand extends Command
{
    protected $signature = 'relatorios:vigiar';

    protected $description = 'Acorda as rodadas, a véspera e o relatório final do Vigia até a escritura';

    public function handle(): int
    {
        $agora = CarbonImmutable::now();
        $acordados = 0;
        RelatorioPedido::where('status', RelatorioPedido::STATUS_VIGIANDO)->where('etapa', RelatorioPedido::ETAPA_VIGIA)
            ->eachById(function (RelatorioPedido $p) use ($agora, &$acordados) {
                $v = (array) data_get($p->composicao, 'vigia', []);
                $vence = fn (?string $quando) => filled($quando) && CarbonImmutable::parse($quando)->lte($agora);
                if (! empty($v['aberta']) || $vence($v['proxima_rodada'] ?? null) || $vence($v['vespera_em'] ?? null)) {
                    GerarRelatorioJob::dispatch($p->id);
                    $acordados++;
                }
            });
        $this->info("vigia: {$acordados} pedido(s) acordado(s)");

        return self::SUCCESS;
    }
}
