<?php

use App\Support\Marca;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\get;

uses(RefreshDatabase::class);

beforeEach(fn () => Http::preventStrayRequests());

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
        ->assertSee('css/navegacao-publica.css?v=', false)
        ->assertSee('js/navegacao-publica.js?v=', false)
        ->assertSee('lp-header-mobile-spacer', false)
        ->assertSee('aria-controls="mobile-menu"', false)
        ->assertSee('aria-expanded="false"', false);

    expect(file_get_contents(public_path('css/navegacao-publica.css')))
        ->toContain('@media (max-width: 1023px)', 'position: fixed', 'max-height: calc(100dvh');
});

it('compartilha os destinos do menu e do rodapé em páginas internas e na home', function (string $url) {
    $html = get($url)->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new DOMXPath($dom);
    $links = fn (string $grupo) => array_map(
        fn ($a) => $a->getAttribute('href'),
        iterator_to_array($xpath->query($grupo.'//a'))
    );

    $desktop = $links('//header//details');
    $mobile = $links('//*[@id="mobile-menu"]');
    $rodape = $links('//footer//nav');
    $home = route('home');
    foreach ([$home.'#fechamento', $home.'#descobre', $home.'#processos', $home.'#duvidas',
        route('consulta'), route('solucoes.ferramenta', ['ferramenta' => 'imoveis']), route('agendar')] as $destino) {
        foreach ([$desktop, $mobile, $rodape] as $urls) {
            expect(array_keys($urls, $destino, true))->toHaveCount(1);
        }
    }
    foreach (['fechamento', 'descobre', 'processos', 'como-funciona', 'duvidas'] as $id) {
        expect($mobile)->toContain($home.'#'.$id);
        if ($url === '/') {
            expect($xpath->query('//section[@id="'.$id.'"]')->length)->toBe(1);
        }
    }

    foreach ($xpath->query('//header//use') as $icone) {
        $id = ltrim($icone->getAttribute('href'), '#');
        expect($xpath->query('//*[@id="'.$id.'"]')->length)->toBe(1);
    }
    expect($xpath->query('//footer//nav//button[@aria-controls]')->length)->toBe(3);
    foreach ($xpath->query('//footer//nav//button') as $botao) {
        expect($xpath->query('//footer//ul[@id="'.$botao->getAttribute('aria-controls').'"]//a')->length)->toBeGreaterThan(0);
    }
    if ($url === '/advocacia') {
        expect($xpath->query('//header//a[@aria-current="page"]')->length)->toBe(2)
            ->and($xpath->query('//footer//a[@aria-current="page"]')->item(0)?->getAttribute('href'))
            ->toBe(route('publico', ['publico' => 'advocacia']));
    }
})->with(['/', '/advocacia', '/termos']);
