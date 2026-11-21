<?php

use App\Models\User;
use App\Notifications\BoasVindasNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** Desde 2026-09-30 o cadastro não concede saldo: o e-mail convida para o bônus de qualificação. */
it('convida para o formulário do bônus com o teto do config', function () {
    $user = User::factory()->create(['name' => 'Joana']);

    $corpo = (new BoasVindasNotification)->toMail($user)->render()->toHtml();

    // 🔴 Nenhum valor em R$ aqui: `TrialOferta::maximo()` é R$ 0,00 e o trial aprovado empresta o
    // PLANO, não saldo. O e-mail que imprimisse "R$ 0,00" prometeria um bônus que não existe.
    expect($corpo)->toContain('/app/ganhe-saldo')
        ->toContain(\App\Support\TrialOferta::plano())
        ->not->toContain('R$ 0,00')
        ->not->toContain('Corporativo')
        ->not->toContain('volta ao Gratuito');
});
