<?php

use App\Models\MercadoPagoPayment;
use App\Models\User;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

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
