<?php

use Illuminate\Support\Facades\Blade;

it('todos os pontos de espera processuais usam a casca canônica', function () {
    foreach (['_banner-progresso', '_progresso-busca', 'oab', 'colagem', 'vigilancia'] as $view) {
        expect(file_get_contents(resource_path('views/autenticado/processos/'.$view.'.blade.php')))
            ->toContain('<x-processos.acompanhamento');
    }
});

it('renderiza identidades distintas sem ids duplicados e escapa conteúdo da parte', function () {
    $html = Blade::render('<x-processos.acompanhamento prefixo="parte-1" :centro="$centro" /><x-processos.acompanhamento prefixo="oab-2" />', [
        'centro' => ['nome' => '<script>alert(1)</script>', 'documento' => '00.000.000/0001-91'],
    ]);
    expect($html)->toContain('id="parte-1-card"', 'id="oab-2-card"', '&lt;script&gt;alert(1)&lt;/script&gt;')
        ->not->toContain('<script>alert(1)</script>');
    preg_match_all('/\sid="([^"]+)"/', $html, $matches);
    expect($matches[1])->toHaveCount(count(array_unique($matches[1])));
});

it('sem total registrado a barra permanece indeterminada', function () {
    $html = Blade::render('<x-processos.acompanhamento prefixo="aguardando" />');
    preg_match('/<progress[^>]+>/', $html, $matches);
    expect($matches[0])->not->toContain('value=')->and($html)->toContain('data-processos-acompanhamento');
});

it('a colagem fornece slots de ação sem criar outro mapa', function () {
    $html = Blade::render('<x-processos.acompanhamento prefixo="lista" contexto="colagem"><x-slot:acoes><a href="/app/processos/acervo">Abrir a gaveta</a></x-slot:acoes></x-processos.acompanhamento>');
    expect(substr_count($html, 'class="rede-map"'))->toBe(1)
        ->and($html)->toContain('Abrir a gaveta', 'data-colagem-titulo', 'data-colagem-centro-total');
});
