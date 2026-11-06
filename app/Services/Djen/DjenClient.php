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

    /**
     * Busca por NÚMERO do processo — sem OAB, sem login, sem custo.
     *
     * Medido em 2026-11-05: `numeroProcesso` é parâmetro de verdade (devolveu as 4 intimações de um
     * processo do TJES, com datas), ao contrário de `numeroDocumento`/`cpfCnpjParte`, que a origem
     * IGNORA — eles voltam o total sem filtro, o que pareceria "achei 10 mil publicações do CPF".
     *
     * É o que destrava monitoramento em tribunal sem fonte própria (ES, por exemplo): o acervo não
     * abre, mas a publicação que move prazo é pública.
     */
    public function porNumero(string $numeroCnj, int $pagina = 1, ?string $inicio = null, ?string $fim = null): ?array
    {
        $numero = preg_replace('/\D/', '', $numeroCnj);

        if (strlen($numero) !== 20) {
            return null;
        }

        return $this->buscar([
            'numeroProcesso' => $numero,
            'itensPorPagina' => self::POR_PAGINA,
            'pagina' => $pagina,
            'dataDisponibilizacaoInicio' => $inicio,
            'dataDisponibilizacaoFim' => $fim,
        ]);
    }

    /**
     * Busca por NOME da parte. Também real (medido em 2026-11-05: 486 publicações de uma razão
     * social no TJES).
     *
     * ⚠️ Nome não é documento: homônimo entra. Quem usa isto é responsável por conferir identidade
     * antes de dizer ao cliente que o processo é dele — ver `DescobertaPorNomeDjen`.
     */
    public function porNomeParte(string $nome, ?string $tribunal = null, int $pagina = 1, ?string $inicio = null, ?string $fim = null): ?array
    {
        $nome = trim(preg_replace('/\s+/', ' ', $nome));

        if (mb_strlen($nome) < 6) {
            return null;
        }

        return $this->buscar(array_filter([
            'nomeParte' => $nome,
            'siglaTribunal' => $tribunal,
            'itensPorPagina' => self::POR_PAGINA,
            'pagina' => $pagina,
            'dataDisponibilizacaoInicio' => $inicio,
            'dataDisponibilizacaoFim' => $fim,
        ], fn ($v) => $v !== null && $v !== ''));
    }

    /** Uma chamada ao DJEN com retentativa. `null` = não deu para ler (transporte ou resposta torta). */
    private function buscar(array $q): ?array
    {
        $q = array_filter($q, fn ($v) => $v !== null);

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
