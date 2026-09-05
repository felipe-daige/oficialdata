<?php

use App\Models\User;
use App\Services\SaldoService;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

// Regressão da re-base R$ (2026-07-15): trial_credits_remaining virou R$ float.
// O `(int)` no deduct zerava saldos de trial abaixo de R$ 1 → o consumo do trial
// não decrementava e a expiração double-contava saldo já gasto.
it('decrementa trial_credits_remaining abaixo de R$ 1 ao descontar (não trava por (int))', function () {
    $user = User::factory()->create([
        'credits' => 0.50,
        'trial_credits_remaining' => 0.50,
        'trial_credits_granted' => 20.00,
    ]);

    $ok = app(SaldoService::class)->deduct($user, 0.20, 'consulta_lote');

    expect($ok)->toBeTrue();
    $fresh = $user->fresh();
    expect($fresh->credits)->toBe(0.30);
    // O bug travava isto em 0.50; com o fix decrementa junto com o saldo.
    expect($fresh->trial_credits_remaining)->toBe(0.30);
});

it('consome o trial na mesma proporção do débito quando o saldo é fracionário', function () {
    $user = User::factory()->create([
        'credits' => 10.00,
        'trial_credits_remaining' => 0.90,
    ]);

    app(SaldoService::class)->deduct($user, 0.40, 'consulta_lote');

    $fresh = $user->fresh();
    expect($fresh->credits)->toBe(9.60);
    expect($fresh->trial_credits_remaining)->toBe(0.50);
});

// Regressão 2026-08-21 (conta fabiana@langeconti.com.br): o débito comia o trial, o estorno
// devolvia só `credits`. R$ 3,00 estornados deixaram credits=16,95 e trial_remaining=13,95 —
// a faixa do dashboard mostrava R$ 13,95 de saldo de teste com R$ 16,95 em caixa.
it('estorno devolve o saldo de teste que o débito consumiu', function () {
    $user = User::factory()->create([
        'credits' => 20.00,
        'trial_used' => true,
        'trial_started_at' => now()->subDay(),
        'trial_expires_at' => now()->addDays(29),
        'trial_credits_granted' => 20.00,
        'trial_credits_remaining' => 20.00,
    ]);

    $saldo = app(SaldoService::class);
    $saldo->deduct($user, 3.00, 'consulta_lote');
    $saldo->add($user, 3.00, 'consulta_refund');

    $fresh = $user->fresh();
    expect($fresh->credits)->toBe(20.00);
    expect($fresh->trial_credits_remaining)->toBe(20.00);
});

it('estorno não repõe mais trial do que foi concedido', function () {
    $user = User::factory()->create([
        'credits' => 100.00,
        'trial_used' => true,
        'trial_started_at' => now()->subDay(),
        'trial_expires_at' => now()->addDays(29),
        'trial_credits_granted' => 20.00,
        'trial_credits_remaining' => 18.00,
    ]);

    app(SaldoService::class)->add($user, 50.00, 'consulta_refund');

    $fresh = $user->fresh();
    expect($fresh->credits)->toBe(150.00);
    expect($fresh->trial_credits_remaining)->toBe(20.00);
});

it('compra não repõe saldo de teste', function () {
    $user = User::factory()->create([
        'credits' => 5.00,
        'trial_used' => true,
        'trial_started_at' => now()->subDay(),
        'trial_expires_at' => now()->addDays(29),
        'trial_credits_granted' => 20.00,
        'trial_credits_remaining' => 5.00,
    ]);

    app(SaldoService::class)->add($user, 100.00, 'purchase');

    $fresh = $user->fresh();
    expect($fresh->credits)->toBe(105.00);
    expect($fresh->trial_credits_remaining)->toBe(5.00);
});

it('estorno depois do trial vencido não ressuscita saldo promocional', function () {
    $user = User::factory()->create([
        'credits' => 10.00,
        'trial_used' => true,
        'trial_started_at' => now()->subDays(40),
        'trial_expires_at' => now()->subDay(),
        'trial_credits_granted' => 20.00,
        'trial_credits_remaining' => 0.00,
        'trial_credits_expired' => 8.00,
    ]);

    app(SaldoService::class)->add($user, 3.00, 'consulta_refund');

    $fresh = $user->fresh();
    expect($fresh->credits)->toBe(13.00);
    expect($fresh->trial_credits_remaining)->toBe(0.00);
});
