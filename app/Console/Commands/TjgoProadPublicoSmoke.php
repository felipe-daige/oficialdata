<?php

namespace App\Console\Commands;

use App\Services\Consultas\Tjgo\ProadPublicoTjgoTransporte;
use Illuminate\Console\Command;

final class TjgoProadPublicoSmoke extends Command
{
    protected $signature = 'tjgo:proad-publico-smoke {numero : Número administrativo de 15 dígitos}';

    protected $description = 'Confere metadados públicos PROAD TJGO, sem código, inteiro teor ou cobrança.';

    public function handle(ProadPublicoTjgoTransporte $transporte): int
    {
        try {
            $r = $transporte->consultar((string) $this->argument('numero'));
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->line(json_encode(['status' => $r['status'], 'numero_proad' => $r['numero_proad'],
            'andamentos' => count($r['andamentos']),
            'documentos_metadados' => array_sum(array_map(fn ($a) => count($a['documentos']), $r['andamentos'])),
            'situacao_publicada' => $r['situacao_publicada'] ?? null, 'originais_obtidos' => false,
            'custo_provedor' => $r['custo_provedor'], 'http' => $r['evidencia']['http'] ?? null], JSON_UNESCAPED_UNICODE));

        return $r['status'] === 'confirmado' ? self::SUCCESS : self::FAILURE;
    }
}
