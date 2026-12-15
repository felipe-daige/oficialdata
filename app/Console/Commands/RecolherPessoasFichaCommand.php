<?php

namespace App\Console\Commands;

use App\Models\FichaPedido;
use App\Services\Ficha\PessoasFicha;
use Illuminate\Console\Command;

/**
 * Página Pessoas (15/12/2026): recolhe as pessoas dos pedidos que já existiam antes dela. Roda uma vez no deploy; os
 * pedidos novos são recolhidos no acompanhamento. Idempotente. Depois, aplica a guarda (prazos e vencidas).
 */
class RecolherPessoasFichaCommand extends Command
{
    protected $signature = 'ficha:pessoas-recolher';

    protected $description = 'Ficha do Imóvel: recolhe as pessoas dos pedidos já pagos para a página Pessoas';

    public function handle(PessoasFicha $pessoas): int
    {
        $pedidos = 0;
        FichaPedido::whereIn('status', [FichaPedido::EM_PRODUCAO, FichaPedido::PRONTO, FichaPedido::ATENCAO])
            ->chunkById(200, function ($lote) use ($pessoas, &$pedidos) {
                foreach ($lote as $p) {
                    if ($pessoas->recolher($p) > 0) {
                        $pedidos++;
                    }
                }
            });
        $this->info($pedidos.' pedido(s) com pessoas recolhidas.');
        $this->info($pessoas->guardar().' pessoa(s) apagada(s) pela guarda.');

        return self::SUCCESS;
    }
}
