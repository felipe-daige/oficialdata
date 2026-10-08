<?php

use App\Actions\MercadoPago\ProcessarPagamentoMercadoPago;
use App\Models\MercadoPagoPayment;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Notifications\CompraEstornadaAdmin;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.mercadopago.access_token' => 'TEST-token',
        'services.mercadopago.base_url' => 'https://api.mercadopago.com',
        'services.mercadopago.webhook_secret' => 'webhook-secret-xyz',
    ]);
    Notification::fake();
});

/** Compra de R$ 1.000 já aprovada e creditada, como a da conta 620 em 2026-10-08. */
function compraCreditada(string $mpId, float $valor = 1000.0): array
{
    $user = User::factory()->create(['credits' => 0]);
    $pay = MercadoPagoPayment::create([
        'user_id' => $user->id, 'tipo' => 'avulso', 'pacote' => 'custom',
        'mp_payment_id' => $mpId, 'status' => 'pending', 'valor' => $valor, 'creditos' => $valor,
        'idempotency_key' => 'k-'.$mpId,
    ]);

    Http::fake([
        "api.mercadopago.com/v1/payments/{$mpId}" => Http::sequence()
            ->push(['status' => 'approved', 'status_detail' => 'accredited'], 200),
    ]);
    app(ProcessarPagamentoMercadoPago::class)->execute($mpId);

    return [$user->fresh(), $pay->fresh()];
}

function mpRespondeStatus(string $mpId, array $corpo): void
{
    // `Http::fake` acumula; o stub mais novo precisa vencer o da compra.
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(["api.mercadopago.com/v1/payments/{$mpId}" => Http::response($corpo, 200)]);
}

function estornosDe(MercadoPagoPayment $pay)
{
    return SaldoTransacao::where('type', 'purchase_refund')
        ->where('source_type', MercadoPagoPayment::class)
        ->where('source_id', $pay->id);
}

it('reembolso total tira o saldo comprado, uma vez só', function () {
    [$user, $pay] = compraCreditada('PAY-R1');
    expect($user->credits)->toBe(1000.0);

    mpRespondeStatus('PAY-R1', ['status' => 'refunded', 'status_detail' => 'refunded']);
    app(ProcessarPagamentoMercadoPago::class)->execute('PAY-R1');
    app(ProcessarPagamentoMercadoPago::class)->execute('PAY-R1'); // re-entrega

    expect($user->fresh()->credits)->toBe(0.0)
        ->and(estornosDe($pay)->count())->toBe(1)
        ->and((float) estornosDe($pay)->sum('amount'))->toBe(-1000.0)
        ->and($pay->fresh()->status)->toBe('refunded');
});

it('chargeback com saldo já gasto deixa a conta negativa e sem poder consumir', function () {
    [$user, $pay] = compraCreditada('PAY-C1');
    app(SaldoService::class)->deduct($user, 300.0, 'consulta_lote', 'consumo');

    mpRespondeStatus('PAY-C1', ['status' => 'charged_back', 'status_detail' => 'settled']);
    app(ProcessarPagamentoMercadoPago::class)->execute('PAY-C1');

    $user = $user->fresh();
    expect($user->credits)->toBe(-300.0)
        ->and((float) estornosDe($pay)->sum('amount'))->toBe(-1000.0)
        ->and(app(SaldoService::class)->hasEnough($user, 1.0))->toBeFalse();
});

it('reembolso parcial tira só a parte devolvida e completa quando vira total', function () {
    [$user, $pay] = compraCreditada('PAY-P1');

    mpRespondeStatus('PAY-P1', ['status' => 'approved', 'transaction_amount' => 1000, 'transaction_amount_refunded' => 400]);
    app(ProcessarPagamentoMercadoPago::class)->execute('PAY-P1');
    expect($user->fresh()->credits)->toBe(600.0);

    mpRespondeStatus('PAY-P1', ['status' => 'refunded', 'transaction_amount' => 1000, 'transaction_amount_refunded' => 1000]);
    app(ProcessarPagamentoMercadoPago::class)->execute('PAY-P1');

    expect($user->fresh()->credits)->toBe(0.0)
        ->and(estornosDe($pay)->count())->toBe(2)
        ->and((float) estornosDe($pay)->sum('amount'))->toBe(-1000.0);
});

it('estorno de pagamento que nunca creditou não mexe no saldo', function () {
    $user = User::factory()->create(['credits' => 50]);
    $pay = MercadoPagoPayment::create([
        'user_id' => $user->id, 'tipo' => 'avulso', 'pacote' => 'custom',
        'mp_payment_id' => 'PAY-N1', 'status' => 'pending', 'valor' => 100, 'creditos' => 100,
        'idempotency_key' => 'k-PAY-N1',
    ]);

    mpRespondeStatus('PAY-N1', ['status' => 'refunded']);
    app(ProcessarPagamentoMercadoPago::class)->execute('PAY-N1');

    expect($user->fresh()->credits)->toBe(50.0)
        ->and(estornosDe($pay)->count())->toBe(0);
    Notification::assertNothingSent();
});

it('avisa os admins uma vez por estorno, com o saldo que sobrou', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    [$user, $pay] = compraCreditada('PAY-A1');

    mpRespondeStatus('PAY-A1', ['status' => 'charged_back']);
    app(ProcessarPagamentoMercadoPago::class)->execute('PAY-A1');
    app(ProcessarPagamentoMercadoPago::class)->execute('PAY-A1');

    Notification::assertSentToTimes($admin, CompraEstornadaAdmin::class, 1);
    Notification::assertSentTo($admin, CompraEstornadaAdmin::class, fn ($n) => $n->valorEstornado === 1000.0
        && $n->saldoApos === 0.0
        && $n->status === 'charged_back'
        && $n->payment->is($pay));
});

it('webhook de chargeback processa o pagamento contestado', function (string $tipo) {
    [$user, $pay] = compraCreditada('PAY-W1');

    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake([
        'api.mercadopago.com/v1/chargebacks/CB-1' => Http::response(['id' => 'CB-1', 'payments' => ['PAY-W1']], 200),
        'api.mercadopago.com/v1/payments/PAY-W1' => Http::response(['status' => 'charged_back'], 200),
    ]);

    $ts = (string) time();
    $assinatura = "ts={$ts},v1=".hash_hmac('sha256', "id:cb-1;request-id:r1;ts:{$ts};", 'webhook-secret-xyz');

    $this->withHeaders(['x-signature' => $assinatura, 'x-request-id' => 'r1'])
        ->postJson("/api/mercado-pago/webhook?type={$tipo}&data_id=CB-1", ['type' => $tipo, 'data' => ['id' => 'CB-1']])
        ->assertOk();

    expect($user->fresh()->credits)->toBe(0.0)
        ->and(estornosDe($pay)->count())->toBe(1);
})->with(['chargebacks', 'topic_chargebacks_wh']);

it('o aviso ao admin renderiza no e-mail e no Telegram', function () {
    $user = User::factory()->create(['name' => 'Marvin', 'email' => 'm@x.test']);
    $pay = MercadoPagoPayment::create([
        'user_id' => $user->id, 'tipo' => 'avulso', 'pacote' => 'custom',
        'mp_payment_id' => 'PAY-V1', 'status' => 'charged_back', 'valor' => 1000, 'creditos' => 1000,
        'idempotency_key' => 'k-PAY-V1',
    ]);
    $aviso = new CompraEstornadaAdmin($pay, 1000.0, -300.0, 'charged_back');

    $html = (string) $aviso->toMail($user)->render();

    expect($html)->toContain('Marvin')->toContain('PAY-V1')->toContain('negativa')
        ->and($aviso->toTelegram($user))->not->toBeNull();
});
