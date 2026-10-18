<?php

use App\Services\Consultas\Onr\Mapa\CatalogoCamadas;
use App\Services\Consultas\Onr\Mapa\EntradaMapa;
use App\Services\Consultas\Onr\Mapa\GeometriaMapa;
use App\Services\Consultas\Onr\Mapa\NormalizadorMapa;
use App\Services\Consultas\Providers\OnrMapaProvider;
use Illuminate\Validation\ValidationException;

function onrAnel(float $x, float $y, float $tamanho): array
{
    return [[$x, $y], [$x + $tamanho, $y], [$x + $tamanho, $y + $tamanho], [$x, $y + $tamanho], [$x, $y]];
}

function onrEntrada(array $alteracoes = []): array
{
    return array_replace(['modo' => 'ponto', 'camadas' => ['rib'], 'latitude' => -22.9, 'longitude' => -47.06], $alteracoes);
}

it('polígono com buraco distingue interior, fronteira e exterior sem buffer', function () {
    $motor = new GeometriaMapa;
    $g = $motor->converter(['rings' => [onrAnel(-48, -24, 2), onrAnel(-47.5, -23.5, 1)]], ['wkid' => 4326], 'poligono');
    expect($g['type'])->toBe('Polygon')->and($g['coordinates'])->toHaveCount(2)
        ->and($motor->relacaoPonto([-47.8, -23.8], $g))->toBe(1)
        ->and($motor->relacaoPonto([-47, -23], $g))->toBe(0)
        ->and($motor->relacaoPonto([-47.5, -23], $g))->toBe(2)
        ->and($motor->relacaoPonto([-48, -23], $g))->toBe(2)
        ->and($motor->relacaoPonto([-48.00000001, -23], $g))->toBe(0);
});

it('partes e ilhas aninhadas geram MultiPolygon independentemente da ordem dos anéis', function () {
    $motor = new GeometriaMapa;
    $g = $motor->converter(['rings' => [onrAnel(-47.6, -23.6, 0.2), onrAnel(-48, -24, 1),
        onrAnel(-47.8, -23.8, 0.6), onrAnel(-46, -22, 0.5)]], ['wkid' => 4326], 'poligono');
    expect($g['type'])->toBe('MultiPolygon')->and($g['coordinates'])->toHaveCount(3)
        ->and($motor->relacaoPonto([-47.5, -23.5], $g))->toBe(1)
        ->and($motor->relacaoPonto([-47.7, -23.7], $g))->toBe(0)
        ->and($motor->relacaoPonto([-45.8, -21.8], $g))->toBe(1);
});

it('geometria inválida não é consertada silenciosamente', function (array $g, ?array $sr, string $tipo) {
    expect((new GeometriaMapa)->converter($g, $sr, $tipo))->toBeNull();
})->with([
    'CRS desconhecido' => [['x' => -47, 'y' => -23], ['wkid' => 3857], 'ponto'],
    'ponto fora Brasil' => [['x' => 47, 'y' => -23], ['wkid' => 4326], 'ponto'],
    'ponto texto' => [['x' => '-47', 'y' => -23], ['wkid' => 4326], 'ponto'],
    'anel aberto' => [['rings' => [[[-48, -24], [-47, -24], [-47, -23], [-48, -23]]]], ['wkid' => 4326], 'poligono'],
    'auto intersecção' => [['rings' => [[[-48, -24], [-47, -23], [-48, -23], [-47, -24], [-48, -24]]]], ['wkid' => 4326], 'poligono'],
    'anéis que cruzam' => [['rings' => [onrAnel(-48, -24, 1), onrAnel(-47.5, -23.5, 1)]], ['wkid' => 4326], 'poligono'],
    'segmento duplicado' => [['rings' => [[[-48, -24], [-47, -24], [-47, -24], [-48, -23], [-48, -24]]]], ['wkid' => 4326], 'poligono'],
]);

it('área dentro de buraco ou fora do polígono não ganha intersecção', function () {
    $motor = new GeometriaMapa;
    $g = $motor->converter(['rings' => [onrAnel(-48, -24, 2), onrAnel(-47.5, -23.5, 1)]], ['wkid' => 4326], 'poligono');
    expect($motor->intersectaArea($g, ['xmin' => -47.3, 'ymin' => -23.3, 'xmax' => -46.9, 'ymax' => -22.9]))->toBeFalse()
        ->and($motor->intersectaArea($g, ['xmin' => -49, 'ymin' => -25, 'xmax' => -48.5, 'ymax' => -24.5]))->toBeFalse()
        ->and($motor->intersectaArea($g, ['xmin' => -48.5, 'ymin' => -23.8, 'xmax' => -47.8, 'ymax' => -23.7]))->toBeTrue()
        ->and($motor->intersectaArea($g, ['xmin' => -49, 'ymin' => -25, 'xmax' => -45, 'ymax' => -21]))->toBeTrue();
});

it('não duplica aliases de camadas nem aplica raio de proximidade a polígonos', function () {
    $e = EntradaMapa::validar(onrEntrada(['camadas' => ['sigef', 'mosaicos_rurais'], 'raio_metros' => 300]), new CatalogoCamadas);
    expect($e->dados['camadas'])->toBe(['sigef'])
        ->and($e->parametrosArcGis((new CatalogoCamadas)->camada('sigef'), 0))->not->toHaveKey('distance');
    $e = EntradaMapa::validar(onrEntrada(['camadas' => ['transferencias'], 'raio_metros' => 300]), new CatalogoCamadas);
    expect($e->parametrosArcGis((new CatalogoCamadas)->camada('transferencias'), 0)['distance'])->toBe(300);
});

it('recusa entradas e capacidades não homologadas antes de montar SQL', function (array $alteracoes) {
    expect(fn () => EntradaMapa::validar(onrEntrada($alteracoes), new CatalogoCamadas))->toThrow(ValidationException::class);
})->with([
    'latitude' => [['latitude' => 25]], 'raio' => [['raio_metros' => 501]],
    'camada desconhecida' => [['camadas' => ['arbitraria']]], 'somente schema' => [['camadas' => ['cartorios']]],
    'área competência' => [['modo' => 'area', 'camadas' => ['competencia'], 'area' => ['xmin' => -47.07, 'ymin' => -22.91, 'xmax' => -47.06, 'ymax' => -22.9]]],
    'área ampla' => [['modo' => 'area', 'area' => ['xmin' => -48, 'ymin' => -24, 'xmax' => -46, 'ymax' => -22]]],
    'filtro incompatível' => [['camadas' => ['rib', 'transferencias'], 'filtros' => ['uf' => 'SP']]],
    'injeção' => [['filtros' => ['cns' => "1' OR 1=1"]]],
    'identificador não homologado' => [['modo' => 'identificador', 'identificador' => ['tipo' => 'cnm', 'valor' => '0000012000012311']]],
]);

it('identidade espacial preserva entrada canônica e ignora página, consulta e camadas adicionais', function () {
    $provider = app(OnrMapaProvider::class);
    $a = onrEntrada(['modo' => 'area', 'area' => ['xmin' => -47.07, 'ymin' => -22.91, 'xmax' => -47.06, 'ymax' => -22.9]]);
    $b = ['area' => array_reverse($a['area'], true), 'camadas' => ['sigef', 'rib'], 'modo' => 'area'];
    expect($provider->identidadeObservacao('mapa/rib', ['entrada' => $a]))
        ->toBe($provider->identidadeObservacao('mapa/rib', ['entrada' => $b, 'offset' => 50, 'consulta_id' => 'outra']))
        ->not->toBe($provider->identidadeObservacao('mapa/sigef', ['entrada' => $a]));
});

it('normaliza referência literal, CNM e situação espacial sem afirmar propriedade', function () {
    $camada = (new CatalogoCamadas)->camada('transferencias');
    $raw = ['features' => [['attributes' => ['objectid' => 1, 'cnm' => '0000012000012311'],
        'geometry' => ['x' => -47.06, 'y' => -22.9]]], 'spatialReference' => ['wkid' => 4326]];
    $n = app(NormalizadorMapa::class)->normalizar($camada, $raw, EntradaMapa::validar(onrEntrada(['camadas' => ['transferencias']]), new CatalogoCamadas))[0];
    expect($n['relacao_espacial'])->toBe('proximidade_ponto')->and($n['distancia_metros'])->toBe(0.0)
        ->and($n['cnm_lido'])->toBe(['cns' => '000001', 'livro' => '2', 'numero' => '0000123', 'autenticidade_verificada' => false])
        ->and($n['pode_emitir_automaticamente'])->toBeFalse()->and($n['sem_referencia_registral'])->toBeFalse();
});

it('geometria ausente mantém referência e impede pertencimento', function () {
    $raw = ['features' => [['attributes' => ['objectid' => 1, 'matricula' => '00123']]], 'spatialReference' => null];
    $n = app(NormalizadorMapa::class)->normalizar((new CatalogoCamadas)->camada('rib'), $raw, EntradaMapa::validar(onrEntrada(), new CatalogoCamadas))[0];
    expect($n['referencias'][0]['valor_literal'])->toBe('00123')->and($n['geometria_validada'])->toBeFalse()
        ->and($n['relacao_espacial'])->toBe('geometria_nao_validada');
});
