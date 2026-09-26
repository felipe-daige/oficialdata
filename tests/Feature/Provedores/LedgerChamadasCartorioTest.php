<?php

use App\Models\ProvedorCusto;
use App\Services\Consultas\Cartorio\ReconciliacaoMatriculaOnr;
use App\Services\Consultas\Credito\RiDigitalExecutor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

/**
 * 2026-09-25: a reconciliação (`matric/lista`) e o executor da fila de crédito (`info-conta` e o
 * pedido represado) recebiam a `InfoSimplesProvider` CRUA, e não a envolvida em
 * `ProviderObservado` — o único ponto que grava `provedor_custos`. Chamada paga sem linha no
 * ledger: a Trilha de consultas e a margem por fonte não viam esse dinheiro.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.base_url', 'https://api.infosimples.com/api/v2/consultas');
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('consultas.registradores.login', 'conta@exemplo.com');
    config()->set('consultas.registradores.senha', 'segredo');

    Http::fake(['api.infosimples.com/*' => Http::response([
        'code' => 200, 'header' => ['billable' => true, 'price' => '0.15'], 'errors' => [],
        'data' => [['informacoes_conta' => ['normalizado_creditos' => 51.30], 'pedidos' => [], 'normalizado_creditos' => 51.30]],
    ], 200)]);
});

it('a conferência na lista do ONR entra no ledger', function () {
    app(ReconciliacaoMatriculaOnr::class)->listaDaConta(['login' => 'conta@exemplo.com', 'senha' => 'segredo']);

    expect(ProvedorCusto::where('slug', 'registradores/matric/lista')->count())->toBe(1);
});

it('a leitura de saldo do executor da fila de crédito entra no ledger', function () {
    app(RiDigitalExecutor::class)->saldoDisponivel();

    expect(ProvedorCusto::where('slug', 'registradores/info-conta')->count())->toBe(1);
});
