<?php

use App\Services\Rpa\RpaClient;
use App\Services\Rpa\RpaDisponibilidade;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

/**
 * Robôs próprios do RI Digital — conferência (docs/provedores/onr/robos-matricula-certidao.md).
 * Pedido #85 (2026-10-08): o recibo do cartório saiu como certidão porque a revenda só baixa o
 * 1º anexo. Aqui a escolha é do documento que PROVA ser a certidão.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'rpa.token' => 'tok',
        'rpa.onr.base_url' => 'http://rpa-onr:3000',
        'rpa.onr.conta' => 'pj-a1',
    ]);
});

it('espiar a listagem vai ao nó do ONR e não mexe no disjuntor da pesquisa prévia', function () {
    Http::fake(['rpa-onr:3000/*' => Http::response(['estado' => 'FALHA', 'codigo' => 'TIMEOUT'], 200)]);

    foreach (range(1, 3) as $_) {
        app(RpaClient::class)->riEspiar('certidao');
    }

    Http::assertSent(fn ($r) => $r->url() === 'http://rpa-onr:3000/onr/ridigital/espiar' && $r['servico'] === 'certidao');
    expect(app(RpaDisponibilidade::class)->disponivel())->toBeTrue();
});

it('espiar o detalhe de um pedido manda o IDPedido junto com o serviço', function () {
    Http::fake(['rpa-onr:3000/*' => Http::response(['estado' => 'SUCESSO'], 200)]);

    app(RpaClient::class)->riEspiar('certidao', '45468045');

    $enviados = Http::recorded()->map(fn ($par) => [$par[0]->url(), $par[0]->data()])->all();
    expect($enviados)->toBe([
        ['http://rpa-onr:3000/onr/ridigital/espiar', ['servico' => 'certidao', 'id_pedido' => '45468045']],
    ]);
});

it('espiar sem IDPedido não manda id_pedido: o nó lê a listagem', function () {
    Http::fake(['rpa-onr:3000/*' => Http::response(['estado' => 'SUCESSO'], 200)]);

    app(RpaClient::class)->riEspiar('certidao');
    app(RpaClient::class)->riEspiar('certidao', null);
    app(RpaClient::class)->riEspiar('certidao', '');

    $corpos = Http::recorded()->map(fn ($par) => $par[0]->data())->all();
    expect($corpos)->toBe([['servico' => 'certidao'], ['servico' => 'certidao'], ['servico' => 'certidao']]);
});
