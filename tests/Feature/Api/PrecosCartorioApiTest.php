<?php

use App\Services\Api\PrecosCartorioApi;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/*
 * Preços do registro de imóveis que o Guia das APIs publica (comparativo do Integrador e "desde" por
 * UF). Era a `PropostaApiPdf`, que saiu em 28/11/2026 com a proposta comercial canônica.
 */

beforeEach(function () {
    Http::preventStrayRequests();
    $this->seed(SubscriptionPlanSeeder::class);
});

it('soma ao emolumento a taxa da API, que é a da tela', function () {
    // Desde 25/11/2026 o avulso da API é a taxa da tela do Gratuito (`planos.onr.taxas`).
    config()->set('api.onr_taxas.registradores_matricula', 123.0);
    config()->set('planos.onr.taxas.registradores_matricula', 999.0);

    $matricula = app(PrecosCartorioApi::class)->documentosOnr(0.48)[0]['referencias']['MG'];

    expect($matricula['desde'])->toBe(round($matricula['minimo'] + 999 + 0.48, 2));
});

it('a escada do cartório sai da config, com o Escritório ao lado', function () {
    $escada = app(PrecosCartorioApi::class)->escadaCartorio();

    expect($escada['divisas'])->toBe(['padrao' => 10, 'volume' => 50])
        ->and(array_column($escada['linhas'], 'chave'))->toBe(['pesquisa_previa_bens', 'registradores_matricula', 'registradores_certidao', 'registradores_cadeia_dominial'])
        ->and(array_column($escada['linhas'], 'padrao'))->toBe([29.90, 29.90, 39.90, 59.90])
        ->and(array_column($escada['linhas'], 'volume'))->toBe([14.90, 14.90, 19.90, 29.90])
        ->and(array_column($escada['linhas'], 'atacado'))->toBe([4.90, 4.90, 7.90, 11.90])
        ->and(array_column($escada['linhas'], 'escritorio'))->toBe([2.90, 3.90, 4.90, 7.90]);

    // Total de taxa no mês para 100 matrículas: 10 x 29,90 + 40 x 14,90 + 50 x 4,90.
    expect(app(PrecosCartorioApi::class)->totalNoMes('registradores_matricula', 100))->toBe(1140.0)
        ->and(app(PrecosCartorioApi::class)->totalNoMes('registradores_matricula', 10))->toBe(299.0);
    Http::assertNothingSent();
});
