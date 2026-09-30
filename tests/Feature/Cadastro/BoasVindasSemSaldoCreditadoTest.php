<?php

use App\Models\User;
use App\Notifications\BoasVindasNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** Desde 2026-09-30 o cadastro não concede saldo: o e-mail convida para o bônus de qualificação. */
it('convida para o formulário do bônus com o teto do config', function () {
    $user = User::factory()->create(['name' => 'Joana']);

    $corpo = (new BoasVindasNotification(\App\Support\TrialOferta::maximo()))->toMail($user)->render()->toHtml();

    expect($corpo)->toContain('/app/ganhe-saldo')
        ->toContain(number_format(\App\Support\TrialOferta::maximo(), 2, ',', '.'))
        ->not->toContain('Corporativo')
        ->not->toContain('volta ao Gratuito');
});
