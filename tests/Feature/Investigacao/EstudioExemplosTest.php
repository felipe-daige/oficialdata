<?php

use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;

// A Prévia do catálogo do Estúdio lê public/js/estudio-exemplos.js. Toda fonte que o catálogo
// pode mostrar tem exemplo, e nenhum exemplo sobra de fonte que saiu.
function exemplosEstudio(): array
{
    $js = file_get_contents(public_path('js/estudio-exemplos.js'));
    $json = trim(substr($js, strpos($js, 'window.estudioExemplos=') + strlen('window.estudioExemplos=')));

    return json_decode(rtrim($json, ';'), true, 512, JSON_THROW_ON_ERROR);
}

function chavesCatalogoEstudio(): array
{
    // Admin vê também as fontes em beta, que o catálogo do Estúdio mostra a ele.
    $user = User::factory()->create();
    $user->forceFill(['is_admin' => true])->save();
    $chaves = ['busca_processual_nacional' => true];
    foreach (['PF', 'PJ'] as $tipo) {
        foreach (app(CatalogoFontesAvulsas::class)->grupos($tipo, $user->id) as $grupo) {
            foreach ($grupo['fontes'] as $fonte) {
                $chaves[$fonte['chave']] = true;
            }
        }
    }

    return array_keys($chaves);
}

it('tem exemplo para cada fonte do catálogo do Estúdio e nenhum a mais', function () {
    $exemplos = array_keys(exemplosEstudio());
    $catalogo = chavesCatalogoEstudio();

    // Fonte com portão próprio (a cadeia dominial) some do catálogo de teste e continua registrada.
    $sobrando = array_filter(array_diff($exemplos, $catalogo), fn ($k) => app(FonteRegistry::class)->get($k) === null);

    expect(array_values(array_diff($catalogo, $exemplos)))->toBe([])
        ->and(array_values($sobrando))->toBe([]);
});

it('escreve os exemplos no formato da tela real, sem travessão', function () {
    foreach (exemplosEstudio() as $chave => $exemplo) {
        expect(array_intersect(array_keys($exemplo), ['title', 'facts', 'note', 'groups']))->toBe([], $chave);
        if (isset($exemplo['dados'])) {
            expect($exemplo['dados'])->toBeArray($chave);
        } else {
            expect($exemplo['titulo'] ?? null)->toBeString($chave)
                ->and($exemplo['campos'] ?? null)->toBeArray($chave)
                ->and($exemplo['nota'] ?? null)->toBeString($chave);
        }
        expect(json_encode($exemplo, JSON_UNESCAPED_UNICODE))->not->toContain('—', $chave);
    }
});
