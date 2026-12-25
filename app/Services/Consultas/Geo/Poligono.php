<?php

namespace App\Services\Consultas\Geo;

use InvalidArgumentException;

final class Poligono
{
    private array $partes;

    private ?array $limites = null;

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
            if (! is_array($aneis) || ! $aneis) {
                throw new InvalidArgumentException('Polígono vazio.');
            }
            foreach ($aneis as $anel) {
                if (! is_array($anel) || count($anel) < 4 || $anel[0] !== end($anel)) {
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
        if ($this->limites !== null) {
            return $this->limites;
        }

        $limites = [180, 90, -180, -90];
        foreach ($this->partes as $aneis) {
            foreach ($aneis as $anel) {
                foreach ($anel as [$x, $y]) {
                    $limites = [min($x, $limites[0]), min($y, $limites[1]), max($x, $limites[2]), max($y, $limites[3])];
                }
            }
        }

        return $this->limites = $limites;
    }

    public static function caixasTocam(array $a, array $b): bool
    {
        return $a[0] <= $b[2] && $a[2] >= $b[0] && $a[1] <= $b[3] && $a[3] >= $b[1];
    }

    /** Área com projeção equiretangular local, com os furos subtraídos. */
    public function areaHa(): float
    {
        [$x0, $y0] = $this->bbox();
        $area = 0.0;
        $momentoY = 0.0;
        foreach ($this->partes as $aneis) {
            foreach ($aneis as $i => $anel) {
                [$dobro, $momento] = self::momentosDoAnel($anel, $x0, $y0);
                $sinal = ($i === 0 ? 1 : -1) * ($dobro < 0 ? -1 : 1);
                $area += $sinal * $dobro / 2;
                $momentoY += $sinal * $momento / 6;
            }
        }
        if ($area <= 0) {
            return 0.0;
        }

        $latitude = $y0 + $momentoY / $area;
        $metrosPorGrau = deg2rad(1) * 6_371_008.8;

        return $area * $metrosPorGrau ** 2 * cos(deg2rad($latitude)) / 10_000;
    }

    private static function momentosDoAnel(array $anel, float $x0, float $y0): array
    {
        $dobro = $momento = 0.0;
        [$a, $b] = $anel[0];
        foreach (array_slice($anel, 1) as [$x, $y]) {
            $cruzado = ($a - $x0) * ($y - $y0) - ($x - $x0) * ($b - $y0);
            $dobro += $cruzado;
            $momento += ($b + $y - 2 * $y0) * $cruzado;
            [$a, $b] = [$x, $y];
        }

        return [$dobro, $momento];
    }

    public function geoJson(): array
    {
        if (count($this->partes) === 1) {
            return ['type' => 'Polygon', 'coordinates' => $this->partes[0]];
        }

        return ['type' => 'MultiPolygon', 'coordinates' => $this->partes];
    }

    /** O ArcGIS publica anéis externos horários e internos anti-horários. */
    public static function deArcGis(array $rings): self
    {
        $partes = $buracos = $areas = [];
        foreach ($rings as $anel) {
            // Anel que colapsa em segmento ou ponto não tem área: a cópia do CAR no Ibama traz
            // feições com o anel válido seguido de sete anéis de 2 pontos (24/12/2026).
            if (is_array($anel) && count(array_unique(array_map('json_encode', $anel))) <= 2) {
                continue;
            }
            // Valida cada anel antes de ler seus vértices.
            $anel = (new self(['type' => 'Polygon', 'coordinates' => [$anel]]))->partes[0][0];
            [$x0, $y0] = $anel[0];
            [$area] = self::momentosDoAnel($anel, $x0, $y0);
            if ($area < 0) {
                $partes[] = [$anel];
                $areas[] = -$area;
            } elseif ($area > 0) {
                $buracos[] = $anel;
            }
        }
        foreach ($buracos as $anel) {
            $dono = null;
            foreach ($partes as $i => [$externo]) {
                if (($dono === null || $areas[$i] < $areas[$dono]) && self::emAnel($anel[0][0], $anel[0][1], $externo)) {
                    $dono = $i;
                }
            }
            if ($dono === null) {
                throw new InvalidArgumentException('Anel sem polígono exterior.');
            }
            $partes[$dono][] = $anel;
        }

        return new self(['type' => 'MultiPolygon', 'coordinates' => $partes]);
    }

    public function contem(float $lon, float $lat): bool
    {
        if (! self::caixasTocam($this->bbox(), [$lon, $lat, $lon, $lat])) {
            return false;
        }

        foreach ($this->partes as $aneis) {
            $dentro = false;
            foreach ($aneis as $anel) {
                if (self::emAnel($lon, $lat, $anel)) {
                    $dentro = ! $dentro;
                }
            }
            if ($dentro) {
                return true;
            }
        }

        return false;
    }

    private static function emAnel(float $lon, float $lat, array $anel): bool
    {
        $dentro = false;
        [$a, $b] = $anel[0];
        foreach ($anel as [$x, $y]) {
            if (($y > $lat) !== ($b > $lat) && $lon < $x + ($lat - $y) * ($a - $x) / ($b - $y)) {
                $dentro = ! $dentro;
            }
            [$a, $b] = [$x, $y];
        }

        return $dentro;
    }

    public function amostras(int $lado = 5): array
    {
        [$oeste, $sul, $leste, $norte] = $this->bbox();
        $pontos = [];
        for ($i = 0; $i < $lado; $i++) {
            for ($j = 0; $j < $lado; $j++) {
                $x = $oeste + ($i + 0.5) * ($leste - $oeste) / $lado;
                $y = $sul + ($j + 0.5) * ($norte - $sul) / $lado;
                if ($this->contem($x, $y)) {
                    $pontos[] = [$x, $y];
                }
            }
        }

        return $pontos;
    }

    /** Mantém os índices para calcular a união de áreas de várias feições sem somar duplicatas. */
    public function amostrasCobertas(array $pontos): array
    {
        return array_filter($pontos, fn (array $ponto) => $this->contem(...$ponto));
    }

    public function toca(self $outro, ?\Closure $verificarPrazo = null): bool
    {
        if (! self::caixasTocam($this->bbox(), $outro->bbox())) {
            return false;
        }
        $aneis = array_merge(...$this->partes);
        $outros = array_merge(...$outro->partes);
        foreach ($aneis as $anel) {
            if ($outro->contem($anel[0][0], $anel[0][1])) {
                return true;
            }
        }
        foreach ($outros as $anel) {
            if ($this->contem($anel[0][0], $anel[0][1])) {
                return true;
            }
        }
        // Cruzamentos e toque de borda também contam quando nenhum anel começa no interior.
        $arestas = $this->arestas($outro->bbox());
        $outras = $outro->arestas($this->bbox());
        foreach ($arestas as [$a, $b, $caixa]) {
            $verificarPrazo?->__invoke();
            foreach ($outras as [$c, $d, $outraCaixa]) {
                if (self::caixasTocam($caixa, $outraCaixa)
                    && self::orientacao($a, $b, $c) * self::orientacao($a, $b, $d) <= 0
                    && self::orientacao($c, $d, $a) * self::orientacao($c, $d, $b) <= 0) {
                    return true;
                }
            }
        }

        return false;
    }

    private function arestas(array $limites): array
    {
        $arestas = [];
        foreach ($this->partes as $aneis) {
            foreach ($aneis as $anel) {
                $a = $anel[0];
                foreach (array_slice($anel, 1) as $b) {
                    $caixa = [min($a[0], $b[0]), min($a[1], $b[1]), max($a[0], $b[0]), max($a[1], $b[1])];
                    if ($a !== $b && self::caixasTocam($caixa, $limites)) {
                        $arestas[] = [$a, $b, $caixa];
                    }
                    $a = $b;
                }
            }
        }

        return $arestas;
    }

    private static function orientacao(array $a, array $b, array $p): int
    {
        return (($b[0] - $a[0]) * ($p[1] - $a[1]) - ($p[0] - $a[0]) * ($b[1] - $a[1])) <=> 0;
    }

    public function simplificado(int $limite = 500, ?\Closure $verificarPrazo = null): self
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
            $verificarPrazo?->__invoke();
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
