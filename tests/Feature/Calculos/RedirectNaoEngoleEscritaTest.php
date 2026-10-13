<?php

use Illuminate\Http\Request;
use Illuminate\Routing\CompiledRouteCollection;
use Illuminate\Support\Facades\Route;

/**
 * `Route::redirect()` registra TODOS os verbos. Na coleção não compilada (a da suíte) a rota
 * POST declarada depois, na mesma URI, sobrescreve a do redirect — então o teste de controller
 * passava. Com `route:cache` (produção) o matcher compilado entrega a PRIMEIRA que casa: o
 * redirect. Foi o bug de 2026-07-31 a 2026-09-25 em /app/atualizacao-judicial e
 * /app/custo-processo — o Salvar voltava para a listagem e nada gravava.
 *
 * Por isso o teste compila a coleção do mesmo jeito que o `route:cache` e casa o request nela.
 */
function rotaCompilada(string $metodo, string $uri): \Illuminate\Routing\Route
{
    $compilada = Route::getRoutes()->compile();

    $colecao = (new CompiledRouteCollection($compilada['compiled'], $compilada['attributes']))
        ->setRouter(app('router'))
        ->setContainer(app());

    return $colecao->match(Request::create($uri, $metodo));
}

it('entrega o POST de salvar ao store, não ao redirect, com as rotas compiladas', function (string $uri, string $acao) {
    expect(rotaCompilada('POST', $uri)->getActionName())->toBe($acao);
})->with([
    'atualização' => ['/app/atualizacao-judicial', 'App\Http\Controllers\Dashboard\AtualizacaoJudicialController@store'],
    'custo' => ['/app/custo-processo', 'App\Http\Controllers\Dashboard\CustoProcessoController@store'],
]);

it('não deixa redirect de rota ANY dividir URI com rota de escrita', function () {
    $rotas = collect(Route::getRoutes()->getRoutes());

    $conflitos = $rotas
        ->filter(fn ($r) => str_contains($r->getActionName(), 'RedirectController'))
        ->flatMap(fn ($redirect) => $rotas
            ->filter(fn ($o) => $o !== $redirect && $o->uri() === $redirect->uri())
            ->map(fn ($o) => $o->uri().' '.implode('|', $o->methods())))
        ->values()
        ->all();

    expect($conflitos)->toBe([]);
});
