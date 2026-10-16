<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjalEsajPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjalEsajSegundoGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjmtProcessosFonte;
use App\Services\Monitoramento\TribunalRouter;

function routerCom(array $fontes, array $liberadas): TribunalRouter
{
    config(['advocacia.fontes_publicas_liberadas' => $liberadas, 'consultas.providers.tjmt_consulta.habilitado' => true]);

    return new TribunalRouter(new FonteRegistry($fontes));
}

it('acha a fonte do outro grau do mesmo tribunal e do mesmo sistema, nos dois sentidos', function () {
    [$g1, $g2] = [new TjalEsajPrimeiroGrauFonte, new TjalEsajSegundoGrauFonte];
    $router = routerCom([$g1, $g2], ['tjal_esaj_primeiro_grau', 'tjal_esaj_segundo_grau']);

    expect($router->outroGrau($g1, '0700001-00.2025.8.02.0001', 1)?->chave())->toBe('tjal_esaj_segundo_grau')
        ->and($router->outroGrau($g2, '0700001-00.2025.8.02.0001', 2)?->chave())->toBe('tjal_esaj_primeiro_grau');
});

it('não há outro grau para fonte que já atende os dois nem para irmã fora de venda', function () {
    $tjmt = new TjmtProcessosFonte;
    expect(routerCom([$tjmt], ['tjmt_processos'])->outroGrau($tjmt, '0007620-10.2019.8.11.0004', 1))->toBeNull();

    [$g1, $g2] = [new TjalEsajPrimeiroGrauFonte, new TjalEsajSegundoGrauFonte];
    expect(routerCom([$g1, $g2], ['tjal_esaj_primeiro_grau'])->outroGrau($g1, '0700001-00.2025.8.02.0001', 1))->toBeNull();
});
