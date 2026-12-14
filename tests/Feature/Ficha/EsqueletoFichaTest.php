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

it('pré-busca: site no mouse parado, área no clique, nunca link de uso único, PDF ou saída', function () {
    foreach ([$this->get($this->h.'/'), $this->actingAs(esqConta())->get($this->h.'/app/pedidos')] as $r) {
        expect(preg_match('#<script type="speculationrules">(.*?)</script>#s', $r->assertOk()->getContent(), $m))->toBe(1);
        $p = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR)['prefetch'];
        expect($p)->toHaveCount(2)->and($p[0]['eagerness'])->toBe('moderate')->and($p[1]['eagerness'])->toBe('conservative');
        foreach (['"/entrar/*"', '"/senha/*"', '"/convite/*"', '"/pedidos/*"', '"/documentos/cartorios/*"', '"/documentos/*/cotacao/*"', '"/app/sair"', '[download]', '[target]', '[data-relatorio]', '.a-docs a'] as $x) {
            expect($m[1])->toContain($x);
        }
    }
    $this->actingAs(esqConta())->get($this->h.'/app/relatorios/posso-comprar/pedir?painel=1')
        ->assertOk()->assertDontSee('speculationrules', false);
});

it('pré-busca não vira a página anterior da sessão', function () {
    $this->get($this->h.'/criar-conta')->assertOk();
    $this->get($this->h.'/produtos/posso-comprar', ['Sec-Purpose' => 'prefetch'])->assertOk();
    $this->post($this->h.'/criar-conta', [])->assertRedirect($this->h.'/criar-conta');
});

it('fonte com versão na URL, pré-carga igual', function () {
    $css = file_get_contents(public_path('css/ficha.css'));
    expect(substr_count($css, '.woff2?v=1")'))->toBe(3)->and($css)->not->toContain('.woff2")');
    $this->get($this->h.'/')->assertSee('css/fonts/Manrope-latin.woff2?v=1" as="font"', false);
});

it('início adia só as seções de baixo e as imagens adiadas decodificam fora da vez', function () {
    $html = $this->get($this->h.'/')->assertOk()->getContent();
    expect($html)->toMatch('#<section class="[^"]*\bfi-adiar\b[^"]*" id="documentos"#')
        ->toMatch('#<section class="[^"]*\bfi-adiar\b[^"]*" id="perguntas"#')
        ->not->toMatch('#<section class="[^"]*\bfi-adiar\b[^"]*" id="(topo|fichas)"#');
    preg_match_all('#<img[^>]*loading="lazy"[^>]*>#', $html, $m);
    expect($m[0])->not->toBeEmpty()->each->toContain('decoding="async"');
});

it('troca de página com esmaecer, parado com reduzir movimento, menu fixo', function () {
    $css = file_get_contents(public_path('css/ficha.css'));
    expect($css)->toContain('@view-transition { navigation: auto; }')->toContain('@view-transition { navigation: none; }');
    expect(file_get_contents(public_path('css/ficha-area.css')))->toContain('view-transition-name: ficha-menu')
        ->toContain('view-transition-name: ficha-topo')->toContain('view-transition-name: ficha-barra');
});
