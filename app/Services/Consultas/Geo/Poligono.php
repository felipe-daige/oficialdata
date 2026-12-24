<?php

namespace App\Services\Consultas\Geo;

use InvalidArgumentException;

final class Poligono
{
    private array $partes;

    public function __construct(array $geojson)
    {
        $this->partes = match ($geojson['type'] ?? null) {
            'Polygon' => [$geojson['coordinates'] ?? []],
            'MultiPolygon' => $geojson['coordinates'] ?? [],
            default => throw new InvalidArgumentException('Esperado Polygon ou MultiPolygon.'),
        };

        if (! $this->partes) {
            throw new InvalidArgumentException('Geometria vazia.');
        }
        foreach ($this->partes as $aneis) {
            if (! $aneis) {
                throw new InvalidArgumentException('Polígono vazio.');
            }
            foreach ($aneis as $anel) {
                if (count($anel) < 4 || $anel[0] !== end($anel)) {
                    throw new InvalidArgumentException('Anel aberto ou incompleto.');
                }
                foreach ($anel as $ponto) {
                    if (! is_array($ponto) || ! is_numeric($ponto[0] ?? null) || ! is_numeric($ponto[1] ?? null)) {
                        throw new InvalidArgumentException('Posição inválida.');
                    }
                    self::validarPonto($ponto[0], $ponto[1]);
                }
            }
        }
    }

    public static function validarPonto(float $lon, float $lat): void
    {
        if (! is_finite($lon) || ! is_finite($lat) || abs($lon) > 180 || abs($lat) > 90) {
            throw new InvalidArgumentException('Coordenadas inválidas.');
        }
    }

    public function bbox(): array
    {
        $pontos = array_merge(...array_merge(...$this->partes));
        $x = array_column($pontos, 0);
        $y = array_column($pontos, 1);

        return [min($x), min($y), max($x), max($y)];
    }

    public function contem(float $lon, float $lat): bool
    {
        foreach ($this->partes as $aneis) {
            $dentro = false;
            foreach ($aneis as $anel) {
                foreach ($anel as $i => [$x, $y]) {
                    if ($i === 0) {
                        continue;
                    }
                    [$a, $b] = $anel[$i - 1];
                    if (($y > $lat) !== ($b > $lat) && $lon < $x + ($lat - $y) * ($a - $x) / ($b - $y)) {
                        $dentro = ! $dentro;
                    }
                }
            }
            if ($dentro) {
                return true;
            }
        }

        return false;
    }

    public function amostras(): array
    {
        [$oeste, $sul, $leste, $norte] = $this->bbox();
        $pontos = [];
        foreach (range(0, 4) as $i) {
            foreach (range(0, 4) as $j) {
                $x = $oeste + ($i + 0.5) * ($leste - $oeste) / 5;
                $y = $sul + ($j + 0.5) * ($norte - $sul) / 5;
                if ($this->contem($x, $y)) {
                    $pontos[] = [$x, $y];
                }
            }
        }

        return $pontos;
    }

    public function simplificado(int $limite = 500): self
    {
        $total = array_sum(array_map('count', array_merge(...$this->partes)));
        if ($total <= $limite) {
            return $this;
        }

        // Douglas-Peucker com os extremos fixos para conservar o envelope de cada anel.
        $baixo = 0;
        $alto = 403;
        $melhor = null;
        for ($passo = 0; $passo < 40; $passo++) {
            $epsilon = ($baixo + $alto) / 2;
            $partes = [];
            foreach ($this->partes as $aneis) {
                $partes[] = array_map(fn ($anel) => $this->reduzir($anel, $epsilon), $aneis);
            }
            if (array_sum(array_map('count', array_merge(...$partes))) > $limite) {
                $baixo = $epsilon;
            } else {
                $alto = $epsilon;
                $melhor = $partes;
            }
        }

        return new self(['type' => 'MultiPolygon', 'coordinates' => $melhor ?? throw new InvalidArgumentException('Muitos anéis para o limite de vértices.')]);
    }

    private function reduzir(array $anel, float $epsilon): array
    {
        $fixos = [0, count($anel) - 1];
        foreach ([0, 1] as $eixo) {
            $valores = array_column($anel, $eixo);
            $fixos[] = array_search(min($valores), $valores);
            $fixos[] = array_search(max($valores), $valores);
        }
        $manter = array_fill_keys($fixos, true);
        ksort($manter);
        $fila = [];
        $inicio = 0;
        foreach (array_keys($manter) as $fim) {
            $fila[] = [$inicio, $fim];
            $inicio = $fim;
        }
        while ($fila) {
            [$a, $b] = array_pop($fila);
            [$x, $y] = $anel[$a];
            $dx = $anel[$b][0] - $x;
            $dy = $anel[$b][1] - $y;
            $norma = $dx ** 2 + $dy ** 2;
            $maior = count($manter) < 4 ? -1 : $epsilon;
            $indice = null;
            for ($i = $a + 1; $i < $b; $i++) {
                $u = $anel[$i][0] - $x;
                $v = $anel[$i][1] - $y;
                $t = $norma > 0 ? max(0, min(1, ($u * $dx + $v * $dy) / $norma)) : 0;
                $distancia = hypot($u - $t * $dx, $v - $t * $dy);
                if ($distancia > $maior) {
                    $maior = $distancia;
                    $indice = $i;
                }
            }
            if ($indice !== null) {
                $manter[$indice] = true;
                $fila[] = [$a, $indice];
                $fila[] = [$indice, $b];
            }
        }

        return array_values(array_intersect_key($anel, $manter));
    }

    private function pares(array $anel, string $separador): string
    {
        return implode($separador, array_map(fn ($p) => $p[0].' '.$p[1], $anel));
    }

    public function wkt(): string
    {
        $partes = [];
        foreach ($this->partes as $aneis) {
            $partes[] = '('.implode(',', array_map(fn ($a) => '('.$this->pares($a, ',').')', $aneis)).')';
        }

        return count($partes) === 1 ? 'POLYGON '.$partes[0] : 'MULTIPOLYGON ('.implode(',', $partes).')';
    }

    public function arcGis(): string
    {
        $rings = [];
        foreach ($this->partes as $aneis) {
            foreach ($aneis as $i => $anel) {
                $area = 0;
                foreach ($anel as $j => [$x, $y]) {
                    if ($j > 0) {
                        $area += $anel[$j - 1][0] * $y - $anel[$j - 1][1] * $x;
                    }
                }
                // ArcGIS exige exterior horário e buraco anti-horário.
                $rings[] = ($area > 0) === ($i === 0) ? array_reverse($anel) : $anel;
            }
        }

        return json_encode(['rings' => $rings, 'spatialReference' => ['wkid' => 4326]], JSON_THROW_ON_ERROR);
    }

    public function filtroGml(string $campo): string
    {
        $xml = '<ogc:Filter xmlns:ogc="http://www.opengis.net/ogc" xmlns:gml="http://www.opengis.net/gml"><ogc:Intersects><ogc:PropertyName>'.htmlspecialchars($campo, ENT_XML1).'</ogc:PropertyName><gml:MultiPolygon srsName="EPSG:4326">';
        foreach ($this->partes as $aneis) {
            $xml .= '<gml:polygonMember><gml:Polygon>';
            foreach ($aneis as $i => $anel) {
                $tipo = $i === 0 ? 'outerBoundaryIs' : 'innerBoundaryIs';
                $pares = implode(' ', array_map(fn ($p) => $p[0].','.$p[1], $anel));
                $xml .= "<gml:$tipo><gml:LinearRing><gml:coordinates>$pares</gml:coordinates></gml:LinearRing></gml:$tipo>";
            }
            $xml .= '</gml:Polygon></gml:polygonMember>';
        }

        return $xml.'</gml:MultiPolygon></ogc:Intersects></ogc:Filter>';
    }
}
