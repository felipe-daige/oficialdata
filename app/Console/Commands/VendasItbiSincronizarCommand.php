<?php

namespace App\Console\Commands;

use App\Services\VendasItbi\SincronizacaoVendasItbi;
use Illuminate\Console\Command;

/** Carga das vendas de apartamentos do ITBI no banco `rfb`. Docs: docs/produtos/quanto-vale.md */
class VendasItbiSincronizarCommand extends Command
{
    protected $signature = 'vendas-itbi:sync
        {cidade?* : sao_paulo, belo_horizonte, porto_alegre (padrão: todas)}
        {--forcar : recarrega mesmo com os arquivos iguais aos publicados}';

    protected $description = 'Baixa e publica as vendas de apartamentos do ITBI no banco rfb';

    public function handle(SincronizacaoVendasItbi $sincronizacao): int
    {
        $falhou = false;
        foreach ((array) $this->argument('cidade') ?: array_keys((array) config('vendas_itbi.cidades')) as $cidade) {
            try {
                $r = $sincronizacao->executar($cidade, (bool) $this->option('forcar'));
                $this->info(isset($r['sem_mudanca']) ? "{$cidade}: sem mudança (até {$r['versao']})."
                    : sprintf('%s: %s vendas, até %s, %s s.', $cidade, number_format($r['linhas'], 0, ',', '.'), $r['versao'], $r['segundos']));
            } catch (\Throwable $e) {
                report($e);
                $this->error("{$cidade}: ".$e->getMessage());
                $falhou = true;
            }
        }

        return $falhou ? self::FAILURE : self::SUCCESS;
    }
}
