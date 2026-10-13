<?php

use App\Models\MercadoPagoPayment;
use App\Models\User;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.mercadopago.access_token' => 'TEST-token',
        'services.mercadopago.public_key' => 'TEST-pk',
        'services.mercadopago.webhook_secret' => 'webhook-secret-xyz',
        'services.mercadopago.base_url' => 'https://api.mercadopago.com',
    ]);
});

/**
 * Monta um header x-signature válido para o webhook, espelhando o manifest do MP:
 * id:<data.id>;request-id:<x-request-id>;ts:<ts>;
 */
function assinaturaValida(string $dataId, string $requestId, string $secret): string
{
    $ts = (string) time();
    $manifest = 'id:'.strtolower($dataId).';request-id:'.$requestId.';ts:'.$ts.';';
    $v1 = hash_hmac('sha256', $manifest, $secret);

    return "ts={$ts},v1={$v1}";
}

it('cria pagamento pending do depósito livre, com o valor validado no backend', function () {
    Http::fake([
        'api.mercadopago.com/v1/payments' => Http::response([
            'id' => 9001,
            'status' => 'pending',
            'status_detail' => 'pending_waiting_transfer',
            'payment_method_id' => 'pix',
        ], 201),
    ]);

    $user = User::factory()->create();
    actingAs($user);

    $resp = postJson(route('app.pagamento.mercadopago.criar'), [
        'pacote' => 'custom',
        'amount' => 200.00,
        'payment_data' => ['payment_method_id' => 'pix'],
    ])->assertOk();

    $resp->assertJsonPath('status', 'pending')
        ->assertJsonPath('saldo_adicionado_reais', 200)
        ->assertJsonPath('valor', '200.00');

    $payment = MercadoPagoPayment::first();
    expect($payment->valor)->toBe('200.00');
    expect($payment->creditos)->toBe(200.0);
    expect($payment->mp_payment_id)->toBe('9001');
    expect($payment->credited_at)->toBeNull();

    // O valor cobrado é o mesmo que virou linha no ledger — nunca um número de copy.
    Http::assertSent(fn ($req) => $req['transaction_amount'] === 200.0);
});

it('erro do MP (sem id) vira rejected com a causa, sem gravar o HTTP code como status', function () {
    Http::fake([
        'api.mercadopago.com/v1/payments' => Http::response([
            'error' => 'bad_request',
            'status' => 400, // HTTP code ecoado no corpo — NÃO é status de pagamento
            'message' => 'Invalid users involved',
            'cause' => [['code' => 2034, 'description' => 'Invalid users involved']],
        ], 400),
    ]);

    $user = User::factory()->create();
    actingAs($user);

    $resp = postJson(route('app.pagamento.mercadopago.criar'), [
        'pacote' => 'custom',
        'amount' => 200.00,
        'payment_data' => ['payment_method_id' => 'pix'],
    ])->assertOk();

    $resp->assertJsonPath('status', 'rejected');

    $payment = MercadoPagoPayment::first();
    expect($payment->status)->toBe('rejected');
    expect($payment->mp_payment_id)->toBeNull();
    expect($payment->status_detail)->toBe('Invalid users involved');
    expect($payment->credited_at)->toBeNull();
});

it('recusa pacote fixo, valor ausente e valor abaixo do mínimo', function () {
    $user = User::factory()->create();
    actingAs($user);
    Http::fake();

    // Os pacotes fixos morreram em 2026-08-19: só `custom` compra saldo.
    postJson(route('app.pagamento.mercadopago.criar'), ['pacote' => 'business'])->assertStatus(422);
    postJson(route('app.pagamento.mercadopago.criar'), ['pacote' => 'custom'])->assertStatus(422);
    postJson(route('app.pagamento.mercadopago.criar'), ['pacote' => 'custom', 'amount' => 10])->assertStatus(422);

    expect(MercadoPagoPayment::count())->toBe(0);
    Http::assertNothingSent();
});

it('webhook approved com assinatura válida libera saldo 1× (idempotente em reentrega)', function () {
    $user = User::factory()->create(['credits' => 10]);

    $payment = MercadoPagoPayment::create([
        'user_id' => $user->id,
        'pacote' => 'custom',
        'mp_payment_id' => '7777',
        'status' => 'pending',
        'valor' => 200.00,
        'creditos' => 200,
        'idempotency_key' => 'idem-1',
    ]);

    Http::fake([
        'api.mercadopago.com/v1/payments/7777' => Http::response([
            'id' => 7777,
            'status' => 'approved',
            'status_detail' => 'accredited',
            'payment_method_id' => 'pix',
            'external_reference' => (string) $payment->id,
        ], 200),
    ]);

    $sig = assinaturaValida('7777', 'req-1', 'webhook-secret-xyz');

    $enviar = fn () => $this->withHeaders([
        'x-signature' => $sig,
        'x-request-id' => 'req-1',
    ])->postJson('/api/mercado-pago/webhook?type=payment&data_id=7777', [
        'type' => 'payment',
        'data' => ['id' => '7777'],
    ]);

    $enviar()->assertOk();
    $enviar()->assertOk(); // reentrega

    $user->refresh();
    expect($user->credits)->toBe(210.0); // 10 + 200, só uma vez
    expect($payment->fresh()->status)->toBe('approved');
    expect($payment->fresh()->credited_at)->not->toBeNull();

    expect(\App\Models\SaldoTransacao::where('user_id', $user->id)->where('type', 'purchase')->count())
        ->toBe(1);
});

it('webhook com assinatura inválida retorna 401 e não credita', function () {
    $user = User::factory()->create(['credits' => 10]);

    MercadoPagoPayment::create([
        'user_id' => $user->id,
        'pacote' => 'custom',
        'mp_payment_id' => '8888',
        'status' => 'pending',
        'valor' => 200.00,
        'creditos' => 200,
        'idempotency_key' => 'idem-2',
    ]);

    Http::fake(); // não deve nem chamar o MP

    $this->withHeaders([
        'x-signature' => 'ts=123,v1=deadbeef',
        'x-request-id' => 'req-x',
    ])->postJson('/api/mercado-pago/webhook?type=payment&data_id=8888', [
        'type' => 'payment',
        'data' => ['id' => '8888'],
    ])->assertStatus(401);

    expect($user->fresh()->credits)->toBe(10.0);
    Http::assertNothingSent();
});

it('checkout renderiza o Payment Brick real (sem simulação) e injeta a public key', function () {
    config(['services.mercadopago.public_key' => 'TEST-public-key-render']);

    $user = User::factory()->create();
    actingAs($user);

    $resp = get('/app/checkout/custom?amount=200')->assertOk();
    $html = $resp->getContent();

    expect($html)->toContain('paymentBrick_container');         // container do Brick
    expect($html)->toContain('sdk.mercadopago.com/js/v2');       // SDK do MP
    expect($html)->toContain('TEST-public-key-render');          // public key injetada
    expect($html)->toContain('data-mp-endpoint');                // endpoint pro Brick

    // A simulação antiga não pode mais existir.
    expect($html)->not->toContain('_ckProcessPayment');
    expect($html)->not->toContain('Simulacao de Gateway');
});

it('checkout de pacote fixo volta pro saldo com erro de valor', function () {
    $user = User::factory()->create();
    actingAs($user);

    // URL antiga (`/app/checkout/business`) e valor abaixo do mínimo caem no mesmo lugar.
    get('/app/checkout/business')->assertRedirect(route('app.saldo'))->assertSessionHasErrors('amount');
    get('/app/checkout/custom?amount=10')->assertRedirect(route('app.saldo'))->assertSessionHasErrors('amount');
});

it('webhook rejected não credita', function () {
    $user = User::factory()->create(['credits' => 10]);

    $payment = MercadoPagoPayment::create([
        'user_id' => $user->id,
        'pacote' => 'custom',
        'mp_payment_id' => '5555',
        'status' => 'pending',
        'valor' => 200.00,
        'creditos' => 200,
        'idempotency_key' => 'idem-3',
    ]);

    Http::fake([
        'api.mercadopago.com/v1/payments/5555' => Http::response([
            'id' => 5555,
            'status' => 'rejected',
            'status_detail' => 'cc_rejected_insufficient_amount',
            'external_reference' => (string) $payment->id,
        ], 200),
    ]);

    $sig = assinaturaValida('5555', 'req-3', 'webhook-secret-xyz');

    $this->withHeaders([
        'x-signature' => $sig,
        'x-request-id' => 'req-3',
    ])->postJson('/api/mercado-pago/webhook?type=payment&data_id=5555', [
        'type' => 'payment',
        'data' => ['id' => '5555'],
    ])->assertOk();

    expect($user->fresh()->credits)->toBe(10.0);
    expect($payment->fresh()->status)->toBe('rejected');
    expect($payment->fresh()->credited_at)->toBeNull();
});

it('status não emite comprovante até approved ter o saldo creditado', function () {
    $user = User::factory()->create(['credits' => 35]);
    $payment = MercadoPagoPayment::create([
        'user_id' => $user->id, 'pacote' => 'custom', 'mp_payment_id' => 'status-123',
        'status' => 'pending', 'valor' => 200, 'creditos' => 200,
        'payment_method' => 'pix', 'idempotency_key' => 'status-teste',
        'payload' => ['payer' => ['email' => 'privado@example.test']],
    ]);
    actingAs($user);
    $url = route('app.pagamento.mercadopago.status', ['pagamento' => $payment->id]);
    get($url)->assertOk()->assertJsonPath('saldo_liberado', false)->assertJsonPath('comprovante', null);
    $payment->update(['status' => 'approved']);
    get($url)->assertOk()->assertJsonPath('saldo_liberado', false)->assertJsonPath('comprovante', null);
    $payment->update(['credited_at' => '2026-10-08 15:30:00']);
    $resposta = get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('saldo_liberado', true)
        ->assertJsonPath('comprovante.valor_pago', 200)
        ->assertJsonPath('comprovante.saldo_atual', 35)
        ->assertJsonPath('comprovante.forma', 'Pix')
        ->assertJsonPath('comprovante.confirmado_em', '08/10/2026 12:30')
        ->assertJsonPath('comprovante.referencia', 'status-123');
    expect($resposta->getContent())->not->toContain('privado@example.test');
    $payment->update(['status' => 'refunded']);
    get($url)->assertOk()->assertJsonPath('saldo_liberado', false)->assertJsonPath('comprovante', null);
    expect($user->fresh()->credits)->toBe(35.0);
});

it('status de pagamento é privado da conta e exige autenticação', function () {
    $owner = User::factory()->create();
    $payment = MercadoPagoPayment::create([
        'user_id' => $owner->id, 'pacote' => 'custom', 'status' => 'pending',
        'valor' => 200, 'creditos' => 200, 'idempotency_key' => 'status-privado',
    ]);
    $url = route('app.pagamento.mercadopago.status', ['pagamento' => $payment->id]);
    $this->getJson($url)->assertUnauthorized();
    actingAs(User::factory()->create());
    $this->getJson($url)->assertNotFound();
    actingAs($owner);
    $this->getJson($url)->assertOk();
});
