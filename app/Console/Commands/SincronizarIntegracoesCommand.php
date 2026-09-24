<?php

namespace App\Console\Commands;

use App\Models\IntegracaoStatus;
use Database\Seeders\IntegracaoStatusSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Dá linha em `integracao_statuses` a toda fonte registrada. Sem ela a fonte é invisível ao
 * breaker: se a origem cai, continua à venda. Aqui não há passo de deploy — salvar o arquivo já
 * publica a fonte —, então o agendador faz o papel: roda o `IntegracaoStatusSeeder` a cada 5 min.
 * Nasceu em 2026-09-24, quando `tjgo_projudi_processos` foi achada sem linha.
 */
class SincronizarIntegracoesCommand extends Command
{
    protected $signature = 'integracoes:sincronizar';

    protected $description = 'Cria a linha de saúde das fontes registradas que ainda não têm (sem tocar no status do operador).';

    public function handle(): int
    {
        $antes = IntegracaoStatus::pluck('chave')->all();

        (new IntegracaoStatusSeeder)->run();

        $criadas = array_values(array_diff(IntegracaoStatus::pluck('chave')->all(), $antes));
        if ($criadas !== []) {
            Log::info('integracoes:sincronizar criou linha de saúde', ['chaves' => $criadas]);
        }
        $this->line('Linhas criadas: '.($criadas === [] ? 'nenhuma' : implode(', ', $criadas)));

        return self::SUCCESS;
    }
}
