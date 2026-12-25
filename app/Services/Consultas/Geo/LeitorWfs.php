<?php

namespace App\Services\Consultas\Geo;

final class LeitorWfs extends LeitorGeo
{
    public function porDocumento(string $documento, bool $raiz = false): array
    {
        return $this->consultar(['CQL_FILTER' => $this->filtroDocumento($documento, $raiz)]);
    }

    public function porValor(string $campo, string $valor): array
    {
        if (! in_array($campo, $this->camada['campos'], true) || ! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $campo)) {
            throw new \InvalidArgumentException('Campo da camada inválido.');
        }

        return $this->consultar(['CQL_FILTER' => $campo."='".str_replace("'", "''", $valor)."'"]);
    }

    public function porPonto(float $lon, float $lat): array
    {
        Poligono::validarPonto($lon, $lat);

        return $this->consultar(['CQL_FILTER' => "INTERSECTS({$this->camada['geometria']},POINT($lon $lat))"]);
    }

    public function porPoligono(Poligono $poligono): array
    {
        return $this->consultar(['FILTER' => $poligono->simplificado()->filtroGml($this->camada['geometria'])], true);
    }

    /**
     * O firewall do INDE (ICMBio) responde "Request Rejected" em HTML a `LIKE '...%'` no
     * CQL_FILTER (medido em 24/12/2026); `strStartsWith` passa e o GeoServer o executa igual.
     */
    protected function filtroPrefixo(string $campo, array $prefixos): string
    {
        return '('.implode(' OR ', array_map(fn ($p) => "strStartsWith($campo,'$p')=true", $prefixos)).')';
    }

    private function consultar(array $filtro, bool $post = false): array
    {
        $tamanho = $this->orcamento === null ? 2000 : 100;
        $resultado = [];
        $anterior = null;
        do {
            $json = $this->ler($filtro + [
                'service' => 'WFS', 'request' => 'GetFeature', 'version' => '1.0.0',
                'typeName' => $this->camada['camada'], 'outputFormat' => 'application/json',
                'srsName' => 'EPSG:4326', 'maxFeatures' => $tamanho, 'startIndex' => count($resultado),
                'propertyName' => implode(',', [...$this->camada['campos'], $this->camada['geometria']]),
            ], $post);
            $total = $json['numberMatched'] ?? $json['totalFeatures'] ?? null;
            $primeiro = $json['features'][0]['id'] ?? null;
            if (($primeiro !== null && $primeiro === $anterior)
                || (! $json['features'] && is_numeric($total) && count($resultado) < $total)) {
                throw new OrigemIndisponivel($this->camada['rotulo']);
            }
            $anterior = $primeiro;
            array_push($resultado, ...$json['features']);
        } while (is_numeric($total) ? count($resultado) < $total : count($json['features']) === $tamanho);

        return $resultado;
    }
}
