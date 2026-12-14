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

/*
 * Felipe, 08/12/2026: as 22 consultas do ONR têm só três escadas de taxa; a tabela pública mostra
 * três linhas por tipo de serviço, cada uma dizendo quais APIs segue. Preço e lista saem das
 * famílias que cobram (`PrecoOnr::FONTES_COM_TAXA` e `PrecoPrevistoOnr::familiaDe`), nunca à mão.
 */
it('agrupa a taxa de cartório em três tipos, cada API do ONR em um só', function () {
    $tipos = app(PrecosCartorioApi::class)->linhasPorTipo();

    expect($tipos['divisas'])->toBe(['padrao' => 10, 'volume' => 50])
        ->and(array_column($tipos['linhas'], 'nome'))->toBe(['Pesquisas e visualização', 'Certidões', 'Cadeia dominial e protocolo'])
        ->and(array_column($tipos['linhas'], 'padrao'))->toBe([29.90, 39.90, 59.90])
        ->and(array_column($tipos['linhas'], 'volume'))->toBe([14.90, 19.90, 29.90])
        ->and(array_column($tipos['linhas'], 'atacado'))->toBe([4.90, 7.90, 11.90]);

    $onr = collect(app(\App\Services\Api\CatalogoApisProprias::class)->publicas())
        ->filter(fn ($s) => $s->integravel() && \App\Support\Onr\PrecoPrevistoOnr::familiaDe((string) $s->chaveFonte()) !== null)
        ->map->slug()->sort()->values()->all();
    $nosTipos = collect($tipos['linhas'])->flatMap(fn ($l) => $l['slugs'])->sort()->values()->all();
    expect($nosTipos)->toBe($onr);
});

it('se prévia e matrícula ganharem preços diferentes, cada uma vira linha própria: a tabela não esconde preço', function () {
    config()->set('planos.onr.taxas.registradores_matricula', 31.11);

    $linhas = app(PrecosCartorioApi::class)->linhasPorTipo()['linhas'];

    expect(array_column($linhas, 'nome'))->toBe(['Pesquisa Prévia', 'Visualização de Matrícula', 'Certidões', 'Cadeia dominial e protocolo'])
        ->and(array_column($linhas, 'padrao'))->toBe([29.90, 31.11, 39.90, 59.90]);
});

it('a família de cada fonte do cartório: a própria nas quatro com taxa, a mãe nas demais', function () {
    expect(\App\Support\Onr\PrecoPrevistoOnr::familiaDe('registradores_matricula'))->toBe('registradores_matricula')
        ->and(\App\Support\Onr\PrecoPrevistoOnr::familiaDe('registradores_certidao_onus'))->toBe('registradores_certidao')
        ->and(\App\Support\Onr\PrecoPrevistoOnr::familiaDe('registradores_eprotocolo'))->toBe('registradores_cadeia_dominial')
        ->and(\App\Support\Onr\PrecoPrevistoOnr::familiaDe('pesquisa_previa_nacional'))->toBe('pesquisa_previa_bens')
        ->and(\App\Support\Onr\PrecoPrevistoOnr::familiaDe('cnib_indisponibilidade'))->toBeNull()
        ->and(\App\Support\Onr\PrecoPrevistoOnr::familiaDe('certidao_tjmg_civel'))->toBeNull();
});
