<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Geo\LeitorGeo;
use App\Services\Rpa\CanariosHttpPublicos;
use App\Support\Egresso\CadeiaIncompleta;

uses(Tests\TestCase::class);

it('mede os sete contratos sem documento e sem bloquear as bases restantes', function () {
    $catalogo = CanariosHttpPublicos::catalogo();
    $mapa = CanariosHttpPublicos::fontesPorAlvo(app(FonteRegistry::class));
    foreach (['ibama', 'inde', 'terrabrasilis', 'funai', 'incra', 'ibge', 'mapbiomas'] as $servidor) {
        $chave = 'http_geo_'.$servidor;
        $spec = $catalogo[$chave];
        $corpo = match ($spec['tipo']) {
            'arcgis' => ['fields' => array_map(fn ($nome) => ['name' => $nome], $spec['campos']), 'features' => [['attributes' => ['objectid' => 1]]]],
            'wms_ponto' => json_decode(file_get_contents(base_path('tests/Fixtures/GeoPublico/funai.json')), true),
            'wfs' => ['featureTypes' => [['typeName' => explode(':', $spec['camada'])[1], 'properties' => array_map(fn ($nome) => ['name' => $nome], $spec['campos'])]]],
        };
        expect(CanariosHttpPublicos::interpretar($spec, 200, json_encode($corpo))['estado'])->toBe('VIVO')
            ->and(CanariosHttpPublicos::interpretar($spec, 200, '<html/>')['estado'])->toBe('CONTRATO_ALTERADO')
            ->and($mapa[$chave])->toBe(in_array($servidor, ['ibama', 'inde']) ? ['ambiental_documento', 'mapa_propriedade'] : ['mapa_propriedade'])
            ->and($spec['derruba_venda'])->toBeFalse();
    }
});

it('Ibama: pede um registro e recusa resposta vazia, erro ou campo que sumiu', function () {
    $spec = CanariosHttpPublicos::catalogo()['http_geo_ibama'];
    $campos = array_map(fn ($nome) => ['name' => $nome], $spec['campos']);
    $registro = [['attributes' => ['objectid' => 1]]];
    $estado = fn (array $corpo) => CanariosHttpPublicos::interpretar($spec, 200, json_encode($corpo))['estado'];

    expect($spec['query'])->toMatchArray(['where' => '1=1', 'resultRecordCount' => 1])
        ->and($estado(['fields' => $campos, 'features' => $registro]))->toBe('VIVO')
        ->and($estado(['features' => []]))->toBe('CONTRATO_ALTERADO')
        ->and($estado(['fields' => array_slice($campos, 1), 'features' => $registro]))->toBe('CONTRATO_ALTERADO')
        ->and($estado(['error' => ['code' => 400]]))->toBe('CONTRATO_ALTERADO');
});

it('usa o intermediário só na Funai e preserva a validação', function () {
    $url = config('camadas_geo.funai_tis.url');
    $arquivo = LeitorGeo::opcoesTls($url)['verify'];
    expect($arquivo)->toBe(CadeiaIncompleta::bundle('funai'))
        ->and(is_file($arquivo))->toBeTrue()
        ->and(LeitorGeo::opcoesTls(config('camadas_geo.ibama_autos.url')))->toBe([]);
});

it('registra o catálogo com timeout, camada e preços separados do custo', function () {
    $fonte = app(FonteRegistry::class)->get('ambiental_documento');
    expect($fonte->provider())->toBe('geo_publico')
        ->and($fonte->pronta())->toBeTrue()
        ->and(config('advocacia.custo_provedor.ambiental_documento'))->toEqual(0)
        ->and(config('consultas.providers_gratuitos'))->toContain('geo_publico')
        ->and(config('consultas.fonte_etapa.ambiental_documento'))->toBe('ambiental')
        ->and(config('camadas_geo'))->toHaveCount(72);
    foreach (config('camadas_geo') as $camada) {
        expect($camada)->toHaveKeys(['url', 'servidor', 'tipo', 'camada', 'geometria', 'campos', 'rotulo', 'orgao']);
        if ($camada['tipo'] === 'arcgis') {
            expect($camada['url'])->toEndWith('/query');
        }
    }
});
