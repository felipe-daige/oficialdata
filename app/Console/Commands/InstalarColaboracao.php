<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Instala somente as tabelas novas; o projeto mantém a migration inicial como schema canônico. */
class InstalarColaboracao extends Command
{
    protected $signature = 'colaboracao:instalar';

    protected $description = 'Instala de forma aditiva e idempotente tarefas, conversas e avisos da equipe';

    public function handle(): int
    {
        if (! Schema::hasTable('accounts')) {
            $this->error('Instale primeiro a estrutura multiusuário com accounts:instalar.');

            return self::FAILURE;
        }
        Cache::lock('colaboracao:instalar', 60)->block(10, function () {
            DB::transaction(function () {
                $migration = require database_path('migrations/0001_01_01_000000_create_users_table.php');
                $migration->instalarColaboracao();
            });
        });
        $this->info('Tarefas, conversas e avisos prontos. Dados existentes preservados.');

        return self::SUCCESS;
    }
}
