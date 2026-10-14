<?php

use App\Models\AccountSubscription;
use App\Models\SaldoTransacao;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\SaldoService;
use App\Services\Subscription\ConcederSaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.mercadopago.access_token' => 'TEST-token',
        'services.mercadopago.base_url' => 'https://api.mercadopago.com',
        'services.mercadopago.preapproval_teto_centavos' => 400000,
    ]);
    (new Database\Seeders\SubscriptionPlanSeeder)->run();

    // Saldo incluso CRAVADO (essencial 35, profissional 80): a suíte mede a aritmética de
    // proration, não a tabela comercial — que mudou em 2026-08-17 e volta a mudar.
    SubscriptionPlan::where('codigo', 'essencial')->update(['creditos_inclusos' => 35.00]);
    SubscriptionPlan::where('codigo', 'profissional')->update(['creditos_inclusos' => 80.00]);
});

it('a troca grava o marker de proration com a fração restante do ciclo', function () {
    SubscriptionPlan::where('codigo', 'essencial')->update(['mp_preapproval_plan_id_mensal' => 'PLAN-ESS-MES']);
    SubscriptionPlan::where('codigo', 'profissional')->update(['mp_preapproval_plan_id_mensal' => 'PLAN-PRO-MES']);

    $essencial = SubscriptionPlan::where('codigo', 'essencial')->first();
    $user = User::factory()->create();
    $sub = AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => $essencial->id,
        'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal',
        'mp_preapproval_id' => 'PRE-OLD',
        'creditos_inclusos_saldo' => 35,
        // ciclo de 30 dias, 20 restantes → fração ≈ 0,667
        'ultimo_grant_em' => now()->subDays(10),
        'proximo_grant_em' => now()->addDays(20),
    ]);
    actingAs($user);

    Http::fake([
        'api.mercadopago.com/preapproval/PRE-OLD' => Http::response(['id' => 'PRE-OLD', 'status' => 'cancelled'], 200),
        'api.mercadopago.com/preapproval' => Http::response(['id' => 'PRE-NEW', 'status' => 'pending'], 201),
    ]);

    postJson(route('app.assinatura.trocar'), [
        'plano' => 'profissional', 'ciclo' => 'mensal', 'token' => 'card-token',
    ])->assertOk();

    $marker = $sub->fresh()->proration_pendente;
    expect($marker)->toBeArray();
    expect((float) $marker['fracao_restante'])->toBeGreaterThan(0.6)->toBeLessThan(0.72);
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

it('sem ciclo ancorado (nunca concedido) a troca não grava marker', function () {
    SubscriptionPlan::where('codigo', 'essencial')->update(['mp_preapproval_plan_id_mensal' => 'PLAN-ESS-MES']);
    SubscriptionPlan::where('codigo', 'profissional')->update(['mp_preapproval_plan_id_mensal' => 'PLAN-PRO-MES']);
    $ess = SubscriptionPlan::where('codigo', 'essencial')->first();

    $user = User::factory()->create();
    $sub = AccountSubscription::create([
        'user_id' => $user->id, 'subscription_plan_id' => $ess->id,
        'status' => AccountSubscription::STATUS_ATIVA, 'ciclo' => 'mensal',
        'mp_preapproval_id' => 'PRE-OLD', 'creditos_inclusos_saldo' => 35,
        // sem ultimo_grant_em / iniciada_em / proximo_grant_em
    ]);
    actingAs($user);
    Http::fake([
        'api.mercadopago.com/preapproval/PRE-OLD' => Http::response(['id' => 'PRE-OLD', 'status' => 'cancelled'], 200),
        'api.mercadopago.com/preapproval' => Http::response(['id' => 'PRE-NEW', 'status' => 'pending'], 201),
    ]);

    postJson(route('app.assinatura.trocar'), ['plano' => 'profissional', 'ciclo' => 'mensal', 'token' => 't'])->assertOk();

    expect($sub->fresh()->proration_pendente)->toBeNull();
});

it('falha ao criar a nova preapproval restaura o snapshot e não deixa marker', function () {
    SubscriptionPlan::where('codigo', 'essencial')->update(['mp_preapproval_plan_id_mensal' => 'PLAN-ESS-MES']);
    SubscriptionPlan::where('codigo', 'profissional')->update(['mp_preapproval_plan_id_mensal' => 'PLAN-PRO-MES']);
    $ess = SubscriptionPlan::where('codigo', 'essencial')->first();

    $user = User::factory()->create();
    $sub = AccountSubscription::create([
        'user_id' => $user->id, 'subscription_plan_id' => $ess->id,
        'status' => AccountSubscription::STATUS_ATIVA, 'ciclo' => 'mensal',
        'mp_preapproval_id' => 'PRE-OLD', 'creditos_inclusos_saldo' => 35,
        'ultimo_grant_em' => now()->subDays(10), 'proximo_grant_em' => now()->addDays(20),
    ]);
    actingAs($user);
    // MP não devolve id → CriarAssinatura lança RuntimeException
    Http::fake(['api.mercadopago.com/preapproval' => Http::response(['status' => 'error'], 500)]);

    postJson(route('app.assinatura.trocar'), ['plano' => 'profissional', 'ciclo' => 'mensal', 'token' => 't'])
        ->assertStatus(422);

    $sub->refresh();
    expect($sub->subscription_plan_id)->toBe($ess->id); // restaurado
    expect($sub->status)->toBe(AccountSubscription::STATUS_ATIVA);
    expect($sub->proration_pendente)->toBeNull(); // marker limpo no restore
});

it('trocar um contrato legado por investigativo não conserva o saldo mensal antigo', function (string $codigo) {
    $user = User::factory()->create();
    $destino = SubscriptionPlan::where('codigo', $codigo)->firstOrFail();
    $destino->update(['mp_preapproval_plan_id_mensal' => 'PLAN-INV-MES']);
    $sub = AccountSubscription::create([
        'user_id' => $user->id, 'subscription_plan_id' => SubscriptionPlan::where('codigo', 'essencial')->value('id'),
        'status' => 'ativa', 'ciclo' => 'mensal', 'mp_preapproval_id' => 'PRE-OLD',
        'saldo_mensal_contratado' => 160, 'ultimo_grant_em' => now()->subDays(15), 'proximo_grant_em' => now()->addDays(15),
    ]);
    Http::fake([
        'api.mercadopago.com/preapproval/PRE-OLD' => Http::response(['id' => 'PRE-OLD', 'status' => 'cancelled']),
        'api.mercadopago.com/preapproval' => Http::response(['id' => 'PRE-NEW'], 201),
    ]);

    actingAs($user);
    postJson(route('app.assinatura.trocar'), ['plano' => $codigo, 'ciclo' => 'mensal', 'token' => 't'])->assertOk();
    expect($sub->fresh()->saldoMensalDevido())->toBe(0.0);
    $sub->refresh()->update(['status' => 'ativa']);
    app(ConcederSaldoService::class)->conceder($sub);
    app(ConcederSaldoService::class)->conceder($sub); // Renovação também deve conceder R$ 0.
    expect(SaldoTransacao::where('user_id', $user->id)->where('amount', '>', 0)->count())->toBe(0);
})->with(['investigacao_50', 'investigacao_100', 'investigacao_ilimitado']);

it('mudar só o ciclo do mesmo plano preserva o saldo mensal legado contratado', function () {
    $user = User::factory()->create();
    $plano = SubscriptionPlan::where('codigo', 'essencial')->firstOrFail();
    $plano->update(['mp_preapproval_plan_id_anual' => 'PLAN-ESS-ANO']);
    $sub = AccountSubscription::create([
        'user_id' => $user->id, 'subscription_plan_id' => $plano->id, 'status' => 'ativa',
        'ciclo' => 'mensal', 'mp_preapproval_id' => 'PRE-OLD', 'saldo_mensal_contratado' => 160,
    ]);
    Http::fake([
        'api.mercadopago.com/preapproval/PRE-OLD' => Http::response(['id' => 'PRE-OLD', 'status' => 'cancelled']),
        'api.mercadopago.com/preapproval' => Http::response(['id' => 'PRE-NEW'], 201),
    ]);
    actingAs($user);
    postJson(route('app.assinatura.trocar'), ['plano' => 'essencial', 'ciclo' => 'anual', 'token' => 't'])->assertOk();
    expect($sub->fresh()->saldoMensalDevido())->toBe(160.0)
        ->and($sub->fresh()->ciclo)->toBe('anual');
});

it('falha na troca para investigativo restaura inclusive o saldo mensal contratado', function () {
    $user = User::factory()->create();
    SubscriptionPlan::where('codigo', 'investigacao_50')->update(['mp_preapproval_plan_id_mensal' => 'PLAN-INV-MES']);
    $origem = SubscriptionPlan::where('codigo', 'essencial')->firstOrFail();
    $sub = AccountSubscription::create([
        'user_id' => $user->id, 'subscription_plan_id' => $origem->id, 'status' => 'ativa',
        'ciclo' => 'mensal', 'mp_preapproval_id' => 'PRE-OLD', 'saldo_mensal_contratado' => 160,
    ]);
    Http::fake(['api.mercadopago.com/preapproval' => Http::response(['status' => 'error'], 500)]);
    actingAs($user);
    postJson(route('app.assinatura.trocar'), ['plano' => 'investigacao_50', 'ciclo' => 'mensal', 'token' => 't'])->assertStatus(422);
    expect($sub->fresh()->saldoMensalDevido())->toBe(160.0)
        ->and($sub->fresh()->subscription_plan_id)->toBe($origem->id)
        ->and($sub->fresh()->mp_preapproval_id)->toBe('PRE-OLD')
        ->and($sub->fresh()->status)->toBe('ativa');
    Http::assertSentCount(1);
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
