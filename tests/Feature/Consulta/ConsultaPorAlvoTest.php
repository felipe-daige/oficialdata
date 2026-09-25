<?php

use App\Models\User;
use App\Support\ConsultaPorAlvo;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

it('fecha para quem nao e admin com a flag desligada', function () {
    config(['consulta_alvo.publico' => false]);
    expect(ConsultaPorAlvo::liberadaPara(User::factory()->create(['is_admin' => false])))->toBeFalse();
});

it('abre para admin com a flag desligada', function () {
    config(['consulta_alvo.publico' => false]);
    expect(ConsultaPorAlvo::liberadaPara(User::factory()->create(['is_admin' => true])))->toBeTrue();
});

it('abre para todos com a flag ligada', function () {
    config(['consulta_alvo.publico' => true]);
    expect(ConsultaPorAlvo::liberadaPara(User::factory()->create(['is_admin' => false])))->toBeTrue();
});

it('fecha para visitante sem usuario', function () {
    config(['consulta_alvo.publico' => true]);
    expect(ConsultaPorAlvo::liberadaPara(null))->toBeFalse();
});
