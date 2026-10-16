<?php

namespace App\Console\Commands;

use App\Support\Monitoramento\AvisosRenovacao;
use Illuminate\Console\Command;

/**
 * Aviso ANTES da renovação de certidões: grava as renovações previstas nos próximos 3 dias e o
 * saldo (ou teto) que não as cobre. Roda às 17:50 SP, antes do `monitoramento:digest` das 18h,
 * que é o único canal desses avisos.
 *
 * Spec: docs/produtos/consulta-cnpj/monitoramento-continuo/renovacao-avisos.md
 */
class AvisarRenovacoesPrevistasCommand extends Command
{
    protected $signature = 'monitoramento:renovacoes-previstas
        {--user= : só as renovações deste usuário}
        {--dias=3 : janela em dias corridos}';

    protected $description = 'Avisa no resumo diário as renovações de certidão previstas e a falta de saldo para elas';

    public function handle(AvisosRenovacao $avisos): int
    {
        $feito = $avisos->avisarPrevistas(
            $this->option('user') ? (int) $this->option('user') : null,
            max(1, (int) $this->option('dias')),
        );

        $this->info("Renovações previstas: {$feito['previstas']}; usuários sem saldo ou teto para elas: {$feito['bloqueios']}.");

        return self::SUCCESS;
    }
}
