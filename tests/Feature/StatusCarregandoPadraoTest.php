<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

// Padrão DS: telas que recarregam via AJAX mostram spinner no pill
// <x-status-carregando> e escurecem só as regiões que de fato recarregam.
// Contrato do markup consumido por public/js/status-carregando.js.

it('serve o helper de status de carregamento no layout autenticado', function () {
    $user = User::factory()->create();

    actingAs($user)->get('/app/dashboard')
        ->assertOk()
        ->assertSee('js/status-carregando.js', false);
});

