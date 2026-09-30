<?php

namespace App\Services\Djen;

use App\Support\Egresso\Egresso;
use App\Support\Oab;
use Illuminate\Support\Facades\Http;

/**
 * API Comunica (DJEN) por OAB. Contrato medido: docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md.
 * 🔴 `numeroOab` COM a UF na frente — superconjunto estrito do número puro (+9 numa OAB de MG).
 * ⚠️ `itensPorPagina=100` responde `500 muito ocupado`; 50 é o teto que responde.
 * ⏱ Pior caso de uma página: 3 × 60 s + respiro — tem de caber no PASSO do backfill, que roda
 * dentro dos 600 s do `--timeout` do worker (ver `BackfillOabDjenJob`).
 */
class DjenClient
{
    public const BASE = 'https://comunicaapi.pje.jus.br/api/v1/comunicacao';

    public const POR_PAGINA = 50;

    public function pagina(Oab $oab, int $pagina, ?string $inicio = null, ?string $fim = null): ?array
    {
        $q = array_filter([
            'numeroOab' => $oab->paraDjen(), 'ufOab' => $oab->uf, 'itensPorPagina' => self::POR_PAGINA, 'pagina' => $pagina,
            'dataDisponibilizacaoInicio' => $inicio, 'dataDisponibilizacaoFim' => $fim,
        ], fn ($v) => $v !== null);

        for ($tentativa = 1; $tentativa <= 3; $tentativa++) {
            try {
                $r = Egresso::para('djen')->aplicar(Http::timeout(60))->get(self::BASE, $q);
                if ($r->successful() && is_array($r->json('items'))) {
                    return ['count' => (int) $r->json('count'), 'items' => $r->json('items')];
                }
            } catch (\Throwable) {
                // transporte: tenta de novo
            }
            usleep((int) config('djen.pausa_ms', 5000) * $tentativa * 1000);
        }

        return null;
    }
}
