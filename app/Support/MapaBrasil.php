<?php

namespace App\Support;

/**
 * Mapa do Brasil por UF com um número em cada estado (tela e PDF da busca nacional, 24/11/2026).
 *
 * Contorno e posição dos rótulos em `resources/data/mapa-brasil.json` (malha do IBGE). As posições foram
 * medidas no navegador com 1 a 6 dígitos: nenhum rótulo encosta em outro nem vaza do estado; os que não
 * cabem saem do desenho com linha de chamada. Mexer nelas exige medir de novo.
 */
final class MapaBrasil
{
    /** Azuis do papel (PDF), do mais claro ao mais forte; 0 = sem processo. Texto sempre escuro. */
    public const TONS_PDF = ['#eef1f5', '#dbe6f4', '#bcd2ec', '#97bbe2', '#6f9fd4'];

    /** @return array{largura: int, altura: int, ufs: array<string, array<string, mixed>>} */
    public static function desenho(): array
    {
        static $desenho = null;

        return $desenho ??= json_decode((string) file_get_contents(resource_path('data/mapa-brasil.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /** Faixa de cor 0 a 4, em escala logarítmica: um estado muito maior não apaga os outros. */
    public static function tom(int $n, int $maior): int
    {
        return $n <= 0 ? 0 : 1 + min(3, (int) floor(log($n + 1) / log(max($n, $maior) + 1) * 3.99));
    }

    /** Rótulo no mapa: exato até 99.999. */
    public static function rotulo(int $n): string
    {
        return match (true) {
            $n <= 0 => '',
            $n >= 1_000_000 => str_replace('.', ',', (string) (floor($n / 100_000) / 10)).' mi',
            $n >= 100_000 => intdiv($n, 1000).' mil',
            default => number_format($n, 0, ',', '.'),
        };
    }

    /** Rótulo no quadrado do celular: de 10.000 em diante cinco dígitos estouram (medido até 390 px). */
    public static function curto(int $n): string
    {
        return match (true) {
            $n <= 0 => '',
            $n >= 1_000_000 => intdiv($n, 1_000_000).'mi',
            $n >= 10_000 => intdiv($n, 1000).'k',
            default => number_format($n, 0, ',', '.'),
        };
    }

    /**
     * O contorno para o PDF, como data URI. Sem texto: o dompdf troca a fonte do SVG por uma serifada; os
     * rótulos são texto do PDF por cima ({@see rotulosPdf()}).
     *
     * @param  array<string, array<string, mixed>>  $ufs
     */
    public static function pdfDataUri(array $ufs): string
    {
        $desenho = self::desenho();
        $maior = self::maior($ufs);
        $formas = $linhas = '';
        foreach ($desenho['ufs'] as $uf => $e) {
            $formas .= '<path d="'.$e['d'].'" fill="'.self::TONS_PDF[self::tom((int) ($ufs[$uf]['n'] ?? 0), $maior)].'" stroke="#94a3b8" stroke-width="0.8"/>';
            if ($e['fora']) {
                [$x1, $y1, $x2, $y2] = $e['linha'];
                $linhas .= '<line x1="'.$x1.'" y1="'.$y1.'" x2="'.$x2.'" y2="'.$y2.'" stroke="#64748b" stroke-width="1"/>';
            }
        }

        return 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="'.$desenho['largura'].'" height="'.$desenho['altura']
            .'" viewBox="0 0 '.$desenho['largura'].' '.$desenho['altura'].'">'.$formas.$linhas.'</svg>');
    }

    /**
     * Rótulos do PDF em px, na mesma escala do contorno. Dentro do estado são duas linhas.
     *
     * @param  array<string, array<string, mixed>>  $ufs
     * @return list<array{uf: string, texto: string, fora: bool, esquerda: int, topo: int, alinhamento: string}>
     */
    public static function rotulosPdf(array $ufs): array
    {
        $rotulos = [];
        foreach (self::desenho()['ufs'] as $uf => $e) {
            $ancora = $e['fora'] ? $e['ancora'] : 'middle';
            $rotulos[] = ['uf' => $uf, 'texto' => self::texto($ufs[$uf] ?? []), 'fora' => $e['fora'],
                'esquerda' => (int) ($e['x'] - ['start' => 0, 'middle' => 60, 'end' => 120][$ancora]), 'topo' => (int) ($e['y'] - ($e['fora'] ? 15 : 20)),
                'alinhamento' => ['start' => 'left', 'middle' => 'center', 'end' => 'right'][$ancora]];
        }

        return $rotulos;
    }

    /** @param  array<string, array<string, mixed>>  $ufs */
    public static function maior(array $ufs): int
    {
        return max([0, ...array_values(array_map(fn (array $u) => (int) $u['n'], $ufs))]);
    }

    /** O número do estado; "!" quando não há processo e um tribunal dele não respondeu. */
    public static function texto(array $uf): string
    {
        $n = (int) ($uf['n'] ?? 0);

        return $n > 0 ? self::rotulo($n) : (($uf['aviso'] ?? false) ? '!' : '');
    }
}
