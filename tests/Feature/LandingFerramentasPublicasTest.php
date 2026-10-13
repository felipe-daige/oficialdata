<?php

use App\Support\Landing\FerramentasPublicas;
use App\Support\Marca;

use function Pest\Laravel\get;

it('abre cada ferramenta sem login com canonical e recursos acessíveis', function (string $slug) {
    $produto = FerramentasPublicas::all()[$slug];
    $response = get('/solucoes/'.$slug)->assertOk()
        ->assertSee(Marca::url('/solucoes/'.$slug), false)
        ->assertSee(match ($slug) {
            'consultas' => 'Decida com mais segurança.',
            'monitoramento' => 'O contexto acompanha.',
            default => $produto['titulo'],
        })
        ->assertSee(route('signup'), false);

    foreach ($produto['opcoes'] as [$ancora, $rotulo]) {
        $response->assertSee('id="'.$ancora.'"', false)->assertSee($rotulo);
    }
})->with(FerramentasPublicas::SLUGS);

it('oferece destinos públicos para todas as opções do fluxograma e do painel', function () {
    $home = get('/')->assertOk();
    $sitemap = get('/sitemap.xml')->assertOk();

    foreach (FerramentasPublicas::all() as $slug => $produto) {
        $url = route('solucoes.ferramenta', ['ferramenta' => $slug]);
        $home->assertSee($url, false);
        $sitemap->assertSee(Marca::url('/solucoes/'.$slug), false);
    }

    // O hero apresenta uma seleção; o painel mantém o catálogo completo.
    foreach (['consultas' => [0, 1, 2], 'investigacao' => [0, 1], 'calculadoras' => [0, 1, 2], 'monitoramento' => [0, 2]] as $slug => $indices) {
        $url = route('solucoes.ferramenta', ['ferramenta' => $slug]);
        foreach ($indices as $indice) {
            $ancora = FerramentasPublicas::all()[$slug]['opcoes'][$indice][0];
            $home->assertSee($url.'#'.$ancora, false);
        }
    }
});

it('recusa slugs desconhecidos sem prejudicar as páginas por profissão', function () {
    get('/solucoes/ferramenta-inexistente')->assertNotFound();
    foreach (['advogados', 'contadores', 'imobiliarias'] as $slug) {
        get('/solucoes/'.$slug)->assertOk();
    }
});
