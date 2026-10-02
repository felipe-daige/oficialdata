<?php

namespace App\Console\Commands;

use App\Services\Correcao\CatalogoIndices;
use App\Services\Correcao\RepositorioIndices;
use Illuminate\Console\Command;

/**
 * Refresh diário das séries de correção (IPCA, IGP-M, SELIC, TR...). Sem ele o banco de índices só
 * andava quando alguém abria um cálculo daquele índice — ver `RepositorioIndices::atualizar()`.
 * Mês ainda não publicado pela origem (IPCA de setembro sai do IBGE por volta do dia 10 de outubro)
 * continua faltando: o refresh traz o que existe, não adianta calendário.
 */
class AtualizarIndicesCommand extends Command
{
    protected $signature = 'indices:atualizar {indice?* : Slugs do CatalogoIndices (padrão: todos)}';

    protected $description = 'Busca nas fontes oficiais os índices de correção e atualiza o banco';

    public function handle(RepositorioIndices $repo): int
    {
        $indices = $this->argument('indice') ?: array_keys(CatalogoIndices::todos());
        $falhas = 0;

        foreach ($indices as $indice) {
            try {
                $this->line("{$indice}: ".$repo->atualizar($indice)->format('m/Y'));
            } catch (\Throwable $e) {
                $falhas++;
                report($e);
                $this->warn("{$indice}: FALHOU ({$e->getMessage()})");
            }
        }

        return $falhas === 0 ? self::SUCCESS : self::FAILURE;
    }
}
