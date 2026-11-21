<?php

use App\Support\MarcasFonteTela;

it('entrega o logo da marca para a fonte mapeada em orgaos.por_fonte', function () {
    $mapa = MarcasFonteTela::mapa();

    expect($mapa['f']['cnd_federal'] ?? null)->toBe('receita_federal')
        ->and($mapa['m']['receita_federal'][0])->toEndWith('images/orgaos/receita-federal.svg');

    // Toda fonte do mapa aponta para marca que tem logo: a tela não pode montar <img> sem endereço.
    foreach ($mapa['f'] as $chave => $marca) {
        expect($mapa['m'][$marca][0] ?? '')->not->toBe('', "fonte {$chave} sem logo");
    }
});

it('não expõe logo para as fontes do registro de imóveis, só a sigla', function () {
    $mapa = MarcasFonteTela::mapa();

    expect($mapa['f'])->not->toHaveKey('pesquisa_previa_bens')
        ->and($mapa['m'])->not->toHaveKey('onr')
        ->and($mapa['s']['pesquisa_previa_bens'])->toBe('BENS');
});
