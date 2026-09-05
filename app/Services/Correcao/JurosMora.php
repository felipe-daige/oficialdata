<?php

namespace App\Services\Correcao;

class JurosMora
{
    /**
     * Juros de mora simples (não capitalizados), pro rata die.
     * Taxa mensal convertida em diária (taxa/30) × nº de dias exatos.
     * juros = valor × (taxa%/100) × (dias / 30)
     */
    public static function calcular(int $valorCents, float $taxaMensal, int $dias): int
    {
        return (int) round($valorCents * ($taxaMensal / 100) * (max(0, $dias) / 30));
    }

    /**
     * Juros de mora compostos (capitalizados), pro rata die.
     * juros = valor × ((1 + taxa%/100)^(dias/30) − 1)
     */
    public static function calcularComposto(int $valorCents, float $taxaMensal, int $dias): int
    {
        $meses = max(0, $dias) / 30;

        return (int) round($valorCents * ((1 + $taxaMensal / 100) ** $meses - 1));
    }
}
