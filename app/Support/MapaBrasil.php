<?php

namespace App\Support;

/**
 * Mapa do Brasil por UF com um número em cada estado (tela da busca nacional, 24/11/2026).
 *
 * Contorno e posição dos rótulos em `resources/data/mapa-brasil.json` (malha do IBGE). As posições foram
 * medidas no navegador com 1 a 6 dígitos: nenhum rótulo encosta em outro nem vaza do estado; os que não
 * cabem saem do desenho com linha de chamada. Mexer nelas exige medir de novo.
 */
final class MapaBrasil
{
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
