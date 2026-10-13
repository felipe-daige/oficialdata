<?php

use App\Http\Controllers\Dashboard\CalculosController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

it('protege a calculadora tributária e o atalho com autenticação', function () {
    foreach (['/app/calculos/regimes-tributarios', '/app/calculos/calculadora-joao', '/calculos/calculadora-joao'] as $url) {
        $route = Route::getRoutes()->match(Request::create($url));
        expect($route->gatherMiddleware())->toContain('auth');
    }
});

it('renderiza a calculadora parcial na navegação SPA', function () {
    $request = Request::create('/app/calculos/regimes-tributarios');
    $request->headers->set('X-Requested-With', 'XMLHttpRequest');
    $view = app(CalculosController::class)->regimesTributarios($request);

    expect($view->name())->toBe('autenticado.calculos.regimes-tributarios')
        ->and($view->render())->toContain('id="regimes-tributarios"', '/js/regimes-tributarios.js', '/css/regimes-tributarios.css');
});

it('usa o shell autenticado no acesso direto', function () {
    $view = app(CalculosController::class)->regimesTributarios(Request::create('/app/calculos/regimes-tributarios'));

    expect($view->name())->toBe('autenticado.layouts.app')
        ->and($view->getData()['initialView'])->toBe('autenticado.calculos.regimes-tributarios');
});
