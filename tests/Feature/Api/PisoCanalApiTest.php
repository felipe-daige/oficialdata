<?php

use App\Services\Api\CatalogoApisProprias;
use App\Services\Consultas\Cartorio\EmolumentosOnr;
use App\Services\Consultas\FonteRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * 🔴 A documentação da API (`/docs`) publicava o piso da TELA para matrícula e inteiro teor
 * (2026-10-14: R$ 39,93 e R$ 74,30, com taxa de tela 30/40) quando o integrador paga a taxa do
 * CANAL (15/20 → R$ 24,93 e R$ 54,30). Sem imóvel no alvo a fonte não cota, e o catálogo caía no
 * `precoReferencia()` — que era calculado sem saber o canal.
 */
function pisoEsperado(string $servico, string $fonte, float $taxa): float
{
    return round((float) EmolumentosOnr::piso($servico)['valor'] + 0.48 + $taxa, 2);
}

beforeEach(function () {
    config([
        'planos.onr.taxas' => ['pesquisa_previa_bens' => 30.0, 'registradores_matricula' => 30.0, 'registradores_certidao' => 40.0],
        'api.onr_taxas' => ['pesquisa_previa_bens' => 10.0, 'registradores_matricula' => 15.0, 'registradores_certidao' => 20.0],
        'api.piloto_contas' => [],
    ]);
});

// Felipe, 25/11/2026: sem plano, a API cobra a taxa da TELA (30/40), então o piso publicado é o dela.
it('a doc da API publica o piso da matrícula e do inteiro teor com a taxa de quem não tem plano', function () {
    $catalogo = app(CatalogoApisProprias::class);

    expect(min(array_filter($catalogo->porSlug('visualizacao-matricula')->precos())))
        ->toBe(pisoEsperado('visualizacao', 'registradores_matricula', 30.0))
        ->and(min(array_filter($catalogo->porSlug('certidao-inteiro-teor')->precos())))
        ->toBe(pisoEsperado('certidao', 'registradores_certidao', 40.0));
});

it('o piso da tela continua com a taxa da tela', function () {
    $registry = app(FonteRegistry::class);

    expect($registry->get('registradores_matricula')->precoReferencia())
        ->toBe(pisoEsperado('visualizacao', 'registradores_matricula', 30.0))
        ->and($registry->get('registradores_certidao')->precoReferencia())
        ->toBe(pisoEsperado('certidao', 'registradores_certidao', 40.0));
});
