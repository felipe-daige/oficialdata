<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Completa bases anteriores à colaboração ou ao chat sem reexecutar a migration de usuários. */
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
                if (! Schema::hasColumn('colaboracao_assuntos', 'chat_chave')) {
                    Schema::table('colaboracao_assuntos', $migration->colunasDoChat(...));
                }
            });
        });
        $this->info('Tarefas, conversas e avisos prontos. Dados existentes preservados.');

        return self::SUCCESS;
    }
}
