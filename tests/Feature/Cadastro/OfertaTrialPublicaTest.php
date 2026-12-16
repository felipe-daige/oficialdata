<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

dataset('paginas que prometem o trial', [
    'cadastro' => '/cadastro',
    'soluções' => '/solucoes',
    'contadores' => '/solucoes/contadores',
    'advocacia' => '/advocacia',
    'imobiliárias' => '/imobiliarias',
    'crédito e cobrança' => '/credito-e-cobranca',
    'empresas' => '/empresas',
    'preços' => '/precos',
]);

it('anuncia o trial de três dias sujeito à aprovação, sem promessa de saldo', function (string $url) {
    $this->followingRedirects()->get($url)->assertOk()->assertSee('3 dias')->assertSee('aprova')->assertDontSee('ganhe até R$');
})->with('paginas que prometem o trial');
