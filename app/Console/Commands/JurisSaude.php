<?php

namespace App\Console\Commands;

use App\Services\Juris\JurisClient;
use App\Services\Juris\JurisIndisponivel;
use Illuminate\Console\Command;

class JurisSaude extends Command
{
    protected $signature = 'juris:saude';

    protected $description = 'Confere se o nó de jurisprudência responde (banco, pgvector, schema, partições)';

    public function handle(JurisClient $cliente): int
    {
        try {
            $saude = $cliente->saude();
        } catch (JurisIndisponivel $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line(json_encode($saude, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return ($saude['ok'] ?? false) ? self::SUCCESS : self::FAILURE;
    }
}
