<?php

use App\Services\Api\CatalogoApisProprias;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * As três APIs do registro de imóveis publicam a MESMA documentação em estrutura (Felipe,
 * 13/11/2026): mesmas seções, mesmos nomes e, em todas, a grade de preço por UF. Até então a
 * matrícula e o inteiro teor tinham "Preço" (um número) e não tinham o passo a passo.
 */
$slugsOnr = ['pesquisa-previa-bens', 'visualizacao-matricula', 'certidao-inteiro-teor'];

it('as três APIs do registro de imóveis têm as mesmas seções, com os mesmos nomes', function () use ($slugsOnr) {
    $secoes = [];
    foreach ($slugsOnr as $slug) {
        $html = $this->get('https://api.oficialdata.com.br/docs/'.$slug)->assertOk()->getContent();
        preg_match_all('/<h2[^>]*>([^<]+)<\/h2>/', $html, $m);
        $secoes[$slug] = array_map('trim', $m[1]);
    }

    expect($secoes['pesquisa-previa-bens'])
        ->toContain('Testar no Postman, passo a passo')
        ->toContain('Preço por UF')
        ->not->toContain('Preço');
    expect($secoes['visualizacao-matricula'])->toBe($secoes['pesquisa-previa-bens']);
    expect($secoes['certidao-inteiro-teor'])->toBe($secoes['pesquisa-previa-bens']);
});

it('a referência por UF da matrícula e do inteiro teor parte do mesmo piso que o card anuncia', function () {
    foreach (['visualizacao-matricula', 'certidao-inteiro-teor'] as $slug) {
        $spec = app(CatalogoApisProprias::class)->porSlug($slug);
        $porUf = array_filter($spec->precosReferenciaPorUf(), fn ($p) => $p !== null);

        expect(count($porUf))->toBeGreaterThan(1);
        expect(min($porUf))->toEqualWithDelta($spec->precos()['BR'], 0.005);
    }
});

it('o passo a passo de cada API orça e pede no próprio endpoint', function () use ($slugsOnr) {
    foreach ($slugsOnr as $slug) {
        $html = $this->get('https://api.oficialdata.com.br/docs/'.$slug)->assertOk()->getContent();

        expect($html)
            ->toContain('/v1/orcamento/'.$slug.'</code>.</p>')
            ->toContain('/v1/consultas/'.$slug.'</code> com o mesmo JSON do orçamento');
    }
});
