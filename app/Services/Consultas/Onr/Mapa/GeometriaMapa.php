<?php

namespace App\Services\Consultas\Onr\Mapa;

/** WGS84. Geometria de evidência sem simplificação; inválida não produz pertencimento. */
final class GeometriaMapa
{
    public function converter(?array $geometria, ?array $referencia, string $tipo): ?array
    {
        if ($geometria === null) {
            return null;
        }
        $sr = $geometria['spatialReference'] ?? $referencia ?? [];
        if (! is_array($sr) || (int) ($sr['latestWkid'] ?? $sr['wkid'] ?? 0) !== 4326) {
            return null;
        }
        if ($tipo === 'ponto') {
            $ponto = [$geometria['x'] ?? null, $geometria['y'] ?? null];

            return $this->pontoValido($ponto) ? ['type' => 'Point', 'coordinates' => array_map('floatval', $ponto)] : null;
        }
        $aneis = $geometria['rings'] ?? null;
        if (! is_array($aneis) || ! array_is_list($aneis) || $aneis === [] || count($aneis) > 100) {
            return null;
        }
        $total = 0;
        $segmentos = [];
        $areas = [];
        foreach ($aneis as $a => $anel) {
            if (! is_array($anel) || ! array_is_list($anel) || count($anel) < 4 || ($total += count($anel)) > 10_000) {
                return null;
            }
            foreach ($anel as $i => $ponto) {
                if (! is_array($ponto) || ! $this->pontoValido($ponto)) {
                    return null;
                }
                $aneis[$a][$i] = [(float) $ponto[0], (float) $ponto[1]];
            }
            $anel = $aneis[$a];
            if ($anel[0] !== $anel[count($anel) - 1]) {
                return null;
            }
            $area = 0.0;
            for ($i = 0; $i < count($anel) - 1; $i++) {
                $p = $anel[$i];
                $q = $anel[$i + 1];
                if ($p === $q) {
                    return null;
                }
                $area += $p[0] * $q[1] - $q[0] * $p[1];
                $segmentos[] = ['p' => $p, 'q' => $q, 'anel' => $a, 'i' => $i,
                    'n' => count($anel) - 1, 'minx' => min($p[0], $q[0]), 'maxx' => max($p[0], $q[0]),
                    'miny' => min($p[1], $q[1]), 'maxy' => max($p[1], $q[1])];
            }
            if (abs($area) <= PHP_FLOAT_EPSILON) {
                return null;
            }
            $areas[$a] = abs($area);
        }
        // Varredura por xmin e caixas dos segmentos. Teto de trabalho evita geometria patológica.
        usort($segmentos, fn ($a, $b) => $a['minx'] <=> $b['minx']);
        $ativos = [];
        $comparacoes = 0;
        foreach ($segmentos as $s) {
            foreach ($ativos as $i => $t) {
                if ($t['maxx'] < $s['minx']) {
                    unset($ativos[$i]);

                    continue;
                }
                if (++$comparacoes > 300_000) {
                    return null;
                }
                if ($t['maxy'] < $s['miny'] || $s['maxy'] < $t['miny']) {
                    continue;
                }
                $adjacentes = $s['anel'] === $t['anel'] && (abs($s['i'] - $t['i']) === 1 || abs($s['i'] - $t['i']) === $s['n'] - 1);
                if ($adjacentes) {
                    // Pontas adjacentes podem se tocar; sobreposição colinear invalida o anel.
                    $comum = $s['p'] === $t['p'] || $s['p'] === $t['q'] ? $s['p'] : $s['q'];
                    $a = $s['p'] === $comum ? $s['q'] : $s['p'];
                    $b = $t['p'] === $comum ? $t['q'] : $t['p'];
                    if ($this->emSegmento($a, $t['p'], $t['q']) || $this->emSegmento($b, $s['p'], $s['q'])) {
                        return null;
                    }

                    continue;
                }
                if ($this->cruza($s['p'], $s['q'], $t['p'], $t['q'])) {
                    return null;
                }
            }
            $ativos[] = $s;
        }

        $pais = [];
        foreach ($aneis as $i => $anel) {
            $pais[$i] = null;
            foreach ($aneis as $j => $outro) {
                if ($i !== $j && $areas[$j] > $areas[$i] && $this->emAnel($anel[0], $outro) === 1
                    && ($pais[$i] === null || $areas[$j] < $areas[$pais[$i]])) {
                    $pais[$i] = $j;
                }
            }
        }
        $profundidades = [];
        foreach ($pais as $i => $pai) {
            $profundidade = 0;
            while ($pai !== null) {
                $profundidade++;
                $pai = $pais[$pai];
            }
            $profundidades[$i] = $profundidade;
        }
        $poligonos = [];
        foreach ($aneis as $i => $anel) {
            if ($profundidades[$i] % 2 === 0) {
                $poligonos[$i] = [$anel];
            }
        }
        foreach ($aneis as $i => $anel) {
            if ($profundidades[$i] % 2 === 1) {
                $poligonos[$pais[$i]][] = $anel;
            }
        }
        $poligonos = array_values($poligonos);

        return count($poligonos) === 1
            ? ['type' => 'Polygon', 'coordinates' => $poligonos[0]]
            : ['type' => 'MultiPolygon', 'coordinates' => $poligonos];
    }

    /** 0 fora, 1 interior, 2 fronteira. Sem buffer comercial. */
    public function relacaoPonto(array $ponto, array $geometria): int
    {
        $poligonos = $geometria['type'] === 'Polygon' ? [$geometria['coordinates']] : $geometria['coordinates'];
        foreach ($poligonos as $poligono) {
            $interior = false;
            foreach ($poligono as $anel) {
                $estado = $this->emAnel($ponto, $anel);
                if ($estado === 2) {
                    return 2;
                }
                if ($estado === 1) {
                    $interior = ! $interior;
                }
            }
            if ($interior) {
                return 1;
            }
        }

        return 0;
    }

    public function distancia(array $a, array $b): float
    {
        $lat = deg2rad($b[1] - $a[1]);
        $lng = deg2rad($b[0] - $a[0]);
        $h = sin($lat / 2) ** 2 + cos(deg2rad($a[1])) * cos(deg2rad($b[1])) * sin($lng / 2) ** 2;

        return round(6_371_008.8 * 2 * asin(sqrt(min(1.0, max(0.0, $h)))), 2);
    }

    public function intersectaArea(array $geometria, array $area): bool
    {
        $noRetangulo = static fn (array $p) => $p[0] >= $area['xmin'] && $p[0] <= $area['xmax']
            && $p[1] >= $area['ymin'] && $p[1] <= $area['ymax'];
        if ($geometria['type'] === 'Point') {
            return $noRetangulo($geometria['coordinates']);
        }
        $cantos = [[$area['xmin'], $area['ymin']], [$area['xmax'], $area['ymin']],
            [$area['xmax'], $area['ymax']], [$area['xmin'], $area['ymax']]];
        foreach ($cantos as $ponto) {
            if ($this->relacaoPonto($ponto, $geometria) !== 0) {
                return true;
            }
        }
        $poligonos = $geometria['type'] === 'Polygon' ? [$geometria['coordinates']] : $geometria['coordinates'];
        foreach ($poligonos as $poligono) {
            foreach ($poligono as $anel) {
                foreach ($anel as $i => $ponto) {
                    if ($noRetangulo($ponto)) {
                        return true;
                    }
                    if ($i === 0) {
                        continue;
                    }
                    foreach ($cantos as $j => $canto) {
                        if ($this->cruza($anel[$i - 1], $ponto, $canto, $cantos[($j + 1) % 4])) {
                            return true;
                        }
                    }
                }
            }
        }

        return false;
    }

    private function pontoValido(array $ponto): bool
    {
        return isset($ponto[0], $ponto[1]) && (is_float($ponto[0]) || is_int($ponto[0]))
            && (is_float($ponto[1]) || is_int($ponto[1])) && is_finite((float) $ponto[0]) && is_finite((float) $ponto[1])
            && $ponto[0] >= -74 && $ponto[0] <= -34 && $ponto[1] >= -34 && $ponto[1] <= 6;
    }

    private function emAnel(array $p, array $anel): int
    {
        $dentro = false;
        for ($i = 0, $j = count($anel) - 1; $i < count($anel); $j = $i++) {
            $a = $anel[$j];
            $b = $anel[$i];
            if ($a === $b) {
                continue;
            }
            if ($this->emSegmento($p, $a, $b)) {
                return 2;
            }
            if (($a[1] > $p[1]) !== ($b[1] > $p[1])
                && $p[0] < ($b[0] - $a[0]) * ($p[1] - $a[1]) / ($b[1] - $a[1]) + $a[0]) {
                $dentro = ! $dentro;
            }
        }

        return $dentro ? 1 : 0;
    }

    private function orientacao(array $a, array $b, array $p): int
    {
        $u = ($b[0] - $a[0]) * ($p[1] - $a[1]);
        $v = ($b[1] - $a[1]) * ($p[0] - $a[0]);
        $cross = $u - $v;
        // Só erro aritmético da operação, sem distância/tolerância adicionada ao perímetro.
        $erro = (abs($u) + abs($v)) * PHP_FLOAT_EPSILON * 4;

        return abs($cross) <= $erro ? 0 : ($cross > 0 ? 1 : -1);
    }

    private function emSegmento(array $p, array $a, array $b): bool
    {
        return $this->orientacao($a, $b, $p) === 0 && $p[0] >= min($a[0], $b[0]) && $p[0] <= max($a[0], $b[0])
            && $p[1] >= min($a[1], $b[1]) && $p[1] <= max($a[1], $b[1]);
    }

    private function cruza(array $a, array $b, array $c, array $d): bool
    {
        $o1 = $this->orientacao($a, $b, $c);
        $o2 = $this->orientacao($a, $b, $d);
        $o3 = $this->orientacao($c, $d, $a);
        $o4 = $this->orientacao($c, $d, $b);

        return ($o1 * $o2 < 0 && $o3 * $o4 < 0)
            || ($o1 === 0 && $this->emSegmento($c, $a, $b)) || ($o2 === 0 && $this->emSegmento($d, $a, $b))
            || ($o3 === 0 && $this->emSegmento($a, $c, $d)) || ($o4 === 0 && $this->emSegmento($b, $c, $d));
    }
}
