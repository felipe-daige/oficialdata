<?php

namespace App\Console\Commands;

use App\Services\BasesLocais\PedidosCarga;
use Illuminate\Console\Command;

/**
 * Executa os pedidos de "atualizar agora" do painel `/app/admin/bases-locais`. Agendado a cada
 * minuto no scheduler (ver `routes/console.php`); sem pedido, sai em milissegundos.
 */
class BasesAtenderPedidosCommand extends Command
{
    protected $signature = 'bases:atender-pedidos';

    protected $description = 'Roda as cargas de bases locais pedidas pelo painel admin';

    public function handle(PedidosCarga $pedidos): int
    {
        foreach ($pedidos->atender() as $base) {
            $this->line("atendido: {$base}");
        }

        return self::SUCCESS;
    }
}
