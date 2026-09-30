<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Desde 2026-09-30 o saldo grátis vem do bônus de qualificação, que exige e-mail confirmado. O
 * aviso precisa APARECER. Saldo R$ 0,00 sem explicação é indistinguível de "acabou" —
 * e a pessoa que não entende por que está zerada não clica no link do e-mail, ela some.
 */
it('convida a confirmar o e-mail para ganhar o bônus', function () {
    $user = User::factory()->create([
        'email_verified_at' => null,
        'trial_used' => false,
        'credits' => 0,
    ]);

    $response = $this->actingAs($user)->get('/app/saldo');

    $response->assertOk();
    $response->assertSee('Confirme seu e-mail para ganhar saldo', false);
    $response->assertSee(\App\Support\Dinheiro::brl(\App\Support\TrialOferta::maximo()), false);
});

it('não mostra o aviso para quem já confirmou o e-mail', function () {
    $user = User::factory()->create([
        'email_verified_at' => now(),
        'trial_used' => true,
        'credits' => 20,
    ]);

    $response = $this->actingAs($user)->get('/app/saldo');

    $response->assertOk();
    $response->assertDontSee('Confirme seu e-mail para ganhar saldo', false);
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
    $response->assertDontSee('Confirme seu e-mail para ganhar saldo', false);
});
