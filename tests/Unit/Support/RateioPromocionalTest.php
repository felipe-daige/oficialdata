<?php

use App\Models\MercadoPagoPayment;
use App\Support\Financeiro\RateioPromocional;

it('recarga pelo Mercado Pago é dinheiro pago, nada promocional', function () {
    expect(RateioPromocional::ratear(100.0, 'purchase', MercadoPagoPayment::class, 0.0, 0.0, null))->toBe(0.0);
});

it('trial, ajuste do admin, saldo do plano e compra sem pagamento são promocionais', function (string $tipo, ?string $origem) {
    expect(RateioPromocional::ratear(20.0, $tipo, $origem, 0.0, 0.0, null))->toBe(20.0);
})->with([
    'trial' => ['trial_bonus', null],
    'ajuste' => ['manual_add', null],
    'saldo do plano' => ['subscription_credit', \App\Models\AccountSubscription::class],
    'purchase do plano' => ['purchase', \App\Models\AccountSubscription::class],
    'purchase demo' => ['purchase', null],
]);

it('débito gasta o promocional primeiro e o resto sai do pago', function () {
    // saldo 30 = 20 promocional + 10 pago; consulta de 25
    expect(RateioPromocional::ratear(-25.0, 'consulta_lote', null, 20.0, 30.0, null))->toBe(-20.0)
        ->and(RateioPromocional::ratear(-5.0, 'consulta_lote', null, 20.0, 30.0, null))->toBe(-5.0)
        ->and(RateioPromocional::ratear(-5.0, 'consulta_lote', null, 0.0, 30.0, null))->toBe(0.0);
});

it('estorno de compra no Mercado Pago sai do pago primeiro', function () {
    expect(RateioPromocional::ratear(-15.0, 'purchase_refund', MercadoPagoPayment::class, 20.0, 30.0, null))->toBe(-5.0);
});

it('estorno de consumo devolve na proporção do débito de origem', function () {
    // débito de 10 foi 4 promocional + 6 pago; estorno de 5 devolve 2 promocional
    expect(RateioPromocional::ratear(5.0, 'consulta_refund', null, 0.0, 0.0, ['debitado' => 10.0, 'promocional' => 4.0]))->toBe(2.0)
        ->and(RateioPromocional::ratear(5.0, 'consulta_refund', null, 0.0, 0.0, ['debitado' => 10.0, 'promocional' => 0.0]))->toBe(0.0);
});

it('estorno sem débito de origem conhecido volta como promocional (não infla receita)', function () {
    expect(RateioPromocional::ratear(3.0, 'consulta_refund', null, 0.0, 0.0, null))->toBe(3.0);
});

it('saldo promocional após nunca fica negativo nem passa do saldo total', function () {
    expect(RateioPromocional::saldoApos(5.0, -8.0, 10.0))->toBe(0.0)
        ->and(RateioPromocional::saldoApos(5.0, 10.0, 12.0))->toBe(12.0)
        ->and(RateioPromocional::saldoApos(5.0, -2.0, 10.0))->toBe(3.0);
});
