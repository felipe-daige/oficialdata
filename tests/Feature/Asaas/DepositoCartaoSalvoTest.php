<?php

use App\Models\CartaoSalvo;
use App\Models\MercadoPagoPayment;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/** Depósito avulso pelo cartão salvo único: cobra pelo token, saldo na hora (cartao-salvo.md). */
beforeEach(function () {
    Http::preventStrayRequests();
    Notification::fake();
    config(['services.asaas.recebimento_ambiente' => 'producao', 'services.asaas.api_key' => 'chave-prod']);
    app(App\Services\Admin\ComercialParametroService::class)->definir('minimum_deposit', 50, null);
});

function cartaoDoDeposito(User $user): CartaoSalvo
{
    return CartaoSalvo::create([
        'user_id' => $user->id, 'gateway' => 'asaas', 'asaas_customer_id' => 'cus_dep', 'asaas_card_token' => 'tok-dep',
        'bandeira' => 'Mastercard', 'final' => '9686', 'status' => 'ativo', 'origem' => 'recarga', 'ativado_em' => now(),
    ]);
}

it('cartao_salvo cobra pelo token e credita na hora', function () {
    $user = User::factory()->create(['cpf' => '24971563792', 'credits' => 0]);
    cartaoDoDeposito($user);
    Http::fake(['*/v3/payments' => fn (Request $r) => Http::response([
        'object' => 'payment', 'id' => 'pay_tok', 'customer' => 'cus_dep', 'subscription' => null, 'value' => 100.0,
        'billingType' => 'CREDIT_CARD', 'status' => 'CONFIRMED', 'deleted' => false, 'refunds' => null,
        'externalReference' => $r['externalReference'],
        'creditCard' => ['creditCardNumber' => '9686', 'creditCardBrand' => 'MASTERCARD', 'creditCardToken' => 'tok-dep'],
    ])]);

    actingAs($user)->postJson(route('app.pagamento.asaas.criar'), ['amount' => 100, 'forma' => 'cartao_salvo'])
        ->assertOk()->assertJsonPath('saldo_liberado', true)->assertJsonPath('comprovante.saldo_adicionado', 100);

    expect($user->fresh()->credits)->toBe(100.0)
        ->and(MercadoPagoPayment::sole()->status)->toBe('approved')
        ->and(CartaoSalvo::count())->toBe(1);
    Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/v3/payments')
        && $r['billingType'] === 'CREDIT_CARD' && $r['creditCardToken'] === 'tok-dep' && $r['customer'] === 'cus_dep'
        && (float) $r['value'] === 100.0);
});

it('recusa do Asaas vira 422 com a mensagem e marca o erro no cartão', function () {
    $user = User::factory()->create(['cpf' => '24971563792', 'credits' => 0]);
    $cartao = cartaoDoDeposito($user);
    Http::fake(['*/v3/payments' => Http::response(['errors' => [['code' => 'invalid_creditCard', 'description' => 'Transação não autorizada.']]], 400)]);

    actingAs($user)->postJson(route('app.pagamento.asaas.criar'), ['amount' => 100, 'forma' => 'cartao_salvo'])
        ->assertStatus(422)->assertJsonPath('error', 'Transação não autorizada.');

    expect($user->fresh()->credits)->toBe(0.0)
        ->and(MercadoPagoPayment::sole()->status)->toBe('rejected')
        ->and($cartao->fresh()->ultimo_erro)->toBe('Transação não autorizada.');
});

it('sem cartão ativo, cartao_salvo é 422 sem chamar o Asaas', function () {
    $user = User::factory()->create(['cpf' => '24971563792']);
    Http::fake();

    actingAs($user)->postJson(route('app.pagamento.asaas.criar'), ['amount' => 100, 'forma' => 'cartao_salvo'])
        ->assertStatus(422);

    Http::assertNothingSent();
    expect(MercadoPagoPayment::count())->toBe(0);
});

it('a etapa 2 lista o cartão salvo só quando há cartão ativo', function () {
    $user = User::factory()->create(['cpf' => '24971563792']);
    actingAs($user);

    expect($this->get('/app/saldo')->getContent())->not->toContain('value="cartao_salvo"');

    cartaoDoDeposito($user);
    expect($this->get('/app/saldo')->getContent())->toContain('value="cartao_salvo"')->toContain('Mastercard •••• 9686');
});

it('recusa do Asaas ao criar a cobrança no cartão vira 422 e não deixa depósito pendente', function () {
    $user = User::factory()->create(['cpf' => '24971563792']);
    Http::fake([
        '*/v3/customers?*' => Http::response(['data' => [['id' => 'cus_dep']]]),
        '*/v3/payments' => Http::response(['errors' => [['code' => 'invalid_value', 'description' => 'O valor mínimo para cobranças via Cartão de Crédito é R$ 5,00.']]], 400),
    ]);

    actingAs($user)->postJson(route('app.pagamento.asaas.criar'), ['amount' => 100, 'forma' => 'cartao'])
        ->assertStatus(422)->assertJsonPath('error', 'O valor mínimo para cobranças via Cartão de Crédito é R$ 5,00.');

    expect(MercadoPagoPayment::sole()->status)->toBe('rejected');
});
