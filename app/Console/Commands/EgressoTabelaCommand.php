<?php

namespace App\Console\Commands;

use App\Support\Egresso\Egresso;
use Illuminate\Console\Command;

class EgressoTabelaCommand extends Command
{
    protected $signature = 'egresso:tabela {--json : ponto → efetiva, todos os pontos} {--markdown : o bloco da §1.1}';

    protected $description = 'Por qual saída cada ponto de egresso fala hoje (declarada, efetiva e quem decidiu)';

    public function handle(): int
    {
        $tabela = Egresso::tabela();

        foreach (array_keys(Egresso::sobreposicoes()) as $chave) {
            $casa = $chave === '*' || str_starts_with($chave, '@') || isset($tabela[$chave]);
            if (! $casa) {
                $this->warn("EGRESSO_SOBREPOR: `{$chave}` não casa com ponto nenhum");
            }
        }

        if ($this->option('json')) {
            $this->line(json_encode(array_map(fn ($l) => $l['efetiva'], $tabela), JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        if ($this->option('markdown')) {
            $this->line(self::markdown($tabela));

            return self::SUCCESS;
        }

        $naoDiretos = array_filter($tabela, fn ($l) => $l['efetiva'] !== 'direto' || $l['declarada'] !== 'direto');
        $this->table(['ponto', 'grupo', 'declarada', 'efetiva', 'origem', 'onde'],
            array_map(fn ($p, $l) => [$p, ...array_values($l)], array_keys($naoDiretos), $naoDiretos));
        $this->line(count($tabela) - count($naoDiretos).' pontos saem direto.');

        return self::SUCCESS;
    }

    /** Linhas agrupadas por saída efetiva — é o que a §1.1 mostra entre os marcadores. */
    public static function markdown(array $tabela): string
    {
        $por = [];
        foreach ($tabela as $ponto => $l) {
            if ($l['efetiva'] !== 'direto') {
                $por[$l['efetiva']][] = '`'.$ponto.'`'.($l['onde'] === 'compose' ? ' (compose)' : '');
            }
        }
        ksort($por);

        $linhas = ['| Saída efetiva | Pontos |', '|---|---|'];
        foreach ($por as $saida => $pontos) {
            $linhas[] = "| **{$saida}** | ".implode(' · ', $pontos).' |';
        }
        $linhas[] = '| **direto** | todo o resto |';

        return implode("\n", $linhas);
    }
}
