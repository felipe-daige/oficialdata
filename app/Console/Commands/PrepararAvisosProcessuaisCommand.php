<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class PrepararAvisosProcessuaisCommand extends Command
{
    protected $signature = 'processos:preparar-avisos {--aplicar : instala delta aditivo, sem ativar destinatários}';

    protected $description = 'Mostra ou instala tabelas de avisos processuais personalizados';

    public function handle(): int
    {
        $tabelas = ['processo_aviso_preferencias', 'processo_aviso_regras', 'processo_aviso_eventos', 'processo_aviso_entregas'];
        foreach ($tabelas as $tabela) {
            $this->line($tabela.': '.(Schema::hasTable($tabela) ? 'presente' : 'adicionar'));
        }
        if (Schema::hasTable('processo_aviso_preferencias')) {
            $this->line('destinatários ativos: '.\App\Models\ProcessoAvisoPreferencia::where('ativo', true)->count());
        }
        if (! $this->option('aplicar')) {
            return self::SUCCESS;
        }
        $migration = require database_path('migrations/2026_07_31_000003_create_processos_tables.php');
        $migration->prepararAvisosPersonalizados();
        $this->info('Delta instalado; nenhuma preferência foi ativada.');

        return self::SUCCESS;
    }
}
