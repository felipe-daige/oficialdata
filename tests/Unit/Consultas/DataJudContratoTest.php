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

it('DataJud parcial ou ambíguo não comprova ausência', function (array $mudancas) {
    $corpo = array_replace_recursive(['hits' => ['hits' => [], 'total' => ['value' => 0, 'relation' => 'eq']]], $mudancas);
    Http::fake(['*' => Http::response($corpo)]);
    $r = (new DataJudProvider)->consultar('datajud/processo', ['processo' => '00000000020268260001']);
    expect($r->status)->toBe('retry')->and($r->billable)->toBeFalse();
})->with([
    'timeout explícito' => [['timed_out' => true]],
    'shard falhou' => [['_shards' => ['failed' => 1]]],
    'erro no envelope' => [['error' => ['type' => 'origem_indisponivel']]],
    'contagem só limite inferior' => [['hits' => ['total' => ['relation' => 'gte']]]],
]);

it('DataJud exige array JSON real de peças para aceitar negativo', function () {
    Http::fake(['*' => Http::response('{"hits":{"hits":{},"total":{"value":0,"relation":"eq"}}}')]);
    $r = (new DataJudProvider)->consultar('datajud/processo', ['processo' => '00000000020268260001']);
    expect($r->status)->toBe('retry');
});

it('DataJud não entrega peças de uma busca declaradamente parcial', function () {
    Http::fake(['*' => Http::response(['timed_out' => true, 'hits' => [
        'hits' => [['_source' => ['numeroProcesso' => '00000000020268260001']]],
        'total' => ['value' => 1, 'relation' => 'eq'],
    ]])]);
    $r = (new DataJudProvider)->consultar('datajud/processo', ['processo' => '00000000020268260001']);
    expect($r->status)->toBe('retry');
});

it('DataJud volta a aceitar ausência explícita depois de resposta parcial', function () {
    Http::fakeSequence()
        ->push(['timed_out' => true, 'hits' => ['hits' => [], 'total' => ['value' => 0, 'relation' => 'eq']]])
        ->push(['timed_out' => false, '_shards' => ['failed' => 0], 'hits' => ['hits' => [], 'total' => ['value' => 0, 'relation' => 'eq']]]);
    $p = new DataJudProvider;
    expect($p->consultar('datajud/processo', ['processo' => '00000000020268260001'])->status)->toBe('retry')
        ->and($p->consultar('datajud/processo', ['processo' => '00000000020268260001'])->status)->toBe('nao_encontrado');
});
