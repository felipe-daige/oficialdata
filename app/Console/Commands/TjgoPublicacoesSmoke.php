<?php

namespace App\Console\Commands;

use App\Services\Consultas\Tjgo\PublicacoesTjgoTransporte;
use Illuminate\Console\Command;

final class TjgoPublicacoesSmoke extends Command
{
    protected $signature = 'tjgo:publicacoes-smoke {processo : CNJ completo} {--pagina=1}';

    protected $description = 'Confere publicações TJGO por GET gratuito, sem solver, saldo ou persistência.';

    public function handle(PublicacoesTjgoTransporte $transporte): int
    {
        try {
            $r = $transporte->consultar((string) $this->argument('processo'), (int) $this->option('pagina'));
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->line(json_encode(['status' => $r['status'], 'publicacoes' => count($r['publicacoes']),
            'pagina_atual' => $r['pagina_atual'], 'paginas' => $r['paginas'],
            'custo_provedor' => $r['custo_provedor'], 'originais_obtidos' => $r['originais_obtidos'] ?? false,
            'http' => $r['evidencia']['http'] ?? null], JSON_UNESCAPED_UNICODE));

        return $r['status'] === 'confirmado' ? self::SUCCESS : self::FAILURE;
    }
}
