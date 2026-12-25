<?php

namespace App\Services\Consultas\Geo;

final class LeitorArcGis extends LeitorGeo
{
    public function porDocumento(string $documento, bool $raiz = false): array
    {
        return $this->consultar(['where' => $this->filtroDocumento($documento, $raiz), 'returnGeometry' => 'false']);
    }

    /** Feições cujo campo vale exatamente `$valor`, com geometria (ex.: o polígono de um CAR). */
    public function porValor(string $campo, string $valor): array
    {
        if (! in_array($campo, $this->camada['campos'], true) || ! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $campo)) {
            throw new \InvalidArgumentException('Campo da camada inválido.');
        }

        return $this->consultar(['where' => $campo."='".str_replace("'", "''", $valor)."'", 'returnGeometry' => 'true']);
    }

    public function porPoligono(Poligono $poligono): array
    {
        return $this->consultar([
            'geometry' => $poligono->simplificado()->arcGis(),
            'geometryType' => 'esriGeometryPolygon',
            'inSR' => 4326,
            'spatialRel' => 'esriSpatialRelIntersects',
            'returnGeometry' => 'true',
        ]);
    }

    public function porBbox(array $bbox): array
    {
        [$xmin, $ymin, $xmax, $ymax] = $bbox;

        return $this->consultar([
            'geometry' => json_encode(compact('xmin', 'ymin', 'xmax', 'ymax'), JSON_THROW_ON_ERROR),
            'geometryType' => 'esriGeometryEnvelope',
            'inSR' => 4326,
            'spatialRel' => 'esriSpatialRelIntersects',
            'returnGeometry' => 'true',
        ]);
    }

    /**
     * Pagina por `objectid` crescente, nunca por `resultOffset`: o PAMGIA conta o deslocamento
     * ANTES do filtro espacial e devolve 94 de uma página de 100 com mais páginas; somar o
     * deslocamento pelo recebido repetia 6 feições (medido no CAR da Bahia, 24/12/2026).
     */
    private function consultar(array $filtro): array
    {
        $base = $filtro['where'] ?? null;
        // Filtro fixo da camada (ex.: só a versão vigente do CAR na cópia do Ibama).
        if (isset($this->camada['filtro'])) {
            $base = $base === null ? $this->camada['filtro'] : '('.$base.') AND ('.$this->camada['filtro'].')';
        }
        unset($filtro['where']);
        $campos = array_values(array_unique([...$this->camada['campos'], 'objectid']));
        $resultado = [];
        $ultimo = null;
        do {
            $where = match (true) {
                $ultimo === null => $base,
                $base === null => 'objectid>'.$ultimo,
                default => '('.$base.') AND (objectid>'.$ultimo.')',
            };
            $pagina = $this->ler(array_filter(['where' => $where]) + $filtro + [
                'f' => 'json', 'outSR' => 4326, 'outFields' => implode(',', $campos), 'orderByFields' => 'objectid',
                'resultRecordCount' => $this->orcamento === null ? 2000 : 100,
            ], true);
            $mais = $pagina['exceededTransferLimit'] ?? false;
            $ids = array_filter(array_map(fn ($f) => $f['attributes']['objectid'] ?? null, $pagina['features']), 'is_int');
            $maior = $ids === [] ? null : max($ids);
            // Página sem avanço (vazia, sem objectid ou repetida): interrompe em vez de somar para sempre.
            if ($mais && ($maior === null || ($ultimo !== null && $maior <= $ultimo))) {
                throw new OrigemIndisponivel($this->camada['rotulo']);
            }
            $ultimo = $maior;
            array_push($resultado, ...$pagina['features']);
        } while ($mais);

        return $resultado;
    }
}
