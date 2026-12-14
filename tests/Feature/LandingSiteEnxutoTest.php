<?php

use App\Support\Marca;

use function Pest\Laravel\get;

// Site enxuto (10/12/2026): home, quatro páginas por público, preços e a vitrine do cartório. O blog,
// /duvidas, /inicio e /solucoes passam para a home com 301, sem perder backlink.

it('passa o blog inteiro para a home', function (string $uri) {
    get($uri)->assertStatus(301)->assertRedirect('/');
})->with([
    '/conteudos',
    '/conteudos/efd',
    '/conteudos/checklist-de-revisao-da-efd-antes-da-entrega',
    '/blog',
    '/blog/efd',
    '/blog/tema/consultas',
    '/blog/checklist-de-revisao-da-efd-antes-da-entrega',
]);

it('passa /inicio, /solucoes e /duvidas para a home', function () {
    get('/inicio')->assertStatus(301)->assertRedirect('/');
    get('/solucoes')->assertStatus(301)->assertRedirect('/');
    get('/duvidas')->assertStatus(301)->assertRedirect('/#duvidas');
    get('/')->assertOk()->assertSee('id="duvidas"', false);
});

it('tira as páginas que saíram do sitemap, do rodapé e do resumo para IAs', function () {
    $sitemap = get('/sitemap.xml')->assertOk()->getContent();
    foreach (['/conteudos', '/duvidas', '/blog', '/inicio'] as $saiu) {
        expect($sitemap)->not->toContain(Marca::url($saiu));
    }

    get('/')->assertOk()
        ->assertSee('aria-label="Links do rodapé"', false)
        ->assertDontSee('href="/conteudos"', false)
        ->assertDontSee('>Conteúdos</a>', false)
        ->assertSee('>Imóveis e cartório</a>', false)
        ->assertSee('>Consulta CNPJ grátis</a>', false);

    get('/llms.txt')->assertOk()
        ->assertDontSee(Marca::url('/conteudos'), false)
        ->assertDontSee(Marca::url('/duvidas'), false)
        ->assertDontSee(Marca::url('/solucoes/consultas'), false)
        ->assertSee(Marca::url('/solucoes/imoveis'), false);
});

it('mantém o header público fixo e acessível durante a rolagem mobile', function () {
    get('/')
        ->assertOk()
        ->assertSee('.lp-header-burger {', false)
        ->assertSee('display: none', false)
        ->assertSee('@media (max-width: 1023px)', false)
        ->assertSee('.lp-header-burger { display: inline-flex; }', false)
        ->assertSee('position: fixed', false)
        ->assertSee('lp-header-mobile-spacer', false)
        ->assertSee('aria-controls="mobile-menu"', false)
        ->assertSee('aria-expanded="false"', false)
        ->assertSee('max-height: calc(100dvh', false);
});
