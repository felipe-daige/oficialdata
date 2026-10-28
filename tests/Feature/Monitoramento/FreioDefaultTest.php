<?php

use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function usuarioComPlanoMensalidade(float $mensalidade, ?float $limite): User
{
    $user = User::factory()->create();

    $plano = SubscriptionPlan::create([
        'codigo' => 'freio_'.uniqid(),
        'nome' => 'Plano freio',
        'preco_mensal_centavos' => (int) round($mensalidade * 100),
        'preco_anual_centavos' => 0,
        'creditos_inclusos' => 0,
        'faixa_slug' => 'free',
        'is_active' => true,
        'ordem' => 99,
    ]);

    AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => $plano->id,
        'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal',
        'limite_consumo_automatico' => $limite,
    ]);

    return $user;
}

function gastoDeMonitoramento(User $user, float $rs): void
{
    DB::table('credit_transactions')->insert([
        'user_id' => $user->id,
        'amount' => -$rs,
        'balance_after' => 0,
        'type' => 'monitoramento_assinatura',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('deriva o teto de 3x a mensalidade quando o campo e null', function () {
    // plano de R$ 109 => 3 x 109 = 327.00
    $user = usuarioComPlanoMensalidade(109.00, limite: null);

    expect(app(EntitlementService::class)->consumptionCap($user))->toBe(327.00);
});

it('mantem 0 explicito como SEM TETO, nao como bloqueio total', function () {
    $user = usuarioComPlanoMensalidade(109.00, limite: 0.0);
    $svc = app(EntitlementService::class);

    expect($svc->consumptionCap($user))->toBe(0.0)
        ->and($svc->monitoramentoCapEstourado($user, 9999.00))->toBeFalse();
});

it('respeita o teto explicito da conta acima do default', function () {
    $user = usuarioComPlanoMensalidade(109.00, limite: 1000.00);

    expect(app(EntitlementService::class)->consumptionCap($user))->toBe(1000.00);
});

it('usa o piso de 150 quando nao ha assinatura de plano ativa', function () {
    $user = User::factory()->create(); // sem AccountSubscription ativa

    expect(app(EntitlementService::class)->consumptionCap($user))->toBe(150.00);
});

it('usa o piso quando a mensalidade do plano e zero', function () {
    $user = usuarioComPlanoMensalidade(0.00, limite: null);

    expect(app(EntitlementService::class)->consumptionCap($user))->toBe(150.00);
});

it('nao adia o ciclo que empata exatamente com o teto', function () {
    $user = usuarioComPlanoMensalidade(109.00, limite: 300.00);
    gastoDeMonitoramento($user, 250.00);

    // 250 + 50 == 300 => passa; 250 + 50.01 > 300 => adia
    $svc = app(EntitlementService::class);
    expect($svc->monitoramentoCapEstourado($user, 50.00))->toBeFalse()
        ->and($svc->monitoramentoCapEstourado($user, 50.01))->toBeTrue();
});
