<?php

namespace App\Console\Commands;

use App\Models\RelatorioPedido;
use App\Services\Relatorios\VigiaImovel;
use Illuminate\Console\Command;

/**
 * Ferramenta do suporte para o Vigia até a escritura: encerrar antes da véspera (entrega o relatório do
 * que houve e devolve a matrícula da véspera) ou mudar a data da escritura (até 60 dias do início).
 */
class AjustarVigiaCommand extends Command
{
    protected $signature = 'relatorios:vigia {pedido : id do relatório} {--cancelar : encerra antes da véspera} {--escritura= : nova data da escritura, AAAA-MM-DD}';

    protected $description = 'Suporte: encerra o Vigia até a escritura ou muda a data da escritura';

    public function handle(VigiaImovel $vigia): int
    {
        $pedido = RelatorioPedido::find((int) $this->argument('pedido'));
        if ($pedido === null || data_get($pedido->composicao, 'opcoes.modo') !== 'vigia') {
            $this->error('Pedido do vigia não encontrado.');

            return self::FAILURE;
        }
        try {
            if ($this->option('cancelar')) {
                $vigia->encerrar($pedido);
                $this->info("vigia #{$pedido->id}: encerrado e relatório final gerado.");
            } elseif (filled($this->option('escritura'))) {
                $vigia->reprogramar($pedido, (string) $this->option('escritura'));
                $this->info("vigia #{$pedido->id}: escritura em ".$this->option('escritura').'.');
            } else {
                $this->error('Use --cancelar ou --escritura=AAAA-MM-DD.');

                return self::FAILURE;
            }
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
