<?php

use App\Actions\MercadoPago\AtivarAssinaturaMercadoPago;
use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.mercadopago.access_token' => 'TEST-token',
        'services.mercadopago.base_url' => 'https://api.mercadopago.com',
    ]);
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
});

function ofertaExclusiva(int $userId, string $plano = 'corporativo'): void
{
    config(['services.mercadopago.ofertas_exclusivas' => [
        'PLAN-OFERTA' => ['user_id' => $userId, 'plano' => $plano],
    ]]);
}

function preapprovalDaOferta(string $id, string $status, string $planId = 'PLAN-OFERTA'): void
{
    Http::fake([
        "api.mercadopago.com/preapproval/{$id}" => Http::response([
            'id' => $id,
            'status' => $status,
            'preapproval_plan_id' => $planId,
            'payer_email' => 'outro-email@pagador.com',
        ], 200),
    ]);
}

it('preapproval authorized de oferta exclusiva assina a conta no plano da oferta, mesmo com outro e-mail pagador', function () {
    $dona = User::factory()->create();
    $personalizado = SubscriptionPlan::firstOrCreate(['codigo' => 'personalizado'], [
        'nome' => 'Personalizado', 'preco_mensal_centavos' => 0, 'preco_anual_centavos' => 0,
        'creditos_inclusos' => 0, 'faixa_slug' => 'z', 'is_active' => false, 'ordem' => 99,
    ]);
    AccountSubscription::create([
        'user_id' => $dona->id,
        'subscription_plan_id' => $personalizado->id,
        'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal',
        'iniciada_em' => now()->subMonth(),
        'acordo_personalizado' => ['rotulo' => 'Cortesia', 'modo_consultas' => 'cortesia'],
    ]);
    ofertaExclusiva($dona->id);
    preapprovalDaOferta('PRE-OF', 'authorized');

    $sub = (new AtivarAssinaturaMercadoPago)->execute('PRE-OF');

    expect($sub)->not->toBeNull();
    $sub = AccountSubscription::where('user_id', $dona->id)->first();
    expect($sub->plan->codigo)->toBe('corporativo')
        ->and($sub->status)->toBe(AccountSubscription::STATUS_ATIVA)
        ->and($sub->mp_preapproval_id)->toBe('PRE-OF')
        ->and($sub->acordo_personalizado)->toBeNull()
        ->and($sub->vigente())->toBeTrue();
});

it('cancelamento posterior derruba o plano da oferta', function () {
    $dona = User::factory()->create();
    ofertaExclusiva($dona->id);
    Http::fake(['api.mercadopago.com/preapproval/PRE-OF' => Http::sequence()
        ->push(['id' => 'PRE-OF', 'status' => 'authorized', 'preapproval_plan_id' => 'PLAN-OFERTA'])
        ->push(['id' => 'PRE-OF', 'status' => 'cancelled', 'preapproval_plan_id' => 'PLAN-OFERTA']),
    ]);
    (new AtivarAssinaturaMercadoPago)->execute('PRE-OF');
    (new AtivarAssinaturaMercadoPago)->execute('PRE-OF');

    expect(AccountSubscription::where('user_id', $dona->id)->first()->status)
        ->toBe(AccountSubscription::STATUS_CANCELADA);
});

it('preapproval pendente (checkout abandonado) não mexe na assinatura da conta', function () {
    $dona = User::factory()->create();
    ofertaExclusiva($dona->id);
    preapprovalDaOferta('PRE-OF', 'pending');

    expect((new AtivarAssinaturaMercadoPago)->execute('PRE-OF'))->toBeNull()
        ->and(AccountSubscription::where('user_id', $dona->id)->exists())->toBeFalse();
});

it('não sobrescreve outra cobrança recorrente já ativa da conta', function () {
    $dona = User::factory()->create();
    AccountSubscription::create([
        'user_id' => $dona->id,
        'subscription_plan_id' => SubscriptionPlan::where('codigo', 'essencial')->first()->id,
        'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal',
        'mp_preapproval_id' => 'PRE-ANTIGO',
    ]);
    ofertaExclusiva($dona->id);
    preapprovalDaOferta('PRE-OF', 'authorized');

    expect((new AtivarAssinaturaMercadoPago)->execute('PRE-OF'))->toBeNull()
        ->and(AccountSubscription::where('user_id', $dona->id)->first()->mp_preapproval_id)->toBe('PRE-ANTIGO');
});

it('plano do Mercado Pago fora da lista de ofertas segue ignorado', function () {
    $dona = User::factory()->create();
    ofertaExclusiva($dona->id);
    preapprovalDaOferta('PRE-X', 'authorized', 'PLAN-DESCONHECIDO');

    expect((new AtivarAssinaturaMercadoPago)->execute('PRE-X'))->toBeNull()
        ->and(AccountSubscription::where('user_id', $dona->id)->exists())->toBeFalse();
});

it('oferta Parceiro mantém custo, cotas próprias e exceções no pagamento e no reenvio', function () {
    $dona = User::factory()->create();
    (new Database\Seeders\PlanoPersonalizadoSeeder)->run();
    AccountSubscription::create([
        'user_id' => $dona->id, 'subscription_plan_id' => SubscriptionPlan::where('codigo', 'personalizado')->value('id'),
        'status' => 'ativa', 'ciclo' => 'mensal', 'iniciada_em' => now()->subMonth(),
        'acordo_personalizado' => ['modo_consultas' => 'custo', 'termina_em' => now()->addDay()->toIso8601String(),
            'fontes' => ['cenprot_protestos' => ['modo' => 'fixo', 'valor' => 2.12]]],
    ]);
    config(['services.mercadopago.ofertas_exclusivas.PLAN-OFERTA' => [
        'user_id' => $dona->id, 'plano' => 'personalizado', 'oferta' => 'parceiro_brasil_salomao',
    ]]);
    Http::fake(['api.mercadopago.com/preapproval/PRE-PAR' => Http::response([
        'id' => 'PRE-PAR', 'status' => 'authorized', 'preapproval_plan_id' => 'PLAN-OFERTA',
        'auto_recurring' => ['transaction_amount' => 699, 'currency_id' => 'BRL', 'frequency' => 1, 'frequency_type' => 'months'],
    ])]);
    $sub = (new AtivarAssinaturaMercadoPago)->execute('PRE-PAR');
    $antes = $sub->acordo_personalizado;
    (new AtivarAssinaturaMercadoPago)->execute('PRE-PAR');
    expect($sub->plan->codigo)->toBe('personalizado')
        ->and($sub->acordo_personalizado['cotas']['consultas_inclusas_mes'])->toBe(300)
        ->and($sub->acordo_personalizado['cotas']['processos_monitorados_inclusos'])->toBe(250)
        ->and($sub->acordo_personalizado['modo_consultas'])->toBe('custo')
        ->and($sub->acordo_personalizado['custo_com_impostos'])->toBeTrue()
        ->and($sub->acordo_personalizado['mensalidade_centavos'])->toBe(69900)
        ->and($sub->acordo_personalizado['termina_em'])->toBeNull()
        ->and($sub->acordo_personalizado['fontes']['cenprot_protestos']['valor'])->toBe(2.12)
        ->and($sub->fresh()->acordo_personalizado)->toBe($antes)
        ->and($dona->fresh()->credits)->toBe(0.0);
});

it('oferta negociada com valor ou ciclo diferente não altera a conta', function ($valor, $moeda, $frequencia) {
    $dona = User::factory()->create();
    (new Database\Seeders\PlanoPersonalizadoSeeder)->run();
    config(['services.mercadopago.ofertas_exclusivas.PLAN-OFERTA' => [
        'user_id' => $dona->id, 'plano' => 'personalizado', 'oferta' => 'parceiro_brasil_salomao',
    ]]);
    Http::fake(['api.mercadopago.com/preapproval/PRE-PAR' => Http::response([
        'id' => 'PRE-PAR', 'status' => 'authorized', 'preapproval_plan_id' => 'PLAN-OFERTA',
        'auto_recurring' => ['transaction_amount' => $valor, 'currency_id' => $moeda, 'frequency' => $frequencia, 'frequency_type' => 'months'],
    ])]);
    expect((new AtivarAssinaturaMercadoPago)->execute('PRE-PAR'))->toBeNull()
        ->and(AccountSubscription::where('user_id', $dona->id)->exists())->toBeFalse();
})->with([[899, 'BRL', 1], [699, 'USD', 1], [699, 'BRL', 12]]);
