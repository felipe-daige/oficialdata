<?php

namespace App\Support\Reports;

/**
 * Os ícones da Ficha (ficha.partials.icone, traçados do Lucide) como imagem para o PDF. Decorativos: o texto ao
 * lado sempre diz tudo.
 *
 * O desenhista de SVG do dompdf tem três limites, e cada um deformava o ícone:
 *  - não pinta `currentColor`: a cor vai escrita;
 *  - não escala pelo viewBox: largura e altura são as da área do desenho (24), e o tamanho na página é do CSS;
 *  - depois de um arco, perde o ponto atual e puxa torta a linha relativa seguinte: todo traçado sai só com
 *    linhas e curvas em coordenada absoluta ({@see semArco()}).
 */
final class IconePdf
{
    /** @var array<string, string> */
    private static array $cache = [];

    public static function uri(string $nome, string $cor = '#10422E', string $traco = '2'): string
    {
        $chave = $nome.'|'.$cor.'|'.$traco;
        if (! isset(self::$cache[$chave])) {
            $svg = (string) view('ficha.partials.icone', ['nome' => $nome, 'traco' => $traco])->render();
            $svg = str_replace(['currentColor', 'width="18" height="18"'], [$cor, 'width="24" height="24"'], trim($svg));
            $svg = (string) preg_replace('/\sclass="[^"]*"|\saria-hidden="true"/', '', $svg);
            $svg = (string) preg_replace_callback('/ d="([^"]+)"/', fn ($m) => ' d="'.self::semArco($m[1]).'"', $svg);
            self::$cache[$chave] = 'data:image/svg+xml;base64,'.base64_encode('<?xml version="1.0" encoding="UTF-8"?>'.str_replace('<svg ', '<svg xmlns="http://www.w3.org/2000/svg" ', $svg));
        }

        return self::$cache[$chave];
    }

    /** O mesmo traçado só com M, L, C e Z em coordenada absoluta. Lê M, L, H, V, C, A e Z, que são os do conjunto. */
    public static function semArco(string $d): string
    {
        $quantos = ['m' => 2, 'l' => 2, 'h' => 1, 'v' => 1, 'c' => 6, 'a' => 7, 'z' => 0];
        preg_match_all('/([a-zA-Z])([^a-zA-Z]*)/', $d, $partes, PREG_SET_ORDER);
        $saida = '';
        [$x, $y, $x0, $y0] = [0.0, 0.0, 0.0, 0.0];
        $n = fn (float $v) => (string) (round($v, 3) + 0);

        foreach ($partes as [, $letra, $resto]) {
            $tipo = strtolower($letra);
            if (! isset($quantos[$tipo])) {
                return $d; // Comando que o conjunto não usa: melhor o traçado original do que um pedaço.
            }
            $relativo = $letra === $tipo;
            if ($tipo === 'z') {
                $saida .= 'Z';
                [$x, $y] = [$x0, $y0];

                continue;
            }
            foreach (array_chunk(self::numeros($resto, $tipo === 'a'), $quantos[$tipo]) as $i => $v) {
                if (count($v) < $quantos[$tipo]) {
                    return $d;
                }
                [$bx, $by] = $relativo ? [$x, $y] : [0.0, 0.0];
                if ($tipo === 'c') {
                    $saida .= 'C'.implode(' ', array_map($n, [$bx + $v[0], $by + $v[1], $bx + $v[2], $by + $v[3], $bx + $v[4], $by + $v[5]]));
                    [$x, $y] = [$bx + $v[4], $by + $v[5]];
                } elseif ($tipo === 'a') {
                    [$fx, $fy] = [$bx + $v[5], $by + $v[6]];
                    foreach (self::curvas($x, $y, abs($v[0]), abs($v[1]), $v[2], (bool) $v[3], (bool) $v[4], $fx, $fy) as $c) {
                        $saida .= 'C'.implode(' ', array_map($n, $c));
                    }
                    [$x, $y] = [$fx, $fy];
                } else {
                    [$x, $y] = match ($tipo) {
                        'h' => [$bx + $v[0], $y],
                        'v' => [$x, $by + $v[0]],
                        default => [$bx + $v[0], $by + $v[1]],
                    };
                    // Pares a mais depois de um "m" são linhas.
                    $saida .= ($tipo === 'm' && $i === 0 ? 'M' : 'L').$n($x).' '.$n($y);
                    if ($tipo === 'm' && $i === 0) {
                        [$x0, $y0] = [$x, $y];
                    }
                }
            }
        }

        return $saida;
    }

    /** Os números do comando. No arco, as duas bandeiras são um dígito só e podem vir coladas no número seguinte. @return list<float> */
    private static function numeros(string $texto, bool $arco): array
    {
        $numero = '[+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?';
        $s = '[\s,]*';
        if (! $arco) {
            preg_match_all("/{$numero}/", $texto, $m);

            return array_map(floatval(...), $m[0]);
        }
        preg_match_all("/({$numero}){$s}({$numero}){$s}({$numero}){$s}([01]){$s}([01]){$s}({$numero}){$s}({$numero})/", $texto, $m, PREG_SET_ORDER);

        return array_map(floatval(...), array_merge(...array_map(fn ($a) => array_slice($a, 1), $m)));
    }

    /**
     * O arco em curvas de até um quarto de volta (SVG 1.1, apêndice F.6.5).
     *
     * @return list<list<float>>
     */
    private static function curvas(float $x1, float $y1, float $rx, float $ry, float $giro, bool $grande, bool $sentido, float $x2, float $y2): array
    {
        if ($rx == 0.0 || $ry == 0.0 || ($x1 === $x2 && $y1 === $y2)) {
            return [[$x1, $y1, $x2, $y2, $x2, $y2]];
        }
        [$cos, $sen] = [cos(deg2rad($giro)), sin(deg2rad($giro))];
        [$dx, $dy] = [($x1 - $x2) / 2, ($y1 - $y2) / 2];
        [$px, $py] = [$cos * $dx + $sen * $dy, -$sen * $dx + $cos * $dy];
        $falta = ($px ** 2) / ($rx ** 2) + ($py ** 2) / ($ry ** 2);
        if ($falta > 1) {
            [$rx, $ry] = [$rx * sqrt($falta), $ry * sqrt($falta)];
        }
        $base = ($rx ** 2) * ($py ** 2) + ($ry ** 2) * ($px ** 2);
        $k = ($grande === $sentido ? -1 : 1) * sqrt(max(0.0, (($rx ** 2) * ($ry ** 2) - $base) / $base));
        [$cxl, $cyl] = [$k * $rx * $py / $ry, -$k * $ry * $px / $rx];
        [$cx, $cy] = [$cos * $cxl - $sen * $cyl + ($x1 + $x2) / 2, $sen * $cxl + $cos * $cyl + ($y1 + $y2) / 2];
        $inicio = atan2(($py - $cyl) / $ry, ($px - $cxl) / $rx);
        $volta = atan2((-$py - $cyl) / $ry, (-$px - $cxl) / $rx) - $inicio;
        if ($sentido && $volta < 0) {
            $volta += 2 * M_PI;
        } elseif (! $sentido && $volta > 0) {
            $volta -= 2 * M_PI;
        }

        $partes = max(1, (int) ceil(abs($volta) / (M_PI / 2) - 1e-9));
        $passo = $volta / $partes;
        $t = 4 / 3 * tan($passo / 4);
        $ponto = fn (float $u, float $v) => [$cx + $cos * $rx * $u - $sen * $ry * $v, $cy + $sen * $rx * $u + $cos * $ry * $v];
        $curvas = [];
        for ($i = 0; $i < $partes; $i++) {
            [$a, $b] = [$inicio + $i * $passo, $inicio + ($i + 1) * $passo];
            $curvas[] = [...$ponto(cos($a) - $t * sin($a), sin($a) + $t * cos($a)), ...$ponto(cos($b) + $t * sin($b), sin($b) - $t * cos($b)), ...$ponto(cos($b), sin($b))];
        }
        // O último ponto é o pedido, sem a sobra do arredondamento.
        $curvas[$partes - 1][4] = $x2;
        $curvas[$partes - 1][5] = $y2;

        return $curvas;
    }
}
