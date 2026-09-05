<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

it('emite o registry da palette no layout autenticado', function () {
    $user = User::factory()->trialAtivo()->create();

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();

    expect($html)
        ->toContain('window.paletteRegistry')
        // /app/consulta/painel virou 301 pra /app/consultas e saiu do registry;
        // a assertion tinha ficado presa no destino antigo. @json escapa as barras.
        ->toContain('\/app\/consultas');
});

it('não expõe destinos admin no registry de usuário comum', function () {
    $user = User::factory()->trialAtivo()->create(['is_admin' => false]);

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();

    expect($html)->not->toContain('\/app\/admin\/usuarios');
});

it('expõe destinos admin no registry de admin', function () {
    $user = User::factory()->trialAtivo()->create(['is_admin' => true]);

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();

    expect($html)->toContain('\/app\/admin\/usuarios');
});

it('respeita a flag da busca avulsa no registry', function () {
    config()->set('clearance.busca_avulsa.habilitada', false);
    $user = User::factory()->trialAtivo()->create();

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();

    expect($html)->not->toContain('\/app\/clearance\/buscar');
});

it('carrega o script da command palette no layout', function () {
    $user = User::factory()->trialAtivo()->create();

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();

    expect($html)->toContain('js/command-palette.js');
});
