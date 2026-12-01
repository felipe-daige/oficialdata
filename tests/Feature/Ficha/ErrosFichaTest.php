<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

it('todo erro no host da Ficha sai com a cara da Ficha e o status original', function (int $status) {
    config(['app.debug' => false]);
    Route::get('/css/erro-de-teste', fn () => $status === 500 ? throw new RuntimeException('x') : abort($status));

    $this->get('https://fichadoimovel.com.br/css/erro-de-teste')->assertStatus($status)
        ->assertSee('Um produto OficialData')->assertDontSee('/app/dashboard')->assertDontSee('| OficialData');
})->with([403, 419, 429, 500, 503]);

it('método errado no host da Ficha também, mantendo o cabeçalho Allow', function () {
    config(['app.debug' => false]);

    $this->post('https://fichadoimovel.com.br/')->assertStatus(405)
        ->assertSee('Um produto OficialData')->assertHeader('Allow');
});

it('na OficialData os erros seguem os dela', function () {
    config(['app.debug' => false]);
    Route::get('/erro-de-teste', fn () => throw new RuntimeException('x'));

    $this->get('https://oficialdata.com.br/erro-de-teste')->assertStatus(500)->assertDontSee('Ficha do Imóvel');
});

it('JSON no host da Ficha continua JSON', function () {
    $this->getJson('https://fichadoimovel.com.br/login')->assertNotFound()->assertHeader('Content-Type', 'application/json');
});

it('com a config ligada e sem as rotas da Ficha, fecha em vez de servir a OficialData', function () {
    Route::setRoutes(new RouteCollection);

    $this->get('https://fichadoimovel.com.br/')->assertNotFound();
});

it('com a config ligada e cache de rotas antigo, a home da OficialData não vaza', function () {
    $semFicha = new RouteCollection;
    foreach (Route::getRoutes() as $rota) {
        if (! str_starts_with((string) $rota->getName(), 'ficha.')) {
            $semFicha->add($rota);
        }
    }
    Route::setRoutes($semFicha);

    $this->get('https://fichadoimovel.com.br/')->assertNotFound()->assertDontSee('Consultas, processos e gestão');
});
