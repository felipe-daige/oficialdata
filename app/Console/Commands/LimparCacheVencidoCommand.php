<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * O store `database` só remove uma entrada vencida quando alguém lê aquela mesma chave, e o Laravel
 * não traz poda para ele (`cache:prune-stale-tags` é só Redis). Chave lida uma vez nunca sai — e a
 * tabela `cache` mora no banco que o backup diário copia inteiro.
 */
class LimparCacheVencidoCommand extends Command
{
    protected $signature = 'cache:limpar-vencidas';

    protected $description = 'Apaga do store database as entradas de cache já vencidas';

    public function handle(): int
    {
        $tabela = (string) config('cache.stores.database.table', 'cache');
        $conexao = config('cache.stores.database.connection');
        $apagadas = DB::connection($conexao)->table($tabela)->where('expiration', '<', time())->delete();

        $this->info("{$apagadas} entradas vencidas apagadas de `{$tabela}`.");

        return self::SUCCESS;
    }
}
