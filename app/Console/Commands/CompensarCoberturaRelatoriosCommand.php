<?php

namespace App\Console\Commands;

use App\Models\RelatorioPedido;
use App\Services\Relatorios\CoberturaRelatorio;
use Illuminate\Console\Command;

class CompensarCoberturaRelatoriosCommand extends Command
{
    protected $signature = 'relatorios:compensar-cobertura';

    protected $description = 'Concilia compensações de cobertura com resultados e custos locais';

    public function handle(CoberturaRelatorio $cobertura): int
    {
        RelatorioPedido::where('status', RelatorioPedido::STATUS_PRONTO)
            ->whereNotNull('composicao->cobertura_prometida')
            ->whereNull('composicao->compensacao_cobertura->concluida_em')
            ->whereNull('estornado_em')
            ->eachById(fn ($pedido) => $cobertura->compensar($pedido));

        return self::SUCCESS;
    }
}
