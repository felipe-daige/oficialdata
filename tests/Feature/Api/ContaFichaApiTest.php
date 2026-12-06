<?php

use App\Models\Account;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\CatalogoApisProprias;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('reserva a consulta investigativa e a tarifa interna para a conta parceira', function () {
    $titular = User::factory()->create();
    $conta = Account::firstOrCreate(['owner_user_id' => $titular->id], ['nome' => 'Ficha']);
    $outro = User::factory()->create();
    $comum = Account::firstOrCreate(['owner_user_id' => $outro->id], ['nome' => 'Outra']);
    foreach (['contas', 'isentas', 'marca_ficha'] as $lista) {
        config(["api.relatorios.$lista" => [$conta->id]]);
    }

    $catalogo = app(CatalogoApisProprias::class);
    $spec = $catalogo->porSlug('ficha-investigativa-cpf');
    expect($catalogo->roteavel($spec))->toBeTrue()
        ->and($catalogo->abertaPara($spec, $conta))->toBeTrue()
        ->and($catalogo->abertaPara($spec, $comum))->toBeFalse();

    $fontes = app(CatalogoFontesAvulsas::class);
    $alvo = ['canal' => 'api'];
    expect($fontes->precificar(['participacao_societaria'], $titular->id, $alvo)['total'])->toBe(0.0)
        ->and($fontes->precificar(['participacao_societaria'], $outro->id, $alvo)['total'])->toBeGreaterThan(0);
});
