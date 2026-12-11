<?php

use App\Support\Landing\FerramentasPublicas;
use App\Support\Marca;

use function Pest\Laravel\get;

// Desde 10/12/2026 a vitrine do cartório é a única página de ferramenta no ar; as outras sete passam
// para a página por público mais próxima.
it('abre a vitrine do cartório sem login com canonical e as seções', function () {
    $produto = FerramentasPublicas::all()['imoveis'];
    $response = get('/solucoes/imoveis')->assertOk()
        ->assertSee(Marca::url('/solucoes/imoveis'), false)
        ->assertSee($produto['titulo'])
        ->assertSee(route('signup'), false)
        ->assertDontSee('Continue explorando a plataforma');

    foreach ($produto['opcoes'] as [$ancora, $rotulo]) {
        $response->assertSee('id="'.$ancora.'"', false)->assertSee($rotulo);
    }
});

it('passa cada ferramenta antiga para a página mais próxima', function (string $slug, string $destino) {
    get('/solucoes/'.$slug)->assertStatus(301)->assertRedirect($destino);
})->with([
    ['consultas', '/'],
    ['investigacao', '/'],
    ['relatorios', '/'],
    ['calculadoras', '/advocacia'],
    ['monitoramento', '/advocacia'],
    ['escritorio', '/advocacia'],
    ['fiscal', '/'],
]);

it('cobre com 301 toda ferramenta do catálogo que não tem mais página', function () {
    foreach (array_diff(FerramentasPublicas::SLUGS, ['imoveis']) as $slug) {
        expect(get('/solucoes/'.$slug)->getStatusCode())->toBe(301, $slug);
    }
});

it('liga só a vitrine do cartório no rodapé e no sitemap', function () {
    $home = get('/')->assertOk();
    $sitemap = get('/sitemap.xml')->assertOk();

    $home->assertSee(route('solucoes.ferramenta', ['ferramenta' => 'imoveis']), false);
    $sitemap->assertSee(Marca::url('/solucoes/imoveis').'</loc>', false);

    foreach (array_diff(FerramentasPublicas::SLUGS, ['imoveis']) as $slug) {
        $home->assertDontSee('/solucoes/'.$slug.'"', false);
        $sitemap->assertDontSee(Marca::url('/solucoes/'.$slug).'</loc>', false);
    }
});

it('recusa slugs desconhecidos sem prejudicar as páginas por profissão', function () {
    get('/solucoes/ferramenta-inexistente')->assertNotFound();
    get('/solucoes/contadores')->assertStatus(301)->assertRedirect('/');
    // Advocacia e imobiliárias viraram páginas por público (09/12/2026).
    foreach (['advocacia', 'imobiliarias', 'credito-e-cobranca', 'empresas'] as $slug) {
        get('/'.$slug)->assertOk();
    }
});
