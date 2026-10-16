<?php

use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Cancelar a assinatura mantém os benefícios até o fim do período já pago (decisão do dono,
 * 2026-10-16; Termos de Uso, cláusula de cancelamento). A cobrança recorrente sai do gateway na hora;
 * a conta fica `ativa` até `cancela_em` e `assinatura:encerrar-canceladas` encerra.
 */
const TOKEN_WEBHOOK_CANCELAMENTO = 'tok-webhook-cancelamento-0123456789abcd';

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'services.asaas.recebimento_ambiente' => 'producao',
        'services.asaas.api_key' => 'chave-prod',
        'services.asaas.webhook_token' => TOKEN_WEBHOOK_CANCELAMENTO,
        'services.mercadopago.access_token' => 'TEST-token',
        'services.mercadopago.webhook_secret' => 'webhook-secret-cancelamento',
        'services.mercadopago.base_url' => 'https://api.mercadopago.com',
    ]);
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    Carbon::setTestNow(Carbon::parse('2026-10-16 15:00:00'));
});

afterEach(fn () => Carbon::setTestNow());

function cfpAssinatura(User $user, array $a = []): AccountSubscription
{
    return AccountSubscription::create(array_replace([
        'user_id' => $user->id, 'subscription_plan_id' => SubscriptionPlan::where('codigo', 'essencial')->value('id'),
        'status' => 'ativa', 'ciclo' => 'mensal', 'iniciada_em' => now()->subDays(10),
        'renova_em' => Carbon::parse('2026-11-15 00:00:00'), 'asaas_subscription_id' => 'sub_c1',
        'proximo_grant_em' => Carbon::parse('2026-11-15 00:00:00'),
    ], $a));
}

it('cancelar remove a cobrança no Asaas e mantém o plano até o fim do período pago', function () {
    $user = User::factory()->create();
    $sub = cfpAssinatura($user);
    Http::fake(['*/v3/subscriptions/sub_c1' => Http::response(['deleted' => true, 'id' => 'sub_c1'])]);

    actingAs($user)->postJson('/app/assinatura/cancelar')->assertOk()
        ->assertJsonPath('cancela_em', '2026-11-15')
        ->assertJsonPath('mensagem', 'Assinatura cancelada. Os benefícios do plano seguem até 15/11/2026.');

    $sub->refresh();
    expect($sub->status)->toBe('ativa')->and($sub->cancela_em?->toDateString())->toBe('2026-11-15')
        ->and(app(EntitlementService::class)->planoContratado($user->fresh())->codigo)->toBe('essencial');
    Http::assertSent(fn ($req) => $req->method() === 'DELETE' && str_ends_with($req->url(), '/v3/subscriptions/sub_c1'));
});

it('o webhook da assinatura removida por nós não encerra antes da hora', function () {
    $user = User::factory()->create();
    $sub = cfpAssinatura($user, ['cancela_em' => Carbon::parse('2026-11-15 00:00:00')]);

    postJson('/api/asaas/webhook', ['event' => 'SUBSCRIPTION_DELETED', 'subscription' => ['id' => 'sub_c1']], ['asaas-access-token' => TOKEN_WEBHOOK_CANCELAMENTO])
        ->assertOk();

    expect($sub->fresh()->status)->toBe('ativa');
});

it('encerra no fim do período e só então', function () {
    $user = User::factory()->create();
    $sub = cfpAssinatura($user, ['cancela_em' => Carbon::parse('2026-11-15 00:00:00')]);
    $outra = cfpAssinatura(User::factory()->create(), ['asaas_subscription_id' => 'sub_c2']); // sem cancelamento

    $this->artisan('assinatura:encerrar-canceladas')->assertSuccessful();
    expect($sub->fresh()->status)->toBe('ativa');

    Carbon::setTestNow(Carbon::parse('2026-11-15 00:01:00'));
    $this->artisan('assinatura:encerrar-canceladas')->assertSuccessful();

    expect($sub->fresh()->status)->toBe('cancelada')->and($sub->fresh()->proximo_grant_em)->toBeNull()
        ->and($outra->fresh()->status)->toBe('ativa')
        ->and(app(EntitlementService::class)->planoContratado($user->fresh())->codigo)->not->toBe('essencial');
});

it('não concede a cota de um período que o cancelamento já encerrou', function () {
    $user = User::factory()->create(['credits' => 0]);
    $sub = cfpAssinatura($user, ['cancela_em' => Carbon::parse('2026-11-15 00:00:00'), 'proximo_grant_em' => Carbon::parse('2026-11-15 00:00:00')]);
    Carbon::setTestNow(Carbon::parse('2026-11-15 00:00:00'));

    $this->artisan('assinatura:conceder-saldo')->assertSuccessful();

    expect($sub->fresh()->ultimo_grant_em)->toBeNull();
});

it('plano anual cancelado segue recebendo as cotas mensais do ano já pago', function () {
    $user = User::factory()->create(['credits' => 0]);
    $sub = cfpAssinatura($user, [
        'ciclo' => 'anual', 'renova_em' => Carbon::parse('2027-06-01'), 'cancela_em' => Carbon::parse('2027-06-01'),
        'proximo_grant_em' => Carbon::parse('2026-11-01'),
    ]);
    Carbon::setTestNow(Carbon::parse('2026-11-01 01:00:00'));

    $this->artisan('assinatura:conceder-saldo')->assertSuccessful();

    expect($sub->fresh()->ultimo_grant_em)->not->toBeNull();
});

it('sem período pago pela frente (sem renova_em, ou pagamento pendente) o cancelamento é na hora', function (array $a) {
    $user = User::factory()->create();
    $sub = cfpAssinatura($user, $a);
    Http::fake(['*/v3/subscriptions/sub_c1' => Http::response(['deleted' => true, 'id' => 'sub_c1'])]);

    actingAs($user)->postJson('/app/assinatura/cancelar')->assertOk()->assertJsonPath('mensagem', 'Assinatura cancelada.');

    expect($sub->fresh()->status)->toBe('cancelada')->and($sub->fresh()->cancela_em)->toBeNull();
})->with([
    'sem renova_em' => [['renova_em' => null]],
    'renova_em vencido' => [['renova_em' => Carbon::parse('2026-10-01')]],
    'inadimplente' => [['status' => 'inadimplente']],
]);

it('cancelar no Mercado Pago também vale até o fim do período, mesmo com o webhook de cancelado', function () {
    $user = User::factory()->create();
    $sub = cfpAssinatura($user, ['asaas_subscription_id' => null, 'mp_preapproval_id' => 'PRE-CFP']);
    Http::fake(['api.mercadopago.com/preapproval/PRE-CFP' => Http::response(['id' => 'PRE-CFP', 'status' => 'cancelled', 'external_reference' => (string) $sub->id])]);

    actingAs($user)->postJson('/app/assinatura/cancelar')->assertOk();
    expect($sub->fresh()->status)->toBe('ativa')->and($sub->fresh()->cancela_em?->toDateString())->toBe('2026-11-15');

    (new App\Actions\MercadoPago\AtivarAssinaturaMercadoPago)->execute('PRE-CFP');

    expect($sub->fresh()->status)->toBe('ativa');
});

it('assinar de novo (outra assinatura no gateway ou outro plano) desfaz o cancelamento agendado', function () {
    $user = User::factory()->create();
    $sub = cfpAssinatura($user, ['cancela_em' => Carbon::parse('2026-11-15 00:00:00')]);

    $sub->update(['status' => 'ativa']); // sem trocar gateway nem plano, o agendamento fica
    expect($sub->fresh()->cancela_em)->not->toBeNull();

    $sub->update(['asaas_subscription_id' => 'sub_nova']);

    expect($sub->fresh()->cancela_em)->toBeNull();
});

it('a tela de planos mostra até quando vale o plano cancelado e não oferece cancelar de novo', function () {
    $user = User::factory()->create();
    cfpAssinatura($user, ['cancela_em' => Carbon::parse('2026-11-15 00:00:00')]);

    $html = actingAs($user)->get('/app/planos')->assertOk()->getContent();

    expect($html)->toContain('cancelada · benefícios até 15/11/2026')
        ->not->toContain('id="assinatura-cancelar"');
});
