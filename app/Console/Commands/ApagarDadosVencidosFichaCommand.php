<?php

namespace App\Console\Commands;

use App\Services\Ficha\PedidoFichaService;
use Illuminate\Console\Command;

class ApagarDadosVencidosFichaCommand extends Command
{
    protected $signature = 'ficha:apagar-dados-vencidos';

    protected $description = 'Ficha do Imóvel: apaga os dados do vendedor dos pedidos com mais de 6 meses';

    public function handle(PedidoFichaService $pedidos): int
    {
        $this->info($pedidos->apagarDadosVencidos().' pedido(s) com os dados do vendedor apagados.');

        return self::SUCCESS;
    }
}
