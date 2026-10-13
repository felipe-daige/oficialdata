<?php

namespace App\Console\Commands;

use App\Services\Djen\TjbaMilitanciaCarteira;
use Illuminate\Console\Command;

class TjbaCarteiraOabCommand extends Command
{
    protected $signature = 'tjba:carteira-oab {oab : Número e UF da OAB} {--inicio=01/01/1900} {--fim=} {--json} {--progresso}';

    protected $description = 'Lista CNJs e períodos de atuação da OAB na Militância TJBA, incluindo arquivados disponíveis.';

    public function handle(TjbaMilitanciaCarteira $carteira): int
    {
        try {
            $r = $carteira->consultar((string) $this->argument('oab'), (string) $this->option('inicio'),
                (string) ($this->option('fim') ?: now('America/Sao_Paulo')->format('d/m/Y')),
                $this->option('progresso') ? fn ($p) => fwrite(STDERR, json_encode($p).PHP_EOL) : null);
            if (! $this->option('json')) {
                unset($r['processos']);
            }
            $this->line(json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('A origem não confirmou uma carteira integral no período. Nenhuma relação parcial foi aceita.');
            if (get_class($e) === \RuntimeException::class) {
                $this->error($e->getMessage());
            }

            return self::FAILURE;
        }
    }
}
