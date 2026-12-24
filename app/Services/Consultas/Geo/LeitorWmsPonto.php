<?php

namespace App\Services\Consultas\Geo;

final class LeitorWmsPonto extends LeitorGeo
{
    public static function parametros(string $camada, float $lon, float $lat): array
    {
        Poligono::validarPonto($lon, $lat);

        return [
            'service' => 'WMS', 'version' => '1.1.1', 'request' => 'GetFeatureInfo',
            'layers' => $camada, 'query_layers' => $camada, 'styles' => '', 'format' => 'image/png',
            'info_format' => 'application/json', 'feature_count' => 10, 'srs' => 'EPSG:4326',
            'bbox' => implode(',', [$lon - 0.001, $lat - 0.001, $lon + 0.001, $lat + 0.001]),
            'width' => 101, 'height' => 101, 'x' => 50, 'y' => 50,
        ];
    }

    public function porPonto(float $lon, float $lat): array
    {
        return $this->ler(self::parametros($this->camada['camada'], $lon, $lat))['features'];
    }

    public function porPoligono(Poligono $poligono): array
    {
        $resultado = [];
        $pontos = $poligono->amostras();
        if (! $pontos) {
            throw new OrigemIndisponivel('Nenhuma amostra interna disponível.');
        }
        foreach ($pontos as [$lon, $lat]) {
            foreach ($this->porPonto($lon, $lat) as $feicao) {
                // GeoServer pode trocar o FID entre pixels; use o identificador da própria camada.
                $campoId = $this->camada['campo_id'] ?? null;
                $id = ($campoId === null ? null : ($feicao['properties'][$campoId] ?? null))
                    ?? $feicao['id'] ?? throw new OrigemIndisponivel($this->camada['rotulo']);
                $resultado[$id] = $feicao;
            }
        }

        return array_values($resultado);
    }
}
