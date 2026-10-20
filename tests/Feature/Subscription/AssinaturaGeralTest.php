<?php

use App\Models\AccountSubscription;
use App\Models\SaldoTransacao;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Assinatura independente de gateway: concessão mensal do scheduler, cancelar sem assinatura e
 * os CTAs da vitrine. Vinha de `tests/Feature/MercadoPago/AssinaturaRecorrenteTest.php`.
 */
beforeEach(function () {
    Http::preventStrayRequests();
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    SubscriptionPlan::where('codigo', 'essencial')->update(['creditos_inclusos' => 35.00]);
});

it('scheduler concede saldo só de assinaturas ativas com proximo_grant vencido (idempotente)', function () {
    $plan = SubscriptionPlan::where('codigo', 'essencial')->first();

    $userVencido = User::factory()->create(['credits' => 0]);
    AccountSubscription::create([
        'user_id' => $userVencido->id, 'subscription_plan_id' => $plan->id,
        'status' => AccountSubscription::STATUS_ATIVA, 'ciclo' => 'mensal',
        'creditos_inclusos_saldo' => 0, 'proximo_grant_em' => now()->subDay(),
    ]);

    $userFuturo = User::factory()->create(['credits' => 0]);
    AccountSubscription::create([
        'user_id' => $userFuturo->id, 'subscription_plan_id' => $plan->id,
        'status' => AccountSubscription::STATUS_ATIVA, 'ciclo' => 'mensal',
        'creditos_inclusos_saldo' => 0, 'proximo_grant_em' => now()->addDays(10),
    ]);

    $userInadimplente = User::factory()->create(['credits' => 0]);
    AccountSubscription::create([
        'user_id' => $userInadimplente->id, 'subscription_plan_id' => $plan->id,
        'status' => AccountSubscription::STATUS_INADIMPLENTE, 'ciclo' => 'mensal',
        'creditos_inclusos_saldo' => 0, 'proximo_grant_em' => now()->subDay(),
    ]);

    $this->artisan('assinatura:conceder-saldo')->assertExitCode(0);

    expect($userVencido->fresh()->credits)->toBe(35.0);     // concedeu
    expect($userFuturo->fresh()->credits)->toBe(0.0);        // ainda não vence
    expect($userInadimplente->fresh()->credits)->toBe(0.0);  // não ativa

    // Re-rodar não concede de novo (proximo_grant avançou pro futuro).
    $this->artisan('assinatura:conceder-saldo')->assertExitCode(0);
    expect($userVencido->fresh()->credits)->toBe(35.0);
    expect(SaldoTransacao::where('type', 'subscription_credit')->count())->toBe(1);
});

it('cancelar sem assinatura ativa retorna 422', function () {
    $user = User::factory()->create();
    actingAs($user);
    Http::fake();
    postJson(route('app.assinatura.cancelar'))->assertStatus(422);
    Http::assertNothingSent();
});

it('a página /app/planos mostra CTAs de upgrade/downgrade e "Voltar pro Free" quando há assinatura ativa', function () {
    $profissional = SubscriptionPlan::where('codigo', 'profissional')->first();

    $user = User::factory()->create();
    AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => $profissional->id,
        'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal',
        'asaas_subscription_id' => 'sub_view',
    ]);
    actingAs($user);

    $html = get('/app/planos')->assertOk()->getContent();

    expect($html)->toContain('data-modo="trocar"');
    expect($html)->toContain('Fazer upgrade');    // escritório (ordem > profissional)
    expect($html)->toContain('Fazer downgrade');  // essencial (ordem < profissional)
    expect($html)->toContain('id="assinatura-cancelar"'); // Cancelamento disponível no resumo da assinatura
    expect($html)->toContain('__TROCAR_URL');
});
