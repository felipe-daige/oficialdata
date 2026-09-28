<?php

namespace App\Console\Commands;

use App\Support\Egresso\ContadorBytes;
use Illuminate\Console\Command;

class EgressoConsumoCommand extends Command
{
    protected $signature = 'egresso:consumo {--dias=7}';

    protected $description = 'Bytes e requisições por saída paga × host de origem, nos últimos N dias (America/Sao_Paulo)';

    public function handle(): int
    {
        $soma = [];

        for ($i = 0; $i < max(1, (int) $this->option('dias')); $i++) {
            foreach (ContadorBytes::ler(now('America/Sao_Paulo')->subDays($i)->format('Y-m-d')) as $tipo => $hosts) {
                foreach ($hosts as $host => $l) {
                    $soma["{$tipo}|{$host}"]['bytes'] = ($soma["{$tipo}|{$host}"]['bytes'] ?? 0) + $l['bytes'];
                    $soma["{$tipo}|{$host}"]['req'] = ($soma["{$tipo}|{$host}"]['req'] ?? 0) + $l['requisicoes'];
                }
            }
        }

        uasort($soma, fn ($a, $b) => $b['bytes'] <=> $a['bytes']);

        $this->table(['saída', 'origem', 'requisições', 'MB'], array_map(
            fn ($par, $l) => [...explode('|', $par, 2), $l['req'], number_format($l['bytes'] / 1048576, 2, ',', '.')],
            array_keys($soma), $soma,
        ));

        return self::SUCCESS;
    }
}
