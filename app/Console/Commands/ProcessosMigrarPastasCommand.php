<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ProcessosMigrarPastasCommand extends Command
{
    protected $signature = 'processos:migrar-pastas {--aplicar : Renomeia a estrutura existente, preservando os registros}';

    protected $description = 'Confere e migra os nomes de pastas do acervo sem recriar tabelas';

    public function handle(): int
    {
        foreach (['processo_gavetas', 'processo_pastas', 'processo_gaveta_itens', 'processo_pasta_itens', 'processo_colagens'] as $tabela) {
            $this->line($tabela.': '.(Schema::hasTable($tabela) ? DB::table($tabela)->count().' registros' : 'ausente'));
        }

        if (! $this->option('aplicar')) {
            $this->info('Prévia somente. Use --aplicar para renomear tabelas, colunas, índices e constraints em transação.');

            return self::SUCCESS;
        }

        $migration = require database_path('migrations/2026_07_31_000003_create_processos_tables.php');
        $migration->migrarNomesPastasProcessos();
        $this->info('Estrutura de pastas migrada; registros e vínculos preservados.');

        return self::SUCCESS;
    }
}
