<?php

use App\Http\Controllers\Dashboard\ProcessosController;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Fontes\Advocacia\TjspEsajPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TrtProcessosFonte;
use App\Services\Monitoramento\TribunalRouter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;

test('busca documental exclui fonte por numero antes de precificar e preserva fonte documental', function () {
    Http::preventStrayRequests();
    Auth::shouldReceive('id')->andReturn(123);
    config()->set('varredura_judicial.habilitado', true);
    config()->set('varredura_judicial.fontes.tjsp_esaj_primeiro_grau', [
        'pessoas' => ['PJ'], 'evidencia' => 'prova-teste', 'limite' => 'Acervo de teste',
    ]);
    $documental = new TjspEsajPrimeiroGrauFonte;
    $porNumero = new TrtProcessosFonte;
    $router = Mockery::mock(TribunalRouter::class);
    $router->shouldReceive('fontesVendaveis')->once()->andReturn([$documental, $porNumero]);
    $catalogo = Mockery::mock(CatalogoFontesAvulsas::class);
    $catalogo->shouldReceive('chavesDisponiveis')->once()->with(null, 123)->andReturn([$documental->chave(), $porNumero->chave()]);
    $catalogo->shouldReceive('precoDe')->once()->with($documental->chave(), [], 123)->andReturn(1.0);

    $classe = new ReflectionClass(ProcessosController::class);
    $controller = $classe->newInstanceWithoutConstructor();
    $classe->getProperty('router')->setValue($controller, $router);
    $classe->getProperty('catalogo')->setValue($controller, $catalogo);
    $fontes = $classe->getMethod('fontesDeBusca')->invoke($controller);

    expect(array_column($fontes, 'chave'))->toBe([$documental->chave()])
        ->and($fontes[0]['kit_pessoas'])->toBe(['PJ'])
        ->and($fontes[0]['kit_limite'])->toBe('Acervo de teste');
});
