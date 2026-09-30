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
