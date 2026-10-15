<?php

use App\Services\Consultas\Providers\DataJudProvider;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['consultas.providers.datajud.api_key' => 'teste', 'consultas.providers.datajud.base_url' => 'https://datajud.test']);
    Http::preventStrayRequests();
});

it('DataJud desconhecido nao vira processo ausente', function ($body) {
    Http::fake(['*' => Http::response($body)]);
    $r = (new DataJudProvider)->consultar('datajud/processo', ['processo' => '00000000020268260001']);
    expect($r->status)->toBe('retry');
})->with([
    'bloqueio HTML 200' => ['<h1>Login</h1>'],
    'erro JSON 200' => [['error' => 'contrato alterado']],
    'hits nulos' => [['hits' => ['hits' => null, 'total' => ['value' => 0]]]],
    'contagem positiva sem pecas' => [['hits' => ['hits' => [], 'total' => ['value' => 1]]]],
    'peca invalida' => [['hits' => ['hits' => ['erro'], 'total' => ['value' => 1]]]],
]);

it('DataJud so aceita negativo com lista e contagem explicitas', function () {
    Http::fake(['*' => Http::response(['hits' => ['hits' => [], 'total' => ['value' => 0, 'relation' => 'eq']]])]);
    $r = (new DataJudProvider)->consultar('datajud/processo', ['processo' => '00000000020268260001']);
    expect($r->status)->toBe('nao_encontrado');
});
