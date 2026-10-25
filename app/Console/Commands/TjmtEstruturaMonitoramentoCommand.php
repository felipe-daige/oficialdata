<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TjmtEstruturaMonitoramentoCommand extends Command
{
    protected $signature = 'tjmt:estrutura-monitoramento {--aplicar : Adiciona somente os dois checkpoints nullable}';

    protected $description = 'Prepara a retomada das coletas TJMT sem consultar tribunais ou enviar avisos';

    public function handle(): int
    {
        $this->line('Banco efetivo: '.DB::connection()->getDatabaseName());
        foreach (['oabs_monitoradas' => 'carteira_tjmt', 'vigilancias_parte' => 'tjmt_coleta'] as $tabela => $coluna) {
            $this->line($tabela.'.'.$coluna.': '.(Schema::hasColumn($tabela, $coluna) ? 'existente' : 'adicionar JSON nullable'));
        }
        if ($this->option('aplicar')) {
            DB::transaction(function () {
                DB::statement("SET LOCAL lock_timeout = '2s'");
                $migration = require database_path('migrations/2026_07_31_000003_create_processos_tables.php');
                $migration->prepararColetasTjmt();
            });
            $this->info('Checkpoints preparados.');
        }

        return self::SUCCESS;
    }
}
