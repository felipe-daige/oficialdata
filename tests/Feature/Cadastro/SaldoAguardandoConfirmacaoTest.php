<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * O trial retido precisa APARECER. Saldo R$ 0,00 sem explicação é indistinguível de "acabou" —
 * e a pessoa que não entende por que está zerada não clica no link do e-mail, ela some.
 */
it('mostra o trial aguardando confirmação para quem não verificou o e-mail', function () {
    $user = User::factory()->create([
        'email_verified_at' => null,
        'trial_used' => false,
        'credits' => 0,
    ]);

    $response = $this->actingAs($user)->get('/app/saldo');

    $response->assertOk();
    $response->assertSee('aguardando a confirmação do seu e-mail', false);
    $response->assertSee(\App\Support\Dinheiro::brl((float) config('trial.saldo_reais')), false);
});

it('não mostra o aviso para quem já confirmou o e-mail', function () {
    $user = User::factory()->create([
        'email_verified_at' => now(),
        'trial_used' => true,
        'credits' => 20,
    ]);

    $response = $this->actingAs($user)->get('/app/saldo');

    $response->assertOk();
    $response->assertDontSee('aguardando a confirmação do seu e-mail', false);
});

it('não oferece trial a quem não verificou mas já usou o dele', function () {
    // Conta anterior à mudança de 2026-09-08: recebeu o trial na porta e nunca confirmou.
    // Prometer o saldo de novo seria mentira — `trial_used` é a trava.
    $user = User::factory()->create([
        'email_verified_at' => null,
        'trial_used' => true,
        'credits' => 12.5,
    ]);

    $response = $this->actingAs($user)->get('/app/saldo');

    $response->assertOk();
    $response->assertDontSee('aguardando a confirmação do seu e-mail', false);
});
