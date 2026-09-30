<?php

namespace App\Services\Djen;

use App\Models\OabMonitorada;

class VarreduraOab
{
    /** Justiça estadual: segmento CNJ `8.xx` → UF (numeração oficial do CNJ). */
    public const UFS_TJ = ['8.01' => 'AC', '8.02' => 'AL', '8.03' => 'AP', '8.04' => 'AM', '8.05' => 'BA', '8.06' => 'CE',
        '8.07' => 'DF', '8.08' => 'ES', '8.09' => 'GO', '8.10' => 'MA', '8.11' => 'MT', '8.12' => 'MS', '8.13' => 'MG',
        '8.14' => 'PA', '8.15' => 'PB', '8.16' => 'PR', '8.17' => 'PE', '8.18' => 'PI', '8.19' => 'RJ', '8.20' => 'RN',
        '8.21' => 'RS', '8.22' => 'RO', '8.23' => 'RR', '8.24' => 'SC', '8.25' => 'SE', '8.26' => 'SP', '8.27' => 'TO'];

    /** `count` satura em 10000: acima disso, fatiar por ano (DJEN tem dado desde 2021). */
    private const SATURADO = 10000;

    public function __construct(private DjenClient $djen, private RegistrarComunicacoesDjen $registrar) {}

    public function backfill(OabMonitorada $oab): void
    {
        $primeira = $this->djen->pagina($oab->oab(), 1);
        if ($primeira === null) {
            return; // o job tenta de novo
        }

        if ($primeira['count'] >= self::SATURADO) {
            for ($ano = 2020; $ano <= (int) now('America/Sao_Paulo')->year; $ano++) {
                $this->todasAsPaginas($oab, "{$ano}-01-01", "{$ano}-12-31", true);
            }
        } else {
            $this->gravar($oab, $primeira['items'], true);
            $this->todasAsPaginas($oab, null, null, true, desde: 2, total: $primeira['count']);
        }

        $ufs = $oab->processos()->pluck('tribunal')->map(fn ($s) => self::UFS_TJ[$s] ?? null)->filter()->unique()->sort()->values()->all();
        $oab->update(['estados_sugeridos' => $ufs, 'backfill_concluido_em' => now(), 'ultima_varredura_em' => now()]);
    }

    /** @return list<\App\Models\DjenComunicacao> */
    public function janela(OabMonitorada $oab, string $inicio, string $fim): array
    {
        $novas = $this->todasAsPaginas($oab, $inicio, $fim, false);
        $oab->update(['ultima_varredura_em' => now()]);

        return $novas;
    }

    private function todasAsPaginas(OabMonitorada $oab, ?string $inicio, ?string $fim, bool $historica, int $desde = 1, ?int $total = null): array
    {
        $novas = [];
        for ($p = $desde; $total === null || ($p - 1) * DjenClient::POR_PAGINA < min($total, self::SATURADO); $p++) {
            $r = $this->djen->pagina($oab->oab(), $p, $inicio, $fim);
            if ($r === null || $r['items'] === []) {
                break;
            }
            $total ??= $r['count'];
            $novas = array_merge($novas, $this->gravar($oab, $r['items'], $historica));
            if (count($r['items']) < DjenClient::POR_PAGINA) {
                break;
            }
        }

        return $novas;
    }

    private function gravar(OabMonitorada $oab, array $items, bool $historica): array
    {
        $r = $this->registrar->registrar($oab, $items, $historica);
        if ($r['titular'] !== null && $oab->titular_nome === null) {
            $oab->update(['titular_nome' => $r['titular']]);
        }

        return $r['novas'];
    }
}
