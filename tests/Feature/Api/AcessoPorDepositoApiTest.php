<?php

use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\SaldoService;
use App\Support\AcessoApi;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Integrador não quer mensalidade (2026-10-14): o DEPÓSITO pago acumulado da conta abre o gate de
 * PLANO, como o pré-pago da InfoSimples e da Direct Data. A assinatura continua abrindo também — e
 * a liberação manual continua exigida nos dois caminhos.
 *
 * 🔴 Só dinheiro que entrou de verdade conta: a mesma régua de `userHasFirstPurchase` (`purchase`),
 * menos o que o Mercado Pago estornou (`purchase_refund`). Trial, bônus e crédito manual ficam de
 * fora — senão um crédito de cortesia abriria a porta que cobra.
 */
function contaGratuitaComDeposito(float $deposito, bool $liberada = true): array
{
    $owner = User::factory()->create(['empresa' => 'Integrador']);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;

    if ($liberada) {
        $conta->forceFill(['api_liberada_em' => now()])->save();
    }

    if ($deposito > 0) {
        app(SaldoService::class)->add($owner, $deposito, type: 'purchase', description: 'Depósito');
    }

    return [$conta->refresh(), $owner];
}

beforeEach(function () {
    config(['api.deposito_minimo' => 500.0, 'api.piloto_contas' => []]);
});

it('conta Gratuita com R$ 500 depositados usa a API sem assinar', function () {
    [$conta] = contaGratuitaComDeposito(500.0);

    expect(AcessoApi::bloqueio($conta))->toBeNull();
});

it('os depósitos somam entre si', function () {
    [$conta, $owner] = contaGratuitaComDeposito(300.0);
    expect(AcessoApi::bloqueio($conta))->toBe(AcessoApi::BLOQUEIO_PLANO);

    app(SaldoService::class)->add($owner, 200.0, type: 'purchase', description: 'Segundo depósito');

    expect(AcessoApi::bloqueio($conta))->toBeNull();
});

it('um centavo abaixo do mínimo não abre', function () {
    [$conta] = contaGratuitaComDeposito(499.99);

    expect(AcessoApi::bloqueio($conta))->toBe(AcessoApi::BLOQUEIO_PLANO);
});

it('crédito manual, bônus e trial não contam como depósito', function () {
    [$conta, $owner] = contaGratuitaComDeposito(0.0);

    app(SaldoService::class)->add($owner, 1000.0, type: 'manual_add', description: 'Cortesia');
    app(SaldoService::class)->add($owner, 1000.0, type: 'bonus', description: 'Bônus');

    expect(AcessoApi::bloqueio($conta))->toBe(AcessoApi::BLOQUEIO_PLANO);
});

it('compra estornada no Mercado Pago sai da soma', function () {
    [$conta, $owner] = contaGratuitaComDeposito(500.0);
    $origem = SaldoTransacao::where('user_id', $owner->id)->where('type', 'purchase')->firstOrFail();

    app(SaldoService::class)->estornarCompra($owner, 100.0, 'Chargeback', $origem);

    expect(AcessoApi::depositado($owner))->toBe(400.0)
        ->and(AcessoApi::bloqueio($conta))->toBe(AcessoApi::BLOQUEIO_PLANO);
});

it('o depósito não dispensa a liberação manual', function () {
    [$conta] = contaGratuitaComDeposito(1000.0, liberada: false);

    expect(AcessoApi::bloqueio($conta))->toBe(AcessoApi::BLOQUEIO_LIBERACAO);
});

it('mínimo zero desliga o caminho do depósito', function () {
    config(['api.deposito_minimo' => 0]);
    [$conta] = contaGratuitaComDeposito(5000.0);

    expect(AcessoApi::bloqueio($conta))->toBe(AcessoApi::BLOQUEIO_PLANO);
});

it('a mensagem de bloqueio por plano diz as duas portas, com o valor do config', function () {
    config(['api.deposito_minimo' => 750.0]);

    expect(AcessoApi::mensagem(AcessoApi::BLOQUEIO_PLANO))
        ->toContain('Profissional')
        ->toContain('R$ 750,00');
});
