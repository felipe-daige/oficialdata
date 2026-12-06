<?php

use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Support\Consultas\AcordoComercial;
use Illuminate\Support\Facades\DB;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * "O comprador tem assinatura paga?" — perguntado UMA vez por request, não uma por fonte.
 *
 * `AcordoComercial::temAssinaturaPaga()` fazia `User::find` + dono da conta + assinatura + plano a
 * cada preço, e o catálogo pergunta por fonte. Medido em 2026-10-14 na tela de fontes da conta 1:
 * 1.180 queries, ~1.000 delas desta pergunta, 3,6 s de servidor — e o "Consultar novamente" do
 * lote 930 levou 8,5 s para abrir.
 */
function consultasDeAssinatura(callable $acao): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $acao();
    $n = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from "account_subscriptions"'))->count();
    DB::disableQueryLog();

    return $n;
}

it('🔴 o catálogo inteiro resolve a assinatura do comprador poucas vezes, não uma por fonte', function () {
    $user = usuarioNoPlano('profissional');
    app()->forgetScopedInstances();
    // A tela que lista o catálogo é `GET /app/consultas`, que reaproveita conta e plano por request
    // (`LeituraProcessos`, 03/12/2026). Fora dela (POST de orçamento) a leitura é refeita de propósito.
    app()->instance('request', Illuminate\Http\Request::create('/app/consultas', 'GET'));

    $n = consultasDeAssinatura(fn () => app(CatalogoFontesAvulsas::class)->grupos(null, $user->id));

    // Antes: 191 neste ponto (uma por fonte precificada). O que sobra é o `ExigeDeposito`, uma
    // pergunta por fonte da lista fixa de depósito (cartórios, Cenprot) — não cresce com o catálogo.
    expect($n)->toBeLessThanOrEqual(15);
});

it('o piso acompanha a assinatura: pago não tem piso de R$ 1,00, Gratuito tem', function () {
    $pago = usuarioNoPlano('profissional');
    $gratuito = usuarioNoPlano('free');
    app()->forgetScopedInstances();

    expect(AcordoComercial::piso('fonte_inexistente_teste', 0.5, $pago->id))->toBe(0.5)
        ->and(AcordoComercial::piso('fonte_inexistente_teste', 0.5, $gratuito->id))->toBe(1.0);
});

it('o memo vale só dentro do request ou do job: assinatura que muda é lida de novo no próximo', function () {
    // O worker da fila é processo longo. Memo que sobrevivesse ao job cobraria o próximo cliente
    // com o plano de antes — o container zera instâncias `scoped` entre jobs.
    $user = usuarioNoPlano('free');
    app()->forgetScopedInstances();
    expect(AcordoComercial::piso('fonte_inexistente_teste', 0.5, $user->id))->toBe(1.0);

    AccountSubscription::where('user_id', $user->id)->update([
        'subscription_plan_id' => SubscriptionPlan::where('codigo', 'profissional')->value('id'),
    ]);
    app()->forgetScopedInstances();

    expect(AcordoComercial::piso('fonte_inexistente_teste', 0.5, $user->id))->toBe(0.5);
});

it('🔴 fora da tela GET o catálogo também lê o plano poucas vezes', function () {
    // POST de orçamento, Clara, vitrine e jobs chamam `grupos()` fora do `GET /app/consultas`, onde o
    // memo por request não vale. Antes de `LeituraProcessos::durante()`: 35 leituras de assinatura
    // por chamada (06/12/2026). A cobrança SEGUINTE continua relendo: o memo morre com a chamada.
    $user = usuarioNoPlano('profissional');
    app()->forgetScopedInstances();
    app()->instance('request', Illuminate\Http\Request::create('/app/consultas/orcamento', 'POST'));

    $n = consultasDeAssinatura(fn () => app(CatalogoFontesAvulsas::class)->grupos(null, $user->id));

    expect($n)->toBeLessThanOrEqual(5);
});
