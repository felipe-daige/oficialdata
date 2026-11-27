<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Fontes\Advocacia\CndImovelMunicipalFonte;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Preço da certidão de débitos do imóvel (IPTU) no Tributos Web. Decisão do Felipe (26/11/2026):
 * R$ 4,90 para o Gratuito, a mesma faixa da CND municipal da pessoa.
 *
 * A etapa `imoveis` põe a fonte na categoria `simples` (R$ 2,99), e o R$ 4,90 que o PR #27 deixou em
 * `consultas.fontes` não chega à tela: quem segura o preço é `advocacia.precos`.
 */
it('o Gratuito paga R$ 4,90, o preço das certidões, e não o R$ 2,99 da categoria simples', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);

    expect($catalogo->categoriaDePreco('cnd_imovel_municipal'))->toBe('simples')
        ->and($catalogo->precoGratuitoDe('cnd_imovel_municipal'))->toBe(4.90)
        ->and($catalogo->precoGratuitoDe('cnd_imovel_municipal'))->toBe($catalogo->precoGratuitoDe('cnd_municipal'))
        ->and($catalogo->precoDe('cnd_imovel_municipal'))->toBe(4.90);
});

it('o retry sem preço gravado cobra o mesmo valor da tela', function () {
    // `RetryConsultaService` cai em `custoCreditos()` quando o lote não guardou o preço por alvo.
    expect((new CndImovelMunicipalFonte)->custoCreditos())
        ->toBe(app(CatalogoFontesAvulsas::class)->precoGratuitoDe('cnd_imovel_municipal'));
});
