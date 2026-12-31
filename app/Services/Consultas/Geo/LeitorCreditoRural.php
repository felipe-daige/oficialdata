<?php

namespace App\Services\Consultas\Geo;

use InvalidArgumentException;

/**
 * Monitor do Crédito Rural (MapBiomas), que republica as glebas do Sicor do Banco Central.
 *
 * O WFS só publica a geometria (sem id nem atributos), e `Intersects` com GML falha no servidor
 * ("mixed SRID"); `BBOX` em EPSG:4326 funciona. O detalhe sai da API: glebas por ponto
 * (`coordinates=lon,lat`) ou pelo CAR, e a operação por referência Bacen e ordem.
 * Medido em 24/12/2026. Somente leitura, sem login.
 */
final class LeitorCreditoRural extends LeitorGeo
{
    public const MAX_GLEBAS = 1000;

    /**
     * Glebas no retângulo, numa chamada só: a camada não tem chave primária e o GeoServer recusa
     * `startIndex` ("Cannot do natural order without a primary key"). O CAR de 25 mil ha de
     * Jaborandi/BA tem 111 glebas no retângulo (68 KB, 0,4 s).
     *
     * @return array{0: list<Poligono>, 1: bool} glebas legíveis e se a lista bateu no teto
     */
    public function glebas(array $bbox): array
    {
        [$oeste, $sul, $leste, $norte] = array_map('floatval', $bbox);
        Poligono::validarPonto($oeste, $sul);
        Poligono::validarPonto($leste, $norte);
        $resposta = $this->responder($this->camada['url'], [
            'service' => 'WFS', 'request' => 'GetFeature', 'version' => '1.0.0',
            'typeName' => $this->camada['camada'], 'outputFormat' => 'application/json',
            'srsName' => 'EPSG:4326', 'maxFeatures' => self::MAX_GLEBAS,
            'propertyName' => $this->camada['geometria'],
            'CQL_FILTER' => "BBOX({$this->camada['geometria']},$oeste,$sul,$leste,$norte,'EPSG:4326')",
        ]);
        $json = $resposta->json();
        if (! $resposta->ok() || ! is_array($json) || ! is_array($json['features'] ?? null) || ! array_is_list($json['features'])) {
            throw new OrigemIndisponivel($this->camada['rotulo']);
        }
        $glebas = [];
        foreach ($json['features'] as $feicao) {
            try {
                $glebas[] = new Poligono((array) ($feicao['geometry'] ?? []));
            } catch (InvalidArgumentException|\TypeError) {
                // Gleba sem geometria legível não entra na busca; o ponto da API decide.
            }
        }

        return [$glebas, count($json['features']) >= self::MAX_GLEBAS];
    }

    /** Glebas que contêm o ponto. */
    public function porPonto(float $lon, float $lat): array
    {
        Poligono::validarPonto($lon, $lat);

        return $this->parcelas(['coordinates' => $lon.','.$lat]);
    }

    /** Glebas que o Monitor liga ao CAR (declaração ou detecção, ele não diz qual). */
    public function porCar(string $car): array
    {
        return $this->parcelas(['car' => $car]);
    }

    public function operacao(string $refBacen, int $ordem): array
    {
        if (! ctype_digit($refBacen) || $ordem < 0) {
            throw new InvalidArgumentException('Referência Bacen inválida.');
        }
        $resposta = $this->responder($this->camada['api']."/operations/$refBacen/$ordem", []);
        $json = $resposta->json();
        if (! $resposta->ok() || ! is_array($json) || ($json['refBacen'] ?? null) !== $refBacen) {
            throw new OrigemIndisponivel($this->camada['rotulo']);
        }

        return $json;
    }

    private function parcelas(array $params): array
    {
        $resposta = $this->responder($this->camada['api'].'/parcels', $params);
        $json = $resposta->json();
        if (! $resposta->ok() || ! is_array($json) || ! array_is_list($json)) {
            throw new OrigemIndisponivel($this->camada['rotulo']);
        }
        foreach ($json as $parcela) {
            if (! is_int($parcela['id'] ?? null) || ! ctype_digit((string) ($parcela['refBacen'] ?? ''))
                || ! is_int($parcela['orderNumber'] ?? null) || ! is_array($parcela['geometry'] ?? null)) {
                throw new OrigemIndisponivel($this->camada['rotulo']);
            }
        }

        return $json;
    }
}
