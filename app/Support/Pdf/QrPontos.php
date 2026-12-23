<?php

namespace App\Support\Pdf;

use App\Support\QrCode;

final class QrPontos
{
    /** Uma unidade do SVG por módulo. Os quatro módulos brancos isolam o código do texto. */
    public static function svg(string $url): string
    {
        $matriz = QrCode::matriz($url);
        $n = count($matriz);
        $lado = $n + 8;
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$lado.'" height="'.$lado.'" viewBox="0 0 '.$lado.' '.$lado.'">'
            .'<rect width="'.$lado.'" height="'.$lado.'" fill="#ffffff"/><g fill="#0e1a2b">';

        foreach ($matriz as $y => $linha) {
            foreach ($linha as $x => $escuro) {
                if (! $escuro || ($y < 7 && ($x < 7 || $x >= $n - 7)) || ($x < 7 && $y >= $n - 7)) {
                    continue;
                }
                $svg .= '<circle cx="'.($x + 4.5).'" cy="'.($y + 4.5).'" r="0.46"/>';
            }
        }

        // Cada olho substitui exatamente o padrão 7 × 7 da matriz, inclusive o anel branco.
        foreach ([[4, 4], [$n - 3, 4], [4, $n - 3]] as [$x, $y]) {
            $svg .= '<rect x="'.$x.'" y="'.$y.'" width="7" height="7" rx="1"/>'
                .'<rect x="'.($x + 1).'" y="'.($y + 1).'" width="5" height="5" rx="0.8" fill="#ffffff"/>'
                .'<rect x="'.($x + 2).'" y="'.($y + 2).'" width="3" height="3" rx="0.6"/>';
        }

        return $svg.'</g></svg>';
    }
}
