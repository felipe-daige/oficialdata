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

// 16/11/2026: o TRF3 lê o 1º grau pelo PJe 1.x (`pje_legado`) e o 2º pela API 2.x (`pje_consulta_publica`).
// É o MESMO sistema (PJe), lido por robô nosso nas duas pontas — o processo que sobe em recurso tem de
// ser acompanhado. Gêmea PAGA continua fora: o e-SAJ não ganha irmã na InfoSimples.
it('liga 1º e 2º grau do TRF3 entre as duas famílias de PJe nossas, e não liga robô a gêmea paga', function () {
    config(['consultas.providers.pje_legado.portais.trf3.habilitado' => true,
        'consultas.providers.pje_consulta_publica.portais.trf3.segundo-grau.via_navegador' => false]);
    [$g1, $g2] = [new \App\Services\Consultas\Fontes\Advocacia\Trf3PjePrimeiroGrauFonte, new \App\Services\Consultas\Fontes\Advocacia\Trf3PjeSegundoGrauFonte];
    $router = routerCom([$g1, $g2], ['trf3_pje_primeiro_grau', 'trf3_pje_segundo_grau']);

    expect($router->outroGrau($g1, '5000001-11.2024.4.03.6100', 1)?->chave())->toBe('trf3_pje_segundo_grau')
        ->and($router->outroGrau($g2, '5000001-11.2024.4.03.6100', 2)?->chave())->toBe('trf3_pje_primeiro_grau');

    [$pago, $proprio] = [new \App\Services\Consultas\Fontes\Advocacia\TjspPrimeiroGrauFonte, new \App\Services\Consultas\Fontes\Advocacia\TjspEsajSegundoGrauFonte];
    expect(routerCom([$pago, $proprio], ['tjsp_primeiro_grau', 'tjsp_esaj_segundo_grau'])->outroGrau($pago, '1000001-11.2024.8.26.0100', 1))->toBeNull();
});
