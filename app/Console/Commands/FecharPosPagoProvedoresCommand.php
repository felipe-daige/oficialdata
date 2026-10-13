<?php

namespace App\Console\Commands;

use App\Services\Provedores\PosPagoProvedorService;
use Illuminate\Console\Command;

/**
 * Fechamento mensal de provedor PÓS-PAGO (Sollos): no dia de fechamento (padrão dia 1), avisa os
 * admins do valor do mês que acabou. Roda todo dia e é idempotente por competência — se a Sollos
 * estiver fora no dia 1, o aviso sai no dia seguinte, uma vez só.
 */
class FecharPosPagoProvedoresCommand extends Command
{
    protected $signature = 'provedores:fechar-pos-pago
                            {--forcar : reenvia mesmo que a competência já tenha sido avisada}';

    protected $description = 'Avisa os admins do valor a pagar do mês fechado dos provedores pós-pagos (Sollos)';

    public function handle(PosPagoProvedorService $posPago): int
    {
        foreach ($posPago->situacoes(lerOrigem: true) as $s) {
            $mes = $s['anterior'];
            $this->line(sprintf('· %s · %s: R$ %s (%s)%s', $s['rotulo'], $mes['rotulo'],
                number_format($mes['origem_total'] ?? $mes['ledger_total'], 2, ',', '.'), $mes['estado'],
                $mes['origem_total'] === null ? ' — origem não respondeu, valor do nosso registro' : ''));
        }

        $avisados = $posPago->avisarFechamento((bool) $this->option('forcar'));
        $this->info($avisados > 0 ? "{$avisados} aviso(s) enviado(s)." : 'Nenhum aviso a enviar.');

        return self::SUCCESS;
    }
}
