<?php

use App\Models\AccountSubscription;
use App\Models\CartaoSalvo;
use App\Models\MercadoPagoPayment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/** Assinatura pelo cartão salvo único (docs/provedores/asaas/cartao-salvo.md, provas de 2026-10-21). */
beforeEach(function () {
    Http::preventStrayRequests();
    Notification::fake();
    config(['services.asaas.recebimento_ambiente' => 'producao', 'services.asaas.api_key' => 'chave-prod']);
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
});

function cartaoDaAssinatura(User $user): CartaoSalvo
{
    return CartaoSalvo::create([
        'user_id' => $user->id, 'gateway' => 'asaas', 'asaas_customer_id' => 'cus_sub', 'asaas_card_token' => 'tok-sub',
        'bandeira' => 'Mastercard', 'final' => '9686', 'status' => 'ativo', 'origem' => 'deposito', 'ativado_em' => now(),
    ]);
}

/** @return array<string, mixed> */
function cobrancaDaAssinaturaCartao(array $sobre = []): array
{
    return array_replace([
        'object' => 'payment', 'id' => 'pay_c', 'subscription' => 'sub_c', 'customer' => 'cus_sub',
        'value' => (float) SubscriptionPlan::where('codigo', 'essencial')->value('preco_mensal_centavos') / 100,
        'billingType' => 'CREDIT_CARD', 'status' => 'CONFIRMED', 'deleted' => false,
        'dueDate' => now('America/Sao_Paulo')->toDateString(),
        'creditCard' => ['creditCardNumber' => '9686', 'creditCardBrand' => 'MASTERCARD', 'creditCardToken' => 'tok-sub'],
    ], $sobre);
}

function assinaturaNoBoleto(User $user, string $id = 'sub_j'): AccountSubscription
{
    return AccountSubscription::create([
        'user_id' => $user->id, 'subscription_plan_id' => SubscriptionPlan::where('codigo', 'essencial')->value('id'),
        'status' => 'ativa', 'ciclo' => 'mensal', 'iniciada_em' => now()->subMonth(), 'renova_em' => now()->addDays(20),
        'asaas_subscription_id' => $id,
    ]);
}

it('assinar com cartão salvo cria CREDIT_CARD com token e assina na hora', function () {
    $user = User::factory()->create(['cpf' => '24971563792']);
    $cartao = cartaoDaAssinatura($user);
    Http::fake([
        '*/v3/subscriptions' => Http::response(['id' => 'sub_c', 'status' => 'ACTIVE', 'billingType' => 'CREDIT_CARD']),
        '*/v3/subscriptions/sub_c/payments*' => Http::response(['data' => [cobrancaDaAssinaturaCartao()]]),
        '*/v3/subscriptions/sub_c' => Http::response(['id' => 'sub_c', 'externalReference' => "user:{$user->id}|plano:essencial|ciclo:mensal"]),
        '*/v3/payments/pay_c' => Http::response(cobrancaDaAssinaturaCartao()),
    ]);

    actingAs($user)->postJson(route('app.assinatura.criar'), ['plano' => 'essencial', 'ciclo' => 'mensal', 'pagamento' => 'cartao_salvo'])
        ->assertOk()->assertJsonPath('assinada', true);

    $sub = AccountSubscription::where('user_id', $user->id)->sole();
    expect($sub->status)->toBe('ativa')->and($sub->asaas_subscription_id)->toBe('sub_c')->and($sub->cartao_salvo_id)->toBe($cartao->id);
    Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/v3/subscriptions')
        && $r['billingType'] === 'CREDIT_CARD' && $r['creditCardToken'] === 'tok-sub' && $r['customer'] === 'cus_sub'
        && filled($r['remoteIp']) && $r['nextDueDate'] === now('America/Sao_Paulo')->toDateString()
        && $r['externalReference'] === "user:{$user->id}|plano:essencial|ciclo:mensal");
});

it('usar na assinatura troca a forma para cartão e grava o cartão, sem cobrar', function () {
    $user = User::factory()->create(['cpf' => '24971563792']);
    $cartao = cartaoDaAssinatura($user);
    $sub = assinaturaNoBoleto($user);
    Http::fake([
        '*/v3/subscriptions/sub_j/creditCard' => Http::response(['id' => 'sub_j', 'billingType' => 'CREDIT_CARD']),
        '*/v3/subscriptions/sub_j' => Http::response(['id' => 'sub_j', 'billingType' => 'CREDIT_CARD']),
    ]);

    actingAs($user)->postJson(route('app.assinatura.cartao'), ['cobrar_aberta' => false])->assertOk();

    expect($sub->fresh()->cartao_salvo_id)->toBe($cartao->id);
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/v3/subscriptions/sub_j') && $r['billingType'] === 'CREDIT_CARD');
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/v3/subscriptions/sub_j/creditCard') && $r['creditCardToken'] === 'tok-sub');
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'payWithCreditCard'));
});

it('cobrar_aberta paga só a mensalidade em aberto pelo token', function () {
    $user = User::factory()->create(['cpf' => '24971563792']);
    cartaoDaAssinatura($user);
    assinaturaNoBoleto($user);
    $paga = cobrancaDaAssinaturaCartao(['id' => 'pay_old', 'subscription' => 'sub_j', 'billingType' => 'BOLETO', 'status' => 'RECEIVED', 'creditCard' => null]);
    $aberta = cobrancaDaAssinaturaCartao(['id' => 'pay_aberta', 'subscription' => 'sub_j', 'billingType' => 'BOLETO', 'status' => 'PENDING', 'creditCard' => null, 'dueDate' => now()->addDays(20)->toDateString()]);
    $quitada = cobrancaDaAssinaturaCartao(['id' => 'pay_aberta', 'subscription' => 'sub_j', 'dueDate' => now()->addDays(20)->toDateString()]);
    Http::fake([
        '*/v3/subscriptions/sub_j/creditCard' => Http::response(['id' => 'sub_j']),
        '*/v3/subscriptions/sub_j/payments*' => Http::response(['data' => [$aberta, $paga]]),
        '*/v3/subscriptions/sub_j' => Http::response(['id' => 'sub_j']),
        '*/v3/payments/pay_aberta/payWithCreditCard' => Http::response($quitada),
        '*/v3/payments/pay_aberta' => Http::response($quitada),
    ]);

    actingAs($user)->postJson(route('app.assinatura.cartao'), ['cobrar_aberta' => true])->assertOk();

    expect(MercadoPagoPayment::where('mp_payment_id', 'pay_aberta')->value('status'))->toBe('approved');
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v3/payments/pay_aberta/payWithCreditCard') && $r['creditCardToken'] === 'tok-sub');
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'pay_old/payWithCreditCard'));
});

it('sem assinatura no Asaas ou sem cartão, usar na assinatura é 422 sem chamar o Asaas', function () {
    Http::fake();
    $semCartao = User::factory()->create(['cpf' => '24971563792']);
    assinaturaNoBoleto($semCartao, 'sub_x');
    actingAs($semCartao)->postJson(route('app.assinatura.cartao'), ['cobrar_aberta' => false])->assertStatus(422);

    $semAssinatura = User::factory()->create(['cpf' => '24971563792']);
    cartaoDaAssinatura($semAssinatura);
    actingAs($semAssinatura)->postJson(route('app.assinatura.cartao'), ['cobrar_aberta' => false])->assertStatus(422);

    $semCartaoAssinar = User::factory()->create(['cpf' => '24971563792']);
    actingAs($semCartaoAssinar)->postJson(route('app.assinatura.criar'), ['plano' => 'essencial', 'ciclo' => 'mensal', 'pagamento' => 'cartao_salvo'])->assertStatus(422);

    Http::assertNothingSent();
});

it('a tela de planos oferece pagar no cartão salvo quando há cartão', function () {
    $user = User::factory()->create(['cpf' => '24971563792']);
    actingAs($user);
    expect($this->get('/app/planos')->getContent())->not->toContain('id="assinatura-cartao-pagar"');

    cartaoDaAssinatura($user);
    expect($this->get('/app/planos')->getContent())->toContain('id="assinatura-cartao-pagar"')->toContain('Mastercard •••• 9686');
});
