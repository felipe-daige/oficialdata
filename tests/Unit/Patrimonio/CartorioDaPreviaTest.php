<?php

use App\Services\Patrimonio\CartorioDaPrevia;

uses(Tests\TestCase::class);

/**
 * Os 13 nomes de serventia que a Pesquisa Prévia devolveu na base até 2026-09-24, com o que se lê
 * deles. O nome é o ÚNICO dado de local que a prévia traz além da UF (o CNS não resolve município).
 */
it('lê município e ordinal das grafias reais do ONR', function (string $nome, string $uf, ?string $municipio, ?int $numero) {
    expect(CartorioDaPrevia::ler($nome, $uf))->toBe(['municipio' => $municipio, 'numero' => $numero]);
})->with([
    ['1° OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE MACEIO - AL', 'AL', 'MACEIO', 1],
    ['DOURADOS - REGISTRO DE IMÓVEIS DA 1° CIRCUNSCRIÇÃO', 'MS', 'DOURADOS', 1],
    ['DOURADOS - REGISTRO DE IMÓVEIS DA 2° CIRCUNSCRIÇÃO', 'MS', 'DOURADOS', 2],
    ['1º OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE CAMPO GRANDE  - MS', 'MS', 'CAMPO GRANDE', 1],
    ['1º OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE CAARAPÓ - MS', 'MS', 'CAARAPÓ', 1],
    ['14º OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE SÃO PAULO - SP', 'SP', 'SÃO PAULO', 14],
    ['18º OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE SÃO PAULO - SP', 'SP', 'SÃO PAULO', 18],
    ['4º OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE SÃO PAULO - SP', 'SP', 'SÃO PAULO', 4],
    ['2º OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE CAMPINAS - SP', 'SP', 'CAMPINAS', 2],
    // Sem ordinal: só vira pedido se o município tiver UM registro de imóveis (ver `resolver`).
    ['OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE AMERICANA - SP', 'SP', 'AMERICANA', null],
    ['OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE AVARÉ - SP', 'SP', 'AVARÉ', null],
    ['OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE ARAÇATUBA - SP', 'SP', 'ARAÇATUBA', null],
    ['OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE PIRAJUÍ - SP', 'SP', 'PIRAJUÍ', null],
    // Nome que não diz o local fica sem município — e sem pedido.
    ['RI MARACAJU', 'MS', null, null],
]);

it('confere no snapshot de cartórios: sem ordinal só resolve onde o município tem um RI', function () {
    // O snapshot versionado responde sem rede; o portal nem é consultado.
    $cot = Mockery::mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class);
    $cot->shouldNotReceive('cartorios', 'cartoriosEmCache');
    $r = new CartorioDaPrevia($cot);

    expect($r->resolver('SP', 'OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE AVARÉ - SP'))
        ->toBe(['estado' => 'resolvido', 'municipio' => 'AVARÉ', 'numero' => 1])
        // Grafia sem acento na prévia, com acento no portal: vale a do PORTAL, que é o que a cotação casa.
        ->and($r->resolver('AL', '1° OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE MACEIO - AL')['municipio'])->toBe('MACEIÓ')
        ->and($r->resolver('SP', 'OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE CAMPINAS - SP')['estado'])->toBe('indefinido')
        ->and($r->resolver('SP', '2º OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE CAMPINAS - SP')['numero'])->toBe(2)
        ->and($r->resolver('SP', '9º OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE CAMPINAS - SP')['estado'])->toBe('indefinido')
        ->and($r->resolver('SP', 'OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE ATLÂNTIDA - SP')['estado'])->toBe('indefinido');
});
