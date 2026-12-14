<?php

use App\Jobs\ProcessarPesquisaPreviaRpaJob;
use App\Models\PesquisaPreviaPedido;
use App\Models\User;
use App\Services\Consultas\Providers\ProviderObservado;
use App\Services\Consultas\Providers\RpaOnrProvider;
use App\Services\Rpa\PesquisaPreviaService;
use App\Services\Rpa\ReconciliacaoPesquisaPrevia;
use App\Services\Rpa\SaldoOnr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * 03/12/2026, conta 681: três pedidos estornados ao cliente seguiram `enfileirado`, reservando
 * R$ 154,44 de um caixa de R$ 116,54. Resultado: ninguém mais conseguia pedir, nem o próprio cliente
 * de novo, e um depósito dentro da janela de retorno do job pagaria cartório de pedido já devolvido.
 */

beforeEach(function () {
    config()->set('rpa.token', 'tok');
    config()->set('rpa.ativo', true);
    config()->set('rpa.base_url', 'http://rpa:3000');
    config()->set('rpa.onr.permitir_protocolo', true);
    config()->set('rpa.onr.conta', 'principal');
    app(App\Services\Rpa\RpaDisponibilidade::class)->fechar();
    app(SaldoOnr::class)->esquecer();
    Queue::fake();
    $this->mock(ReconciliacaoPesquisaPrevia::class)->shouldReceive('duplicataNaOrigem')->andReturn(null)->byDefault();
});

function pedidoDesistencia(array $extra = []): PesquisaPreviaPedido
{
    return PesquisaPreviaPedido::create([
        'user_id' => User::factory()->create()->id, 'conta' => 'principal', 'idempotency_key' => (string) Str::uuid(),
        'documento' => '44227304873', 'uf' => 'SE', 'finalidade' => 2, 'valor_orcado' => 24.43,
        'estado' => PesquisaPreviaPedido::ENFILEIRADO, ...$extra,
    ]);
}

function saldoNoPortal(float $valor): void
{
    Http::fake(['rpa:3000/onr/pnb/saldo' => Http::response(['estado' => 'SUCESSO', 'saldo' => $valor], 200), '*' => Http::response([], 500)]);
}

it('desistir tira da fila o pedido que não tocou o portal, solta o caixa e guarda o motivo anterior', function () {
    $pedido = pedidoDesistencia(['erro' => ['codigo' => 'SEM_SALDO', 'mensagem' => 'sem saldo']]);
    expect(app(SaldoOnr::class)->reservado())->toBe(24.43);

    expect(app(RpaOnrProvider::class)->desistir(['pedido_id' => $pedido->id]))->toBeNull();

    $pedido->refresh();
    expect($pedido->estado)->toBe(PesquisaPreviaPedido::FALHA)
        ->and($pedido->erro['codigo'])->toBe('DESISTENCIA')
        ->and($pedido->erro['anterior']['codigo'])->toBe('SEM_SALDO')
        ->and(app(SaldoOnr::class)->reservado())->toBe(0.0);

    // O job que ainda voltaria em 10 minutos não pode mais comprar nada.
    Http::fake();
    (new ProcessarPesquisaPreviaRpaJob($pedido->id))->handle(app(PesquisaPreviaService::class));
    Http::assertNothingSent();
});

it('pedido que chegou ao portal no último instante não é cancelado: volta como em andamento', function () {
    $pedido = pedidoDesistencia(['estado' => PesquisaPreviaPedido::CRIADO, 'protocolo' => 'PB1']);

    $r = app(RpaOnrProvider::class)->desistir(['pedido_id' => $pedido->id]);

    expect($r->status)->toBe('retry')->and($r->raw['tocou_origem'])->toBeTrue()
        ->and($pedido->refresh()->estado)->toBe(PesquisaPreviaPedido::CRIADO);
});

it('pedido de relatório não é cancelado: o relatório espera por ele e devolve por conta própria', function () {
    $pedido = pedidoDesistencia(['referencia_tipo' => 'consulta_lote', 'referencia_id' => 10]);

    expect(app(RpaOnrProvider::class)->desistir(['pedido_id' => $pedido->id])?->raw['tocou_origem'])->toBeFalse()
        ->and($pedido->refresh()->estado)->toBe(PesquisaPreviaPedido::ENFILEIRADO);
});

it('o provider observado, que é o que o motor enxerga, repassa a desistência', function () {
    expect(method_exists(ProviderObservado::class, 'desistir'))->toBeTrue();
    $pedido = pedidoDesistencia();
    $r = new ReflectionClass(ProviderObservado::class);
    $observado = $r->newInstanceWithoutConstructor();
    $r->getProperty('interno')->setValue($observado, app(RpaOnrProvider::class));

    $observado->desistir(['pedido_id' => $pedido->id]);

    expect($pedido->refresh()->estado)->toBe(PesquisaPreviaPedido::FALHA);
});

it('cliente devolvido enquanto o robô criava o pedido: não paga', function () {
    $pedido = pedidoDesistencia();
    Http::fake([
        'rpa:3000/onr/pnb/saldo' => Http::response(['estado' => 'SUCESSO', 'saldo' => 116.54], 200),
        'rpa:3000/onr/pnb/criar' => function () use ($pedido) {
            app(PesquisaPreviaService::class)->desistir($pedido->fresh());

            return Http::response(['estado' => 'SUCESSO', 'protocolo' => 'PB9', 'slug' => (string) Str::uuid(), 'cobrancaId' => (string) Str::uuid(), 'total' => 24.43], 200);
        },
        '*' => Http::response([], 500),
    ]);

    (new ProcessarPesquisaPreviaRpaJob($pedido->id))->handle(app(PesquisaPreviaService::class));

    Http::assertSent(fn ($q) => str_contains($q->url(), '/onr/pnb/criar'));
    Http::assertNotSent(fn ($q) => str_contains($q->url(), 'pagar'));
    expect($pedido->refresh()->estado)->toBe(PesquisaPreviaPedido::FALHA)
        ->and($pedido->protocolo)->toBe('PB9');
});

it('pedido que cabe no caixa não espera por pedido mais novo nem por antigo recusado por saldo', function () {
    saldoNoPortal(116.54);
    pedidoDesistencia(['uf' => 'RJ', 'valor_orcado' => 122.39, 'erro' => ['codigo' => 'SEM_SALDO']]);
    $se = pedidoDesistencia();
    pedidoDesistencia(['uf' => 'RJ', 'valor_orcado' => 122.39]);

    expect(app(PesquisaPreviaService::class)->podeProtocolar($se)['pode'])->toBeTrue();
});

it('o que já está no portal sem pagar, e o mais antigo da fila, continuam com o caixa deles', function (array $outro) {
    saldoNoPortal(116.54);
    pedidoDesistencia(['valor_orcado' => 100.00, ...$outro]);

    expect(app(PesquisaPreviaService::class)->podeProtocolar(pedidoDesistencia())['codigo'])->toBe('SEM_SALDO');
})->with([
    'criado' => [['estado' => 'criado', 'protocolo' => 'PB2', 'erro' => ['codigo' => 'SEM_SALDO']]],
    'mais antigo' => [['estado' => 'enfileirado']],
]);
