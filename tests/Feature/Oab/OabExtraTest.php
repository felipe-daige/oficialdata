<?php

use App\Models\AccountSubscription;
use App\Models\OabMonitorada;
use App\Models\User;
use App\Services\SaldoService;
use App\Services\Subscription\AddonService;
use Illuminate\Support\Facades\Bus;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

// OAB extra a R$ 19/mês acima do teto do plano pago (Felipe, 2026-10-08). Mesmo motor do assento
// extra: cobra proporcional ao ciclo do saldo e renova junto com a assinatura. Gratuito não compra.

beforeEach(function () {
    Bus::fake();
    config()->set('monitoramento_oab.publico', true);
});

function oabExtraEssencialNoTeto(): User
{
    $user = usuarioNoPlano('essencial');
    OabMonitorada::create(['user_id' => $user->id, 'numero' => '11555', 'uf' => 'SP', 'estados' => ['SP'], 'status' => 'ativa']);

    return $user->fresh();
}

test('no teto do plano pago, a recusa oferece a OAB extra com o preço', function () {
    $user = oabExtraEssencialNoTeto();

    $this->actingAs($user)->postJson('/app/oab', ['oab' => 'MS9117'])
        ->assertStatus(422)
        ->assertJson(['ok' => false, 'upgrade' => true, 'extra' => ['disponivel' => true, 'preco' => 19.0]]);
});

test('comprar a OAB extra debita do saldo e libera mais uma inscrição', function () {
    $user = oabExtraEssencialNoTeto();
    app(SaldoService::class)->add($user, 50, 'manual_add');

    $this->actingAs($user)->postJson('/app/oab/extra')->assertOk()->assertJson(['ok' => true, 'teto' => 2]);

    expect(AccountSubscription::where('user_id', $user->id)->value('oabs_extras'))->toBe(1)
        ->and(app(SaldoService::class)->getBalance($user->fresh()))->toBe(31.00);

    $this->actingAs($user)->postJson('/app/oab', ['oab' => 'MS9117'])->assertOk();
});

test('sem saldo, a compra é recusada e nada muda', function () {
    $user = oabExtraEssencialNoTeto();

    $this->actingAs($user)->postJson('/app/oab/extra')->assertStatus(422)->assertJson(['ok' => false]);

    expect(AccountSubscription::where('user_id', $user->id)->value('oabs_extras'))->toBe(0);
});

test('o Gratuito não compra OAB extra: a recusa pede assinatura', function () {
    $user = User::factory()->create();
    OabMonitorada::create(['user_id' => $user->id, 'numero' => '11555', 'uf' => 'SP', 'estados' => ['SP'], 'status' => 'ativa']);

    $this->actingAs($user)->postJson('/app/oab', ['oab' => 'MS9117'])
        ->assertStatus(422)->assertJson(['extra' => ['disponivel' => false]]);
    $this->actingAs($user)->postJson('/app/oab/extra')->assertStatus(422)->assertJson(['ok' => false]);
});

test('a renovação mensal cobra as OABs extras; sem saldo, elas caem', function () {
    Illuminate\Support\Facades\Notification::fake();
    $user = oabExtraEssencialNoTeto();
    $sub = AccountSubscription::where('user_id', $user->id)->first();
    $sub->update(['oabs_extras' => 2]);
    app(SaldoService::class)->add($user, 50, 'manual_add');

    app(AddonService::class)->cobrarRenovacaoAddons($sub->fresh());
    expect(app(SaldoService::class)->getBalance($user->fresh()))->toBe(12.00);

    app(AddonService::class)->cobrarRenovacaoAddons($sub->fresh());
    expect($sub->fresh()->oabs_extras)->toBe(0);
});
