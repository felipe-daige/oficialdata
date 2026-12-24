<?php

namespace App\Services\Consultas\Geo;

final class LeitorArcGis extends LeitorGeo
{
    public function porDocumento(string $documento, bool $raiz = false): array
    {
        return $this->consultar(['where' => $this->filtroDocumento($documento, $raiz), 'returnGeometry' => 'false']);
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

    private function consultar(array $filtro): array
    {
        $resultado = [];
        $anterior = null;
        do {
            $pagina = $this->ler($filtro + [
                'f' => 'json', 'outSR' => 4326, 'outFields' => implode(',', $this->camada['campos']),
                'resultOffset' => count($resultado), 'resultRecordCount' => 2000,
            ], true);
            $mais = $pagina['exceededTransferLimit'] ?? false;
            // Se o servidor ignorar resultOffset, interrompa em vez de somar a página para sempre.
            $primeiro = $pagina['features'][0]['attributes']['objectid'] ?? null;
            if (($mais && ! $pagina['features']) || ($primeiro !== null && $primeiro === $anterior)) {
                throw new OrigemIndisponivel($this->camada['rotulo']);
            }
            $anterior = $primeiro;
            array_push($resultado, ...$pagina['features']);
        } while ($mais);

        return $resultado;
    }
}
