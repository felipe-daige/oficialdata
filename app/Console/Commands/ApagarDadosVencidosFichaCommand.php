<?php

namespace App\Console\Commands;

use App\Services\Ficha\PedidoFichaService;
use App\Services\Ficha\PessoasFicha;
use Illuminate\Console\Command;

class ApagarDadosVencidosFichaCommand extends Command
{
    protected $signature = 'ficha:apagar-dados-vencidos';

    protected $description = 'Ficha do Imóvel: apaga os dados do vendedor dos pedidos com mais de 6 meses';

    public function handle(PedidoFichaService $pedidos, PessoasFicha $pessoas): int
    {
        $this->info($pedidos->apagarDadosVencidos().' pedido(s) com os dados do vendedor apagados.');
        // Página Pessoas: com plano, fica; sem plano, 6 meses do último pedido; o plano acabou, 6 meses dali.
        $this->info($pessoas->guardar().' pessoa(s) apagada(s) pela guarda.');

        return self::SUCCESS;
    }
}
