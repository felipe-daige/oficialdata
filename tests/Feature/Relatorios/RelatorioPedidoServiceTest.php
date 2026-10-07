<?php

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Queue;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O pedido do relatório: preço, débito ÚNICO e estorno total. Em ordem de gravidade:
 * 1. não cobrar duas vezes (segundo clique);
 * 2. não trabalhar sem cobrar (saldo insuficiente não cria pedido);
 * 3. estorno total devolve uma vez só.
 */
function relDonoComSaldo(float $saldo = 200): User
{
    $user = User::factory()->create(['is_admin' => true, 'cnpj' => '11222333000181', 'empresa' => 'Escritório Teste']);
    app(SaldoService::class)->add($user, $saldo);

    return $user;
}

function relDadosCnpj(array $extra = []): array
{
    return array_merge([
        'documento' => '00000000000191',
        'tipo_pessoa' => 'PJ',
        'nome' => null,
        'ufs' => ['SP'],
        'finalidade' => 'Análise de risco antes de contrato de fornecimento.',
        'uf_base' => 'DF',
        'municipio_base' => 'BRASILIA',
    ], $extra);
}

beforeEach(function () {
    config()->set('services.gemini.key', '');
});

it('preço do Gratuito: R$ 39 com 1 UF e R$ 9,90 por UF extra', function () {
    $user = relDonoComSaldo();
    $svc = app(RelatorioPedidoService::class);

    expect($svc->precificar($user, 'PJ', ['SP'])['total'])->toBe(39.0)
        ->and($svc->precificar($user, 'PJ', ['SP', 'RJ', 'MG'])['total'])->toBe(58.8)
        ->and($svc->precificar($user, 'PJ', [])['ufs'])->toBe(1);
});

it('plano com desconto aplica o mesmo percentual das consultas avulsas', function () {
    $user = relDonoComSaldo();
    $ent = Mockery::mock(EntitlementService::class)->makePartial();
    $ent->shouldReceive('margemAvulsa')->andReturn(['tipo' => 'desconto', 'valor' => 20.0]);
    app()->instance(EntitlementService::class, $ent);

    $preco = app(RelatorioPedidoService::class)->precificar($user, 'PJ', ['SP', 'RJ', 'MG']);

    expect($preco['total'])->toBe(47.04)->and($preco['desconto_pct'])->toBe(20.0);
});

it('cobra uma vez, cria o pedido e despacha o job', function () {
    Queue::fake();
    $user = relDonoComSaldo(100);

    $pedido = app(RelatorioPedidoService::class)->abrir($user, $user, relDadosCnpj());

    expect((float) $pedido->preco_cobrado)->toBe(39.0)
        ->and(round(app(SaldoService::class)->getBalance($user->fresh()), 2))->toBe(61.0)
        ->and($pedido->alvo_tipo)->toBe('participante')
        ->and($pedido->alvo_id)->not->toBeNull();
    Queue::assertPushed(GerarRelatorioJob::class, 1);
});

// 🔴 O segundo clique chega DEPOIS do primeiro terminar: a guarda é de estado, não de lock.
it('segundo pedido do mesmo documento com o primeiro aberto não cobra de novo', function () {
    Queue::fake();
    $user = relDonoComSaldo(100);
    $svc = app(RelatorioPedidoService::class);

    $a = $svc->abrir($user, $user, relDadosCnpj());
    $b = $svc->abrir($user, $user, relDadosCnpj());

    expect($b->id)->toBe($a->id)
        ->and(RelatorioPedido::count())->toBe(1)
        ->and(round(app(SaldoService::class)->getBalance($user->fresh()), 2))->toBe(61.0);
});

it('saldo insuficiente não cria pedido nem despacha', function () {
    Queue::fake();
    $user = relDonoComSaldo(10);

    expect(fn () => app(RelatorioPedidoService::class)->abrir($user, $user, relDadosCnpj()))
        ->toThrow(RuntimeException::class, 'saldo_insuficiente');

    expect(RelatorioPedido::count())->toBe(0);
    Queue::assertNothingPushed();
});

it('estorno total devolve o valor uma vez só', function () {
    Queue::fake();
    $user = relDonoComSaldo(100);
    $svc = app(RelatorioPedidoService::class);
    $pedido = $svc->abrir($user, $user, relDadosCnpj());

    $svc->estornarTotal($pedido, 'teste');
    $svc->estornarTotal($pedido->fresh(), 'teste');

    expect(round(app(SaldoService::class)->getBalance($user->fresh()), 2))->toBe(100.0)
        ->and($pedido->fresh()->estornado_em)->not->toBeNull();
});

it('reaproveita o cadastro existente do documento', function () {
    Queue::fake();
    $user = relDonoComSaldo(100);
    $cliente = \App\Models\Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => '00000000000191', 'razao_social' => 'BANCO DO BRASIL SA', 'ativo' => true]);

    $pedido = app(RelatorioPedidoService::class)->abrir($user, $user, relDadosCnpj());

    expect($pedido->alvo_tipo)->toBe('cliente')->and($pedido->alvo_id)->toBe($cliente->id);
});
