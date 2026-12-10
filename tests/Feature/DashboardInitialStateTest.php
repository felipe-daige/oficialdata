<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('renderiza o dashboard com o estado inicial do cockpit', function () {
    $user = User::factory()->create(['is_admin' => true]);

    $this->actingAs($user)
        ->get('/app/dashboard?painel=1')
        ->assertOk()
        ->assertViewHas('cockpit')
        ->assertViewHas('clientesOpcoes')
        ->assertSee('data-fornecedores-ranking', false)
        ->assertSee('Compras no período')
        ->assertSee('data-dashboard-stale', false)
        ->assertSee('Base fiscal desatualizada')
        ->assertSee('Importar EFD atualizada');
});

// O "Personalizar" saiu em 2026-08-12. O teste fica para o painel não voltar por reintrodução
// acidental: a visão passou a ser o mecanismo de adaptação da tela, e ter os dois de novo daria
// dois controles para o mesmo resultado.
it('não expõe mais o painel de personalização nem o endpoint de prefs', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/app/dashboard')
        ->assertOk()
        ->assertDontSee('data-personalizar-toggle', false)
        ->assertDontSee('data-pref-card', false);

    $this->actingAs($user)
        ->postJson('/app/dashboard/prefs', ['cards' => ['atividade' => ['visivel' => false]]])
        ->assertNotFound();
});
