<?php

use App\Models\User;
use App\Services\Api\EspecificacaoPesquisaPreviaBens;
use App\Support\Consultas\PrecoOnr;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Cartório na cota (27/10/2026): dentro da cota do plano, o pedido de registro de imóveis paga o
 * emolumento e uma taxa REDUZIDA por degrau, na tela e na API. A documentação dizia "não há
 * desconto adicional por plano" — verdade até a véspera. A frase sai da config, nunca à mão.
 */
it('resume as taxas na cota por plano a partir da config', function () {
    expect(PrecoOnr::textoTaxasNaCota())
        // O Comercial ganhou degrau próprio na cota diária (08/12/2026).
        ->toBe('R$ 6, R$ 8 e R$ 10 no Essencial, R$ 4, R$ 5 e R$ 7 no Profissional, R$ 2,90, R$ 3,90 e R$ 4,90 no Escritório e R$ 1,90, R$ 1,90 e R$ 2,90 do Comercial em diante');

    config()->set('planos.onr.taxas_por_degrau.profissional.registradores_matricula', 3.5);

    expect(PrecoOnr::textoTaxasNaCota())->toContain('R$ 4, R$ 3,50 e R$ 7 no Profissional');
});

it('o guia da API explica a taxa reduzida dentro da cota', function () {
    $html = $this->get('https://api.oficialdata.com.br/guia')->assertOk()->getContent();

    expect($html)->toContain(e(PrecoOnr::textoTaxasNaCota()))
        ->not->toContain('nem desconto adicional por plano');
});

it('a nota de preço da pesquisa prévia cita a taxa reduzida na cota', function () {
    $texto = collect(app(EspecificacaoPesquisaPreviaBens::class)->notas())
        ->flatMap(fn ($n) => $n['paragrafos'])
        ->implode(' ');

    expect($texto)->toContain(PrecoOnr::textoTaxasNaCota());
});

it('a vitrine de APIs diz que o cartório na cota paga emolumento e taxa reduzida', function () {
    $html = $this->actingAs(User::factory()->create())->get('/app/apis')->assertOk()->getContent();

    expect($html)->toContain(e(PrecoOnr::textoTaxasNaCota()));
});

// Felipe, 25/11/2026: sem plano, a API cobra a MESMA taxa da tela do Gratuito (29,90/29,90/39,90 desde o ajuste do mesmo dia). O guia e a
// tabela de preços diziam 9,90/14,90/19,90, a tabela antiga da API.
it('o guia da API publica a taxa avulsa igual à da tela', function () {
    $html = $this->get('https://api.oficialdata.com.br/guia')->assertOk()->getContent();

    // Desde 07/12/2026 a tabela é a escada de volume: a faixa Padrão é a taxa da tela; Volume e
    // Atacado vêm depois. A tabela antiga da API (9,90 na prévia) continua fora.
    expect($html)->toContain('R$ 29,90')->toContain('Pesquisa Prévia')->toContain('R$ 39,90')
        ->toContain('R$ 14,90')->toContain('R$ 4,90')
        ->not->toContain('R$ 9,90');
});
