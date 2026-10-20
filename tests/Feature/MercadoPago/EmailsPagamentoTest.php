<?php

use App\Actions\MercadoPago\ProcessarPagamentoMercadoPago;
use App\Models\MercadoPagoPayment;
use App\Models\User;
use App\Notifications\CompraConfirmadaNotification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Recibo de compra antiga do Mercado Pago aprovada tarde (webhook). Recarga automática e
 * assinatura no MP saíram em 2026-10-20; os recibos delas vivem nos testes do Asaas.
 */
beforeEach(function () {
    config([
        'services.mercadopago.access_token' => 'TEST-token',
        'services.mercadopago.base_url' => 'https://api.mercadopago.com',
    ]);
    Notification::fake();
});

it('compra avulsa aprovada envia CompraConfirmada 1x (idempotente)', function () {
    Http::fake(['api.mercadopago.com/v1/payments/PAY-1' => Http::response([
        'status' => 'approved', 'status_detail' => 'accredited', 'payment_method_id' => 'pix',
    ], 200)]);

    $user = User::factory()->create();
    $pay = MercadoPagoPayment::create([
        'user_id' => $user->id, 'tipo' => 'purchase', 'pacote' => 'starter',
        'mp_payment_id' => 'PAY-1', 'status' => 'pending', 'valor' => 50.0, 'creditos' => 250,
        'idempotency_key' => 'k-pay-1',
    ]);

    app(ProcessarPagamentoMercadoPago::class)->execute('PAY-1');
    app(ProcessarPagamentoMercadoPago::class)->execute('PAY-1'); // re-entrega

    Notification::assertSentToTimes($user, CompraConfirmadaNotification::class, 1);
    expect($pay->fresh()->credited_at)->not->toBeNull();
});
