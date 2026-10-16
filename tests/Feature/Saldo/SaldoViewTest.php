<?php

use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

it('vende depósito livre, não pacote de recarga', function () {
    $user = User::factory()->create();
    actingAs($user);

    $html = get('/app/saldo')->assertOk()->getContent();

    // Os pacotes fixos morreram em 2026-08-19: todo degrau cai no mesmo checkout de valor livre.
    expect($html)->not->toContain('/app/checkout/business');
    expect($html)->not->toContain('/app/checkout/enterprise');
    expect($html)->toContain('/app/checkout/custom?amount=100');
    expect($html)->toContain('Outro valor');

    // Recarga automática e auto top-up pedem VALOR, não pacote.
    expect($html)->not->toContain('recarga-pacote');
    expect($html)->toContain('recarga-saldo-valor');
});

it('usa a validade do trial do config (não hardcoda 30 dias)', function () {
    config(['trial.validade_dias' => 60]);

    $user = User::factory()->create();
    actingAs($user);

    $html = get('/app/saldo')->assertOk()->getContent();

    expect($html)->toContain('expira em 60 dias');
    expect($html)->not->toContain('expira em 30 dias');
});
