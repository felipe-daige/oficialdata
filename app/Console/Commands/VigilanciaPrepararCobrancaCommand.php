<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Prévia e delta aditivo da migration existente; contratos anteriores conservam seu modo. */
class VigilanciaPrepararCobrancaCommand extends Command
{
    protected $signature = 'vigilancia:preparar-cobranca {--aplicar : adiciona somente a coluna de modo de cobrança}';

    protected $description = 'Prepara cobrança por verificação para novas vigilâncias sem remarcar contratos existentes';

    public function handle(): int
    {
        $this->line('Banco efetivo: '.DB::connection()->getDatabaseName());
        $existe = Schema::hasColumn('vigilancias_parte', 'cobranca_por_verificacao');
        $this->line('vigilancias_parte.cobranca_por_verificacao: '.($existe ? 'existente' : 'adicionar boolean default false'));
        $this->line('Contratos existentes permanecem mensais. Nenhum preço, saldo ou gate TJSP é alterado.');
        if (! $this->option('aplicar') || $existe) {
            return self::SUCCESS;
        }
        DB::transaction(function () {
            if (DB::connection()->getDriverName() === 'pgsql') {
                DB::statement("SET LOCAL lock_timeout = '2s'");
                DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['schema:vigilancia-cobranca']);
            }
            $migration = require database_path('migrations/2026_07_31_000003_create_processos_tables.php');
            $migration->prepararCobrancaVigilanciaPorVerificacao();
        });
        $this->info('Coluna instalada; contratos existentes preservados.');

        return self::SUCCESS;
    }
}
