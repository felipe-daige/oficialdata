<?php

use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Saldo contratado congelado por assinatura (D17 — 2026-09-14/15).
 *
 * 🔴 Reduzir saldo incluso no meio do contrato é downgrade unilateral: o cliente assinou vendo um
 * número, e a escada nova baixou esse número em três tiers (160→100, 270→200, 750→400). A
 * assinatura passa a guardar o que FOI contratado, e o plano só vale para quem assina daqui em
 * diante.
 *
 * Decisão do Felipe em 2026-09-15, com produção já no ar: "não muda o saldo de ninguém, nem os
 * assentos". Este teste é o que garante isso quando o seeder novo rodar.
 */
beforeEach(fn () => (new SubscriptionPlanSeeder)->run());

function assinaturaCom(string $codigo, ?float $contratado = null): AccountSubscription
{
    $user = User::factory()->create();

    return AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => SubscriptionPlan::where('codigo', $codigo)->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
        'saldo_mensal_contratado' => $contratado,
    ]);
}

test('🔴 assinante anterior conserva o saldo que contratou', function () {
    // Escada 2026-10: Escritório agora declara R$ 0 (cota mensal substitui o saldo incluso) —
    // quem assinou vendo R$ 160 continua recebendo R$ 160 mesmo assim, porque o congelamento lê
    // `saldo_mensal_contratado`, nunca o valor atual do plano.
    $sub = assinaturaCom('escritorio', contratado: 160.00);

    expect($sub->saldoMensalDevido())->toBe(160.00)
        ->and((float) $sub->plan->creditos_inclusos)->toBe(0.0);
});

test('assinante novo recebe o saldo do plano', function () {
    // Sem valor contratado gravado, vale o plano — é o caso de quem assina depois da mudança.
    // Escada 2026-10: Escritório agora declara R$ 0 de saldo incluso (a cota mensal é quem
    // entrega o benefício), então um assinante novo sem valor congelado recebe 0 aqui mesmo.
    $sub = assinaturaCom('escritorio');

    expect($sub->saldoMensalDevido())->toBe(0.00);
});

test('contratado ZERO e contratado AUSENTE sao coisas diferentes', function () {
    // 🔴 `0.0` é uma decisão ("esta assinatura não recebe saldo"); `null` é "não foi gravado".
    // Tratar os dois igual devolveria o saldo do plano a quem foi deliberadamente zerado.
    // Escada 2026-10: os quatro pagos passaram a declarar `creditos_inclusos = 0`, então um plano
    // pago não demonstra mais o contraste (as duas contas dariam 0.0 de qualquer jeito) — usa o
    // `enterprise` (ainda com R$ 400 declarado, plano do trial fora da vitrine) para manter a
    // diferença visível.
    $zerado = assinaturaCom('enterprise', contratado: 0.0);
    $ausente = assinaturaCom('enterprise');

    expect($zerado->saldoMensalDevido())->toBe(0.0)
        ->and($ausente->saldoMensalDevido())->toBe(400.00);
});

test('o congelamento vale para qualquer tier, nao so os que baixaram', function () {
    $topo = assinaturaCom('enterprise', contratado: 750.00);

    expect($topo->saldoMensalDevido())->toBe(750.00)
        ->and((float) $topo->plan->creditos_inclusos)->toBe(400.00);
});

test('a concessao mensal usa o saldo devido, nao o do plano', function () {
    // É o ponto que efetivamente credita. Sem ler daqui, o congelamento seria decorativo.
    $sub = assinaturaCom('escritorio', contratado: 160.00);

    app(\App\Services\Subscription\ConcederSaldoService::class)->conceder($sub);

    expect(round((float) $sub->fresh()->creditos_inclusos_saldo, 2))->toBe(160.00);
});
