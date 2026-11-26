<?php

namespace App\Support\Admin;

/**
 * Eixo vertical dos gráficos do console: teto e marcas em passos de 1, 2, 2,5 ou 5 × 10^n.
 *
 * O teto é o primeiro múltiplo do passo que cobre o maior valor, para a coluna mais alta nunca
 * passar da última linha de grade. Contagem (`inteiro`) não ganha marca fracionária: "2,5
 * cadastros" é uma linha que não corresponde a nada.
 */
final class EscalaGrafico
{
    /**
     * @return array{teto: float, ticks: list<float>}
     */
    public static function para(float $maximo, int $marcas = 4, bool $inteiro = false): array
    {
        if ($maximo <= 0) {
            $maximo = $inteiro ? 1.0 : 100.0;
        }

        $bruto = $maximo / max(1, $marcas);
        $magnitude = 10 ** floor(log10($bruto));
        $normalizado = $bruto / $magnitude;
        $passo = match (true) {
            $normalizado <= 1 => 1,
            $normalizado <= 2 => 2,
            $normalizado <= 2.5 => 2.5,
            $normalizado <= 5 => 5,
            default => 10,
        } * $magnitude;

        if ($inteiro) {
            $passo = max(1.0, ceil($passo));
        }

        $passos = (int) ceil(round($maximo / $passo, 9));
        $ticks = [];
        for ($i = 0; $i <= $passos; $i++) {
            $ticks[] = round($i * $passo, 2);
        }

        return ['teto' => (float) end($ticks), 'ticks' => $ticks];
    }
}
