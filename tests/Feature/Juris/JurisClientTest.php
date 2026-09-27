<?php

use App\Services\Juris\JurisClient;
use App\Services\Juris\JurisIndisponivel;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'juris.base_url' => 'http://juris-api:8080',
        'juris.token' => 'segredo-de-teste',
        'juris.timeout' => 5,
    ]);
});

it('manda o token e devolve a saúde', function () {
    Http::fake(['juris-api:8080/saude' => Http::response(['ok' => true, 'db' => true], 200)]);

    expect(app(JurisClient::class)->saude())->toBe(['ok' => true, 'db' => true]);
    Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer segredo-de-teste'));
});

it('devolve o corpo do 503 da saúde em vez de estourar', function () {
    Http::fake(['*' => Http::response(['ok' => false, 'db' => false, 'erro' => 'ECONNREFUSED'], 503)]);

    expect(app(JurisClient::class)->saude())->toMatchArray(['ok' => false, 'db' => false]);
});

it('sem base_url ou token recusa sem chamar ninguém', function (string $chave) {
    config([$chave => '']);
    Http::fake();

    expect(fn () => app(JurisClient::class)->saude())->toThrow(JurisIndisponivel::class);
    Http::assertNothingSent();
})->with(['juris.base_url', 'juris.token']);

it('manda filtros vazios como objeto JSON, nunca como lista', function () {
    Http::fake(['*' => Http::response(['resultados' => [], 'total' => 0], 200)]);

    app(JurisClient::class)->buscar('dano moral');

    Http::assertSent(fn ($r) => str_contains($r->body(), '"filtros":{}')
        && ! str_contains($r->body(), '"filtros":[]'));
});

it('400 do nó vira InvalidArgumentException com a mensagem dele', function () {
    Http::fake(['*' => Http::response(['erro' => 'limite deve ser inteiro de 1 a 50'], 400)]);

    expect(fn () => app(JurisClient::class)->buscar('x', [], 99))
        ->toThrow(InvalidArgumentException::class, 'limite deve ser inteiro de 1 a 50');
});

it('401, 500 e conexão recusada viram JurisIndisponivel', function ($resposta) {
    Http::fake(['*' => $resposta]);

    expect(fn () => app(JurisClient::class)->buscar('x'))->toThrow(JurisIndisponivel::class);
})->with([
    'token recusado' => fn () => Http::response(['erro' => 'token inválido'], 401),
    'falha interna' => fn () => Http::response(['erro' => 'falha interna'], 500),
    'sem conexão' => fn () => Http::failedConnection(),
    'rota inexistente (base_url errada)' => fn () => Http::response(['erro' => 'rota inexistente'], 404),
    'proxy recusando' => fn () => Http::response('Forbidden', 403),
]);

it('413 do nó também é pedido mal formado', function () {
    Http::fake(['*' => Http::response(['erro' => 'corpo acima de 64 KB'], 413)]);

    expect(fn () => app(JurisClient::class)->buscar('x'))
        ->toThrow(InvalidArgumentException::class, 'corpo acima de 64 KB');
});

it('juris:saude com nó respondendo 404 sai 1 com mensagem, sem stack trace', function () {
    Http::fake(['*' => Http::response('not found', 404)]);

    $this->artisan('juris:saude')->assertExitCode(1);
});

it('juris:saude sai 0 com o nó saudável e 1 sem ele', function () {
    Http::fake(['*' => Http::response(['ok' => true, 'db' => true, 'pgvector' => '0.8.6'], 200)]);
    $this->artisan('juris:saude')->expectsOutputToContain('0.8.6')->assertExitCode(0);

    config(['juris.base_url' => '']);
    $this->artisan('juris:saude')->assertExitCode(1);
});
