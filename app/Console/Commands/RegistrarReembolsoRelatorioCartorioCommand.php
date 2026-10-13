<?php

namespace App\Console\Commands;

use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Relatorios\ReconciliacaoRelatorioImovel;
use Illuminate\Console\Command;

class RegistrarReembolsoRelatorioCartorioCommand extends Command
{
    protected $signature = 'relatorios:registrar-reembolso-cartorio {pedido} {admin} {valor} {comprovante}';

    protected $description = 'Registra reembolso REAL confirmado por administrador e devolve somente o valor comprovado';

    public function handle(ReconciliacaoRelatorioImovel $reconciliacao): int
    {
        $valor = (string) $this->argument('valor');
        if (! preg_match('/^\d+\.\d{2}$/D', $valor)) {
            $this->error('Informe reais com ponto e duas casas decimais, por exemplo 44.10.');

            return self::FAILURE;
        }
        $reconciliacao->registrarReembolso(RelatorioPedido::findOrFail($this->argument('pedido')),
            User::findOrFail($this->argument('admin')), (float) $valor, (string) $this->argument('comprovante'));
        $this->info('Comprovante e devolução registrados sem repetir o ato pago.');

        return self::SUCCESS;
    }
}
