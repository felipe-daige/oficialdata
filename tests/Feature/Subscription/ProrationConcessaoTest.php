<?php

use App\Models\AccountSubscription;
use App\Models\SaldoTransacao;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\SaldoService;
use App\Services\Subscription\ConcederSaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Concessão pro-rata depois de uma troca de plano (`proration_pendente`, gravado hoje pelo
 * `ProcessarCobrancaAsaas`). Vinha de `tests/Feature/MercadoPago/ProrationTrocaTest.php`, que
 * testava também a troca pelo Mercado Pago (removido em 2026-10-20).
 */
beforeEach(function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();

    // Saldo incluso CRAVADO (essencial 35, profissional 80): a suíte mede a aritmética de
    // proration, não a tabela comercial.
    SubscriptionPlan::where('codigo', 'essencial')->update(['creditos_inclusos' => 35.00]);
    SubscriptionPlan::where('codigo', 'profissional')->update(['creditos_inclusos' => 80.00]);
});

it('a 1ª concessão pós-troca expira o incluso antigo pro-rata e concede o novo pro-rata', function () {
    $prof = SubscriptionPlan::where('codigo', 'profissional')->first(); // R$ 80 inclusos
    $user = User::factory()->create();
    app(SaldoService::class)->add($user, 35, 'subscription_credit');

    $sub = AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => $prof->id,
        'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal',
        'creditos_inclusos_saldo' => 35,
        'proration_pendente' => ['fracao_restante' => 0.5],
    ]);

    app(ConcederSaldoService::class)->conceder($sub);

    $user->refresh();
    $sub->refresh();

    // expira 17,50 (35×0,5) e concede 40 (80×0,5) → 35 − 17,50 + 40 = 57,50
    expect($user->credits)->toBe(57.5);
    expect($sub->creditos_inclusos_saldo)->toBe(57.5);
    expect($sub->proration_pendente)->toBeNull();
    expect(SaldoTransacao::where('user_id', $user->id)->where('type', 'subscription_proration')->count())->toBe(2);
});

it('proration de downgrade concede menos (novo tier menor que o antigo)', function () {
    $ess = SubscriptionPlan::where('codigo', 'essencial')->first(); // destino: R$ 35 inclusos
    $user = User::factory()->create();
    app(SaldoService::class)->add($user, 80, 'subscription_credit'); // vinha do profissional

    $sub = AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => $ess->id,
        'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal',
        'creditos_inclusos_saldo' => 80,
        'proration_pendente' => ['fracao_restante' => 0.5],
    ]);

    app(ConcederSaldoService::class)->conceder($sub);

    $user->refresh();
    // expira 40 (80×0,5) e concede 17,50 (35×0,5) → 80 − 40 + 17,50 = 57,50
    expect($user->credits)->toBe(57.5);
    expect($sub->fresh()->proration_pendente)->toBeNull();
});

it('a expiração pro-rata é limitada ao saldo real (usuário já gastou parte)', function () {
    $prof = SubscriptionPlan::where('codigo', 'profissional')->first(); // R$ 80
    $user = User::factory()->create();
    app(SaldoService::class)->add($user, 10, 'subscription_credit'); // bucket 35 mas só 10 sobrou

    $sub = AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => $prof->id,
        'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal',
        'creditos_inclusos_saldo' => 35,
        'proration_pendente' => ['fracao_restante' => 0.5],
    ]);

    app(ConcederSaldoService::class)->conceder($sub);

    // expira min(17,50, 10)=10 → 0; concede 40 → 40
    expect($user->refresh()->credits)->toBe(40.0);
});

it('concessão normal sem marker concede o mensal cheio (rollover cap)', function () {
    $ess = SubscriptionPlan::where('codigo', 'essencial')->first(); // R$ 35 inclusos
    $user = User::factory()->create();

    $sub = AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => $ess->id,
        'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal',
        'creditos_inclusos_saldo' => 0,
    ]);

    app(ConcederSaldoService::class)->conceder($sub, primeiraComoCompra: true);

    $user->refresh();
    expect($user->credits)->toBe(35.0);
    expect(SaldoTransacao::where('user_id', $user->id)->where('type', 'purchase')->count())->toBe(1);
    expect(SaldoTransacao::where('user_id', $user->id)->where('type', 'subscription_proration')->count())->toBe(0);
});
