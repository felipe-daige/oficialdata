<?php

namespace App\Support;

/**
 * Duração legível para tela: "850 ms", "4,2 s", "2 min 5 s", "1 h 3 min".
 *
 * A unidade acompanha a grandeza — uma coluna só em segundos mostraria "0,3" e "3240" lado a lado,
 * e ninguém lê de relance que o segundo é quase uma hora.
 */
final class Duracao
{
    public static function humana(int|float|null $ms): string
    {
        if ($ms === null) {
            return '-';
        }

        $ms = (int) round($ms);

        if ($ms < 1000) {
            return $ms.' ms';
        }

        if ($ms < 60_000) {
            return number_format($ms / 1000, 1, ',', '.').' s';
        }

        $segundos = intdiv($ms + 500, 1000);

        if ($segundos < 3600) {
            $s = $segundos % 60;

            return intdiv($segundos, 60).' min'.($s > 0 ? ' '.$s.' s' : '');
        }

        $min = intdiv($segundos % 3600, 60);

        return intdiv($segundos, 3600).' h'.($min > 0 ? ' '.$min.' min' : '');
    }
}
