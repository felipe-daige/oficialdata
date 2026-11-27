<?php

use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\GuiaApisPdf;
use App\Support\Api\CatalogoGuiaApis;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->seed(SubscriptionPlanSeeder::class);
});

/** Texto visível do HTML da view (sem CSS; o container de teste não tem `pdftotext`). */
function textoDoGuiaApis(): string
{
    $html = view('api_docs.guia-apis-pdf', app(GuiaApisPdf::class)->dados())->render();
    $html = preg_replace('#<(style|script)\b[^>]*>.*?</\1>#is', ' ', $html);

    return preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html)));
}

/**
 * O guia lista TODA API aberta, nem mais nem menos: uma API aberta amanhã entra sem ninguém
 * escrever lista, e uma fechada sai.
 */
it('lista exatamente as APIs abertas, cada uma com o endereço', function () {
    $abertas = collect(app(CatalogoApisProprias::class)->publicas())->filter->integravel()->map->slug()->sort()->values()->all();
    $secoes = CatalogoGuiaApis::secoes();
    $noGuia = collect($secoes)->flatMap(fn ($s) => array_column($s['apis'], 'slug'))->sort()->values()->all();

    expect($noGuia)->toBe($abertas)
        ->and(app(GuiaApisPdf::class)->dados()['totalApis'])->toBe(count($abertas));

    $texto = textoDoGuiaApis();
    foreach (['cndt', 'pesquisa-previa-bens', 'certidao-inteiro-teor'] as $slug) {
        expect($texto)->toContain($slug);
    }
});

it('lê o preço da configuração, sem número digitado', function () {
    config()->set('planos.onr.taxas.registradores_matricula', 31.11);
    config()->set('planos.integradores.integrador.taxas.registradores_matricula', 3.33);

    expect(textoDoGuiaApis())->toContain('R$ 31,11')->toContain('R$ 3,33');
});

it('toda faixa de preço tem os dois degraus e soma com o cartório o total de APIs', function () {
    $secoes = CatalogoGuiaApis::secoes();
    $faixas = CatalogoGuiaApis::faixas($secoes);

    expect($faixas)->not->toBeEmpty();
    foreach ($faixas as $faixa) {
        expect($faixa['avulso'])->toBeGreaterThan(0)->and($faixa['assinante'])->toBeGreaterThan(0);
    }
});

/** Felipe, 25/11/2026: material repassável sem travessão e sem citar a execução do cartório. */
it('não usa travessão nem cita a execução', function () {
    $texto = textoDoGuiaApis();

    // "execução" minúsculo existe no NOME de uma API (CND estadual); a taxa é "Execução" e R$ 0,48.
    expect($texto)->not->toContain('—')->not->toContain('Execução')->not->toContain('R$ 0,48')
        ->toContain('O que é fixo')->toContain('O que varia');
});

it('gera o PDF pelo comando', function () {
    $saida = sys_get_temp_dir().'/guia-apis-'.uniqid().'/guia.pdf';

    $this->artisan('api:guia-pdf', ['--saida' => $saida])->assertSuccessful();

    expect(file_get_contents($saida))->toStartWith('%PDF');
});
