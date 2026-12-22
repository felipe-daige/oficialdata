<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TjmtEstruturaMonitoramentoCommand extends Command
{
    protected $signature = 'tjmt:estrutura-monitoramento {--aplicar : Adiciona somente os dois checkpoints nullable}';

    protected $description = 'Prepara a retomada das coletas TJMT sem consultar tribunais ou enviar avisos';

    public function handle(): int
    {
        $this->line('Banco efetivo: '.DB::connection()->getDatabaseName());
        $colunas = ['oabs_monitoradas' => 'carteira_tjmt', 'vigilancias_parte' => 'tjmt_coleta'];
        foreach ($colunas as $tabela => $coluna) {
            $this->line($tabela.'.'.$coluna.': '.(Schema::hasColumn($tabela, $coluna) ? 'existente' : 'adicionar JSON nullable'));
        }
        if ($this->option('aplicar')) {
            DB::transaction(function () use ($colunas) {
                DB::statement("SET LOCAL lock_timeout = '2s'");
                foreach ($colunas as $tabela => $coluna) {
                    if (! Schema::hasColumn($tabela, $coluna)) {
                        Schema::table($tabela, fn (Blueprint $table) => $table->jsonb($coluna)->nullable());
                    }
                }
            });
            $this->info('Checkpoints preparados.');
        }

        return self::SUCCESS;
    }
}
