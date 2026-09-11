<?php

use App\Models\User;
use App\Notifications\BoasVindasNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** O e-mail acompanha a concessão de saldo e benefícios no cadastro. */
it('informa saldo disponível desde o cadastro', function () {
    $user = User::factory()->create(['name' => 'Joana']);

    $corpo = (new BoasVindasNotification(config('trial.saldo_reais'), config('trial.validade_dias')))->toMail($user)->render()->toHtml();

    expect($corpo)->toContain('Saldo de boas-vindas · disponível')->toContain('a partir do cadastro');
});

it('informa Corporativo e retorno ao Gratuito sem exigir confirmação para o saldo', function () {
    $user = User::factory()->create(['name' => 'Joana']);

    $corpo = (new BoasVindasNotification(config('trial.saldo_reais'), config('trial.validade_dias')))->toMail($user)->render()->toHtml();

    expect($corpo)->toContain('benefícios do Corporativo')->toContain('volta ao Gratuito')
        ->not->toContain('aguardando confirmação');
});
