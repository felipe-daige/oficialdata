<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * O formulário do trial exige e-mail confirmado, e o aviso precisa APARECER: saldo R$ 0,00 sem
 * explicação é indistinguível de "acabou". Desde 13/10/2026 não há bônus de saldo: o convite é
 * para solicitar o trial do Comercial, liberado à mão.
 */
it('convida a confirmar o e-mail para solicitar o trial', function () {
    $user = User::factory()->create([
        'email_verified_at' => null,
        'trial_used' => false,
        'credits' => 0,
    ]);

    $response = $this->actingAs($user)->get('/app/saldo');

    $response->assertOk();
    $response->assertSee('Confirme seu e-mail para solicitar o trial', false);
    $response->assertSee('trial do plano '.\App\Support\TrialOferta::plano().' de '.config('trial.validade_dias').' dias', false);
});

it('não mostra o aviso para quem já confirmou o e-mail', function () {
    $user = User::factory()->create([
        'email_verified_at' => now(),
        'trial_used' => true,
        'credits' => 20,
    ]);

    $response = $this->actingAs($user)->get('/app/saldo');

    $response->assertOk();
    $response->assertDontSee('Confirme seu e-mail para solicitar o trial', false);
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
    $response->assertDontSee('Confirme seu e-mail para solicitar o trial', false);
});
