<?php

use App\Models\User;
use App\Notifications\BoasVindasNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * O e-mail de boas-vindas é disparado no cadastro, quando o saldo AINDA NÃO existe (2026-09-08).
 * Dizer "já creditamos" ali manda a pessoa abrir o painel esperando R$ 20 e encontrar R$ 0,00 —
 * e é justamente este e-mail que carrega o link de confirmação que libera o valor.
 */
it('não afirma que o saldo já foi creditado', function () {
    $user = User::factory()->create(['name' => 'Joana']);

    $corpo = (new BoasVindasNotification(20.0, 60))->toMail($user)->render()->toHtml();

    expect($corpo)->not->toContain('já creditamos');
});

it('diz que o saldo depende de confirmar o e-mail', function () {
    $user = User::factory()->create(['name' => 'Joana']);

    $corpo = (new BoasVindasNotification(20.0, 60))->toMail($user)->render()->toHtml();

    expect($corpo)->toContain('confirmar seu e-mail');
});
