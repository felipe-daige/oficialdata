<?php

namespace App\Services\Correcao;

use Carbon\Carbon;

/**
 * Série de variação % mensal → número-índice, para a razão entre dois meses ser o produtório das
 * variações do intervalo (mês inicial exclusivo, mês final inclusivo — a mesma convenção do
 * número-índice do IBGE).
 *
 * A base 100 fica no mês ANTERIOR ao primeiro publicado. Até 2026-09-24 ela caía no próprio 1º
 * mês e a variação dele sumia: a Taxa Legal perdia agosto/2024 e a poupança não servia para
 * débito de maio/2012.
 */
final class IndiceAcumulado
{
    /**
     * @param  array<int,array{mes:string,valor:float}>  $pontos  ordenados por mês asc
     * @return array<int,array{mes:string,valor:float}>
     */
    public static function deVariacoes(array $pontos): array
    {
        if ($pontos === []) {
            return [];
        }

        $indice = 100.0;
        $resultado = [[
            'mes' => Carbon::parse($pontos[0]['mes'])->subMonthNoOverflow()->format('Y-m-01'),
            'valor' => $indice,
        ]];

        foreach ($pontos as $p) {
            $indice *= 1 + $p['valor'] / 100;
            $resultado[] = ['mes' => $p['mes'], 'valor' => round($indice, 6)];
        }

        return $resultado;
    }
}
