<?php

namespace App\Support\Consultas;

final class MapaPropriedade
{
    /**
     * Projeção do mapa rural para a API e o relatório. O documento de terceiros já vem mascarado da fonte.
     *
     * @return array<string, mixed>
     */
    public static function de(array $bloco): array
    {
        $imovel = (array) ($bloco['imovel'] ?? []);
        $car = $bloco['identificadores']['car'] ?? $imovel['car'] ?? null;
        $prodes = (array) data_get($bloco, 'temas.prodes.feicoes', []);
        $pessoas = (array) ($bloco['pessoas'] ?? []);

        return [
            'car' => $car,
            'uf' => is_string($car) ? substr($car, 0, 2) : null,
            'municipio' => $imovel['municipio'] ?? null,
            'area_ha' => $imovel['area_sicar_ha'] ?? $imovel['area_calculada_ha'] ?? null,
            'parcial' => (bool) ($bloco['parcial'] ?? false),
            'resumo' => array_map(fn ($tema, $texto) => ['tema' => (string) $tema, 'texto' => (string) $texto],
                array_keys((array) ($bloco['resumo'] ?? [])), array_values((array) ($bloco['resumo'] ?? []))),
            // Desenho e números da tela do parceiro (25/12/2026): o contorno do CAR, as manchas de desmatamento depois
            // do marco de 22/07/2008 (PRODES 2009 em diante) e cada tema com os registros, sem a geometria deles.
            'contorno' => self::anel($imovel['geometria'] ?? null),
            'manchas' => array_values(array_filter(array_map(
                fn ($f) => (int) ($f['ano'] ?? 0) >= 2009 ? self::anel($f['geometria'] ?? null) : null, array_slice($prodes, 0, 40)))),
            'resolucao_ha' => $imovel['resolucao_estimativa_ha'] ?? null,
            'temas' => self::comCartorio(array_map(fn ($t) => array_diff_key((array) $t, ['feicoes' => 1, 'camadas_selecionadas' => 1, 'reserva' => 1])
                + ['itens' => array_map(fn ($f) => array_diff_key((array) $f, ['geometria' => 1]), array_slice((array) ($t['feicoes'] ?? []), 0, 50))],
                array_intersect_key((array) ($bloco['temas'] ?? []), \App\Services\Consultas\Geo\ConsultaMapaRural::TEMAS))),
            'pessoas' => $pessoas === [] ? null : ['total' => (int) ($pessoas['total'] ?? 0), 'faltantes' => (array) ($pessoas['faltantes'] ?? []),
                'lista' => array_slice((array) ($pessoas['lista'] ?? []), 0, 20)],
            'consultado_em' => $bloco['consultado_em'] ?? null,
        ];
    }

    /**
     * Cada parcela do SIGEF ganha `cartorio` (nome, cidade, UF e número para o pedido de matrícula) pelo CNS, uma consulta
     * por CNS (25/12/2026). Sem resposta da CNJ, a parcela segue só com o CNS.
     */
    private static function comCartorio(array $temas): array
    {
        $resolvidos = [];
        foreach ($temas['sigef']['itens'] ?? [] as $i => $parcela) {
            $cns = (string) ($parcela['cns'] ?? '');
            if ($cns !== '') {
                if (! array_key_exists($cns, $resolvidos)) {
                    $resolvidos[$cns] = app(\App\Services\Consultas\Cartorio\ServentiaPorCns::class)->resolver($cns);
                }
                $temas['sigef']['itens'][$i]['cartorio'] = $resolvidos[$cns];
            }
        }

        return $temas;
    }

    /**
     * O anel externo da maior parte de um Polygon/MultiPolygon, em [lon, lat] com 5 casas (~1 m).
     *
     * @return list<array{0: float, 1: float}>|null
     */
    private static function anel(mixed $geo): ?array
    {
        $partes = match ($geo['type'] ?? null) {
            'Polygon' => [$geo['coordinates'] ?? []],
            'MultiPolygon' => $geo['coordinates'] ?? [],
            default => [],
        };
        $anel = collect($partes)->map(fn ($p) => (array) ($p[0] ?? []))->sortByDesc(fn ($a) => count($a))->first() ?? [];
        $pontos = [];
        foreach ($anel as $p) {
            if (is_numeric($p[0] ?? null) && is_numeric($p[1] ?? null)) {
                $pontos[] = [round((float) $p[0], 5), round((float) $p[1], 5)];
            }
        }

        return count($pontos) >= 4 ? $pontos : null;
    }
}
