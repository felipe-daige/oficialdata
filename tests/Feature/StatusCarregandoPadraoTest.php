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

it('renderiza o pill de carregamento no dashboard de notas e no BI', function () {
    $user = User::factory()->create();

    // A home logada (`/app/dashboard`) virou o painel "Ao vivo" em 15/10/2026, sem filtro que recarregue.
    foreach (['/app/notas/dashboard', '/app/bi/dashboard'] as $rota) {
        $resposta = actingAs($user)->get($rota);

        $resposta->assertOk();
        $resposta->assertSee('data-status-carregando', false);
        $resposta->assertSee('data-status-spinner', false);
        $resposta->assertSee('data-status-texto', false);
    }
});

it('marca as regiões que recarregam com data-carregando', function () {
    $user = User::factory()->create();

    // BI: KPIs consolidados (as tabs entram pelo seletor .bi-tab-content no JS).
    actingAs($user)->get('/app/bi/dashboard')
        ->assertOk()
        ->assertSee('data-carregando', false);
});

it('não tem mais botão Filtrar no dashboard de notas: o filtro aplica sozinho', function () {
    $user = User::factory()->create();

    actingAs($user)->get('/app/notas/dashboard')
        ->assertOk()
        ->assertDontSee('dnf-btn-filtrar', false);
});
