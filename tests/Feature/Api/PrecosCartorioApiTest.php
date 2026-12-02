<?php

use App\Models\SubscriptionPlan;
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

it('compara API avulsa, Escritório e Integrador em uma única tabela com os preços vigentes', function () {
    $dados = ['comparativo' => app(PrecosCartorioApi::class)->comparativo()];

    expect($dados['comparativo']['mensal'])->toBe(197.0)
        ->and($dados['comparativo']['economia_mensal_escritorio'])->toBe(100.0)
        ->and($dados['comparativo']['desconto_mensal_escritorio'])->toBe(33)
        ->and(array_column($dados['comparativo']['linhas'], 'avulso'))->toBe([29.90, 29.90, 39.90])
        ->and(array_column($dados['comparativo']['linhas'], 'plano'))->toBe([2.90, 3.90, 4.90])
        ->and(array_column($dados['comparativo']['linhas'], 'desconto_percentual'))->toBe([90, 86, 87])
        ->and(array_column($dados['comparativo']['linhas'], 'equilibrio'))->toBe([8, 8, 6]);

    Http::assertNothingSent();
});

it('recalcula o desconto e o equilíbrio da proposta sem anunciar números fixos', function () {
    config()->set('planos.onr.taxas', [
        'pesquisa_previa_bens' => 8.0, 'registradores_matricula' => 12.0, 'registradores_certidao' => 16.0,
    ]);
    config()->set('planos.integradores.integrador.mensal', 8800);
    config()->set('planos.integradores.integrador.taxas', [
        'pesquisa_previa_bens' => 3.0, 'registradores_matricula' => 4.0, 'registradores_certidao' => 5.0,
    ]);
    SubscriptionPlan::where('codigo', 'escritorio')->update(['preco_mensal_centavos' => 49900]);

    $dados = ['comparativo' => app(PrecosCartorioApi::class)->comparativo()];

    expect($dados['comparativo']['escritorio_mensal'])->toBe(499.0)
        ->and($dados['comparativo']['mensal'])->toBe(88.0)
        ->and($dados['comparativo']['desconto_minimo'])->toBe(62)
        ->and($dados['comparativo']['desconto_maximo'])->toBe(68)
        ->and(array_column($dados['comparativo']['linhas'], 'equilibrio'))->toBe([18, 11, 8]);

    Http::assertNothingSent();
});
