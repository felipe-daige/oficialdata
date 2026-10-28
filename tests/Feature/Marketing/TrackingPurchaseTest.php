<?php

use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\SaldoService;
use App\Support\Tracking\EventosDeConversao;
use Illuminate\Support\Facades\Cache;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * A compra é o único evento de conversão que NÃO nasce numa requisição do usuário: quem a confirma
 * é o webhook do Asaas, sem sessão e sem navegador. Estes testes cobrem a fila que leva o evento
 * até a próxima página que a pessoa abrir.
 */
it('enfileira a compra quando entra dinheiro, e não quando entra qualquer outro crédito', function () {
    $user = User::factory()->create();

    app(SaldoService::class)->add($user, 49.90, 'purchase', 'Compra de saldo');

    $this->actingAs($user);

    expect(EventosDeConversao::pendentes())->toBe([
        ['name' => 'purchase', 'params' => ['value' => 49.9, 'currency' => 'BRL']],
    ]);

    // Consumido: a mesma compra não pode ser contada duas vezes porque a pessoa abriu duas páginas.
    expect(EventosDeConversao::pendentes())->toBe([]);

    app(SaldoService::class)->add($user, 30.0, 'manual_add', 'Ajuste do admin');
    app(SaldoService::class)->add($user, 10.0, 'refund', 'Estorno de consulta');

    expect(EventosDeConversao::pendentes())->toBe([]);
});

it('junta a compra ao evento da própria requisição, sem perder nenhum dos dois', function () {
    $user = User::factory()->create();
    app(SaldoService::class)->add($user, 100.0, 'purchase', 'Compra de saldo');

    $this->actingAs($user);
    session()->put('tracking_events', [['name' => 'trial_start']]);

    expect(array_column(EventosDeConversao::pendentes(), 'name'))->toBe(['trial_start', 'purchase']);
});

it('enfileira na CONTA, então o membro que abrir a página também dispara a compra do titular', function () {
    $dono = User::factory()->create();
    $membro = User::factory()->create();
    app(AccountService::class)->ensureForOwner($dono)
        ->account->members()->create(['user_id' => $membro->id, 'papel' => 'operador']);

    app(SaldoService::class)->add($membro, 20.0, 'purchase', 'Compra de saldo');

    $this->actingAs($membro);
    expect(EventosDeConversao::pendentes())->toBe([
        ['name' => 'purchase', 'params' => ['value' => 20.0, 'currency' => 'BRL']],
    ]);
});

it('não derruba o crédito quando o cache falha — medição perdida não vira dinheiro perdido', function () {
    $user = User::factory()->create();
    Cache::shouldReceive('put')->andThrow(new RuntimeException('cache fora do ar'));

    app(SaldoService::class)->add($user, 75.0, 'purchase', 'Compra de saldo');

    expect((float) $user->fresh()->credits)->toBe(75.0);
});
