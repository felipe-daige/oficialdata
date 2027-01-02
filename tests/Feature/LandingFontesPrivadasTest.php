<?php

use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\GeradorOpenApi;
use App\Services\Publico\CatalogoApiService;
use App\Support\EsferaFonte;
use App\Support\Landing\ResumoFontesPublicas;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('oculta bases privadas nos catálogos públicos e preserva o catálogo autenticado', function () {
    $privadas = array_keys(array_filter(config('advocacia.esferas'), fn ($esfera) => in_array($esfera, [EsferaFonte::PRIVADA, EsferaFonte::BUREAU], true)));
    expect($privadas)->not->toBeEmpty();
    $cards = json_encode(ResumoFontesPublicas::catalogoPublico());
    $apis = app(CatalogoApiService::class);
    $proprias = app(CatalogoApisProprias::class);
    $publicas = array_filter($proprias->publicas(), fn ($spec) => in_array($spec->chaveFonte(), $privadas, true));
    $internas = array_filter($proprias->todas(), fn ($spec) => in_array($spec->chaveFonte(), $privadas, true));
    expect($publicas)->toBeEmpty()->and($internas)->not->toBeEmpty();
    foreach ($privadas as $chave) {
        expect($cards)->not->toContain($chave);
        expect($apis->fonte($chave))->toBeNull();
        $this->get('/apis/'.$chave)->assertNotFound();
    }
    $openapi = json_encode(app(GeradorOpenApi::class)->documento());
    foreach ($internas as $slug => $spec) {
        expect($openapi)->not->toContain('/v1/consultas/'.$slug);
    }
    foreach (['/', '/precos', '/consulta', '/apis', '/llms.txt'] as $url) {
        $html = $this->get($url)->assertOk()->getContent();
        foreach ($privadas as $chave) {
            expect($html)->not->toContain('fonte='.$chave, 'data-chave="'.$chave.'"');
        }
    }
});
