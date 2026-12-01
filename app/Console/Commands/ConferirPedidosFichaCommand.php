<?php

namespace App\Console\Commands;

use App\Services\Ficha\PedidoFichaService;
use Illuminate\Console\Command;

class ConferirPedidosFichaCommand extends Command
{
    protected $signature = 'ficha:conferir-pedidos';

    protected $description = 'Ficha do Imóvel: retoma pedido pago que não abriu e avisa quando o relatório fica pronto ou falha';

    public function handle(PedidoFichaService $pedidos): int
    {
        $pedidos->conferir();

        return self::SUCCESS;
    }
}
