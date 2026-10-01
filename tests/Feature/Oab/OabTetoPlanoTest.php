<?php

use App\Models\OabMonitorada;
use Illuminate\Support\Facades\Bus;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Bus::fake();
    config()->set('monitoramento_oab.publico', true);
});

function usuarioComTetoOab(?int $teto): \App\Models\User
{
    $user = usuarioNoPlano('essencial');
    $plano = $user->subscription->plan;
    $caps = (array) $plano->capabilities;
    if ($teto === null) {
        unset($caps['oabs_monitoradas']);
    } else {
        $caps['oabs_monitoradas'] = $teto;
    }
    $plano->update(['capabilities' => $caps]);

    return $user->fresh();
}

test('dentro do teto, cadastra', function () {
    $user = usuarioComTetoOab(1);

    $this->actingAs($user)->postJson('/app/oab', ['oab' => 'MS9117'])->assertOk()->assertJson(['ok' => true]);
});

test('no teto, recusa com convite ao upgrade', function () {
    $user = usuarioComTetoOab(1);
    OabMonitorada::create(['user_id' => $user->id, 'numero' => '11555', 'uf' => 'SP', 'estados' => ['SP'], 'status' => 'ativa']);

    $this->actingAs($user)->postJson('/app/oab', ['oab' => 'MS9117'])
        ->assertStatus(422)
        ->assertJson(['ok' => false, 'upgrade' => true]);
});

test('recadastrar a MESMA OAB no teto não é bloqueado', function () {
    $user = usuarioComTetoOab(1);
    OabMonitorada::create(['user_id' => $user->id, 'numero' => '9117', 'uf' => 'MS', 'estados' => ['MS'], 'status' => 'ativa']);

    $this->actingAs($user)->postJson('/app/oab', ['oab' => 'MS9117'])->assertOk();
});

test('sem capability, o admin continua cadastrando (janela fechada de hoje)', function () {
    $user = usuarioComTetoOab(null);
    $user->forceFill(['is_admin' => true])->save();

    $this->actingAs($user)->postJson('/app/oab', ['oab' => 'MS9117'])->assertOk();
});

test('🔴 capability 0 é ZERO, não "sem teto": recusa (F8)', function () {
    $user = usuarioComTetoOab(0);

    $this->actingAs($user)->postJson('/app/oab', ['oab' => 'MS9117'])
        ->assertStatus(422)
        ->assertJson(['ok' => false, 'upgrade' => true, 'erro' => 'Seu plano não inclui monitoramento por OAB. Para usar, assine um plano.']);
});

test('sem capability, o teto é nulo (ausente ≠ 0) (F8)', function () {
    $user = usuarioComTetoOab(null);

    expect(app(\App\Services\Entitlements\EntitlementService::class)->oabsMonitoradasInclusas($user))->toBeNull();
});

test('🔴 trial lê o plano EFETIVO: o plano do trial com 3 OABs deixa cadastrar até 3 (F8)', function () {
    $user = usuarioComTetoOab(0);
    $trial = \App\Models\SubscriptionPlan::where('codigo', config('trial.plano_codigo', 'enterprise'))->firstOrFail();
    $trial->update(['capabilities' => array_merge((array) $trial->capabilities, ['oabs_monitoradas' => 3])]);
    $user->forceFill(['trial_used' => true, 'trial_started_at' => now()->subDay(), 'trial_expires_at' => now()->addDays(20)])->save();
    $user = $user->fresh();
    OabMonitorada::create(['user_id' => $user->id, 'numero' => '11555', 'uf' => 'SP', 'estados' => ['SP'], 'status' => 'ativa']);
    OabMonitorada::create(['user_id' => $user->id, 'numero' => '11556', 'uf' => 'SP', 'estados' => ['SP'], 'status' => 'ativa']);

    $this->actingAs($user)->postJson('/app/oab', ['oab' => 'MS9117'])->assertOk();
    $this->actingAs($user)->postJson('/app/oab', ['oab' => 'MS9118'])->assertStatus(422);
});
