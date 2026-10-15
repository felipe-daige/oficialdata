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

it('oferece destinos públicos para as ferramentas da rotina', function () {
    $home = get('/')->assertOk();
    $sitemap = get('/sitemap.xml')->assertOk();

    foreach (FerramentasPublicas::all() as $slug => $produto) {
        $url = route('solucoes.ferramenta', ['ferramenta' => $slug]);
        $home->assertSee($url, false);
        $sitemap->assertSee(Marca::url('/solucoes/'.$slug), false);
    }

    $home->assertSee('Uma conta para a rotina inteira.')->assertSee('Do resultado ao dossiê.');
});

it('recusa slugs desconhecidos sem prejudicar as páginas por profissão', function () {
    get('/solucoes/ferramenta-inexistente')->assertNotFound();
    foreach (['advogados', 'contadores', 'imobiliarias'] as $slug) {
        get('/solucoes/'.$slug)->assertOk();
    }
});
