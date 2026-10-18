<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Delta da migration existente; nunca executa migrate:fresh, limpeza de cache ou dados. */
class TjspEstruturaVigilanciaCommand extends Command
{
    protected $signature = 'tjsp:estrutura-vigilancia {--aplicar : instala somente o delta aditivo, após conferir a prévia}';

    protected $description = 'Inspeciona ou instala o estado persistido da descoberta TJSP sem ativar o motor ou enviar alertas';

    public function handle(): int
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->error('Delta preparado para PostgreSQL.');

            return self::FAILURE;
        }
        $this->line('Banco efetivo: '.DB::selectOne('select current_database() as nome')->nome);
        $colunas = ['inicio_vigilancia_em', 'tjsp_ultima_tentativa_em', 'tjsp_ultima_valida_em', 'tjsp_ultima_completa_em'];
        $tabelas = ['vigilancia_execucoes', 'processo_documentos', 'vigilancia_descobertas', 'eproc_distribuicao_coletas'];
        foreach ($colunas as $coluna) {
            $this->line('vigilancias_parte.'.$coluna.': '.(Schema::hasColumn('vigilancias_parte', $coluna) ? 'existente' : 'adicionar timestamp nullable'));
        }
        foreach ($tabelas as $tabela) {
            $this->line($tabela.': '.(Schema::hasTable($tabela) ? 'existente' : 'criar conforme migration 2026_07_31_000003'));
        }
        $this->line('Nenhuma coluna existente é reescrita; nenhum dado é removido. Gates e fontes comerciais preservados.');
        if (! $this->option('aplicar')) {
            return self::SUCCESS;
        }
        DB::transaction(function () {
            DB::statement("SET LOCAL lock_timeout = '2s'");
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['schema:descoberta-tjsp']);
            $migration = require database_path('migrations/2026_07_31_000003_create_processos_tables.php');
            $migration->prepararDescobertaTjsp();
        });
        $this->info('Delta aplicado; motor e envio continuam dependendo dos gates próprios.');

        return self::SUCCESS;
    }
}
