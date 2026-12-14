<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

function esqConta(): User
{
    return User::factory()->create(['origem_cadastro' => 'ficha', 'email_verified_at' => now()]);
}

beforeEach(function () {
    config(['app.ficha_compra' => true]);
    Notification::fake();
    $this->h = 'https://fichadoimovel.com.br';
});

it('a área logada traz os sete desenhos e o script, sem id, link ou travessão', function () {
    $html = $this->actingAs(esqConta())->get($this->h.'/app/pedidos')->assertOk()->getContent();
    preg_match_all('#<template data-esqueleto="([a-z]+)">(.*?)</template>#s', $html, $m);
    expect($m[1])->toEqualCanonicalizing(['relatorios', 'pedido', 'pedidos', 'certidoes', 'plano', 'generico', 'ficha']);
    foreach ($m[2] as $t) {
        expect($t)->not->toContain(' id=')->not->toContain('<a ')->not->toContain('—')->toContain('aria-hidden="true"');
    }
    expect($html)->toContain('js/ficha-esqueleto.js?v=');
});

it('cada desenho de página tem o título da página de verdade', function () {
    $u = esqConta();
    foreach (['relatorios' => ['/app/relatorios', 'Meus relatórios'], 'pedidos' => ['/app/pedidos', 'Meus pedidos'],
        'certidoes' => ['/app/certidoes', 'Certidões e pesquisas'], 'plano' => ['/app/plano', 'Plano e crédito']] as $k => [$rota, $titulo]) {
        $html = $this->actingAs($u)->get($this->h.$rota)->assertOk()->getContent();
        $pagina = preg_replace('#<template.*?</template>#s', '', $html);
        expect($pagina)->toContain('<h1>'.$titulo.'</h1>');
        expect(preg_match('#<template data-esqueleto="'.$k.'">(.*?)</template>#s', $html, $t))->toBe(1);
        expect($t[1])->toContain('<h1>'.$titulo.'</h1>');
    }
});

it('o site público e a gaveta não carregam o esqueleto', function () {
    $this->get($this->h.'/')->assertOk()->assertDontSee('data-esqueleto', false)->assertDontSee('ficha-esqueleto.js', false);
    $this->actingAs(esqConta())->get($this->h.'/app/relatorios/posso-comprar/pedir?painel=1')->assertOk()
        ->assertDontSee('data-esqueleto', false)->assertDontSee('ficha-esqueleto.js', false);
});
