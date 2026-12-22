<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class VigilanciaPrepararCertidaoCommand extends Command
{
    protected $signature = 'vigilancia:preparar-certidao {--aplicar : Adiciona o estado JSONB da certidão}';

    protected $description = 'Inspeciona ou instala o delta aditivo da vigilância CEAT sem consultar origem';

    public function handle(): int
    {
        $existe = Schema::hasColumn('vigilancias_parte', 'certidao_estado');
        $this->line('Banco efetivo: '.DB::connection()->getDatabaseName());
        $this->line('vigilancias_parte.certidao_estado: '.($existe ? 'existente' : 'adicionar JSONB nullable'));
        if ($this->option('aplicar') && ! $existe) {
            DB::transaction(function () {
                if (DB::connection()->getDriverName() === 'pgsql') {
                    DB::statement("SET LOCAL lock_timeout = '2s'");
                    DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['schema:vigilancia-certidao']);
                }
                if (! Schema::hasColumn('vigilancias_parte', 'certidao_estado')) {
                    Schema::table('vigilancias_parte', fn (Blueprint $table) => $table->jsonb('certidao_estado')->nullable());
                }
            });
        }

        return self::SUCCESS;
    }
}
