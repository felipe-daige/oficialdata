<?php

use App\Support\LogoTribunal;

/**
 * Logo do tribunal pela sigla (ou pela chave da fonte): a mesma regra do `<x-logo-tribunal>`, agora
 * também para o JS do drawer "Colar vários" e para o mapa do acompanhamento da colagem.
 * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-conferencia.md
 */
test('tribunal com marca própria, placa branca por padrão', function () {
    expect(LogoTribunal::para('TJSP'))->toBe(['codigo' => 'TJSP', 'logo' => 'images/orgaos/tjsp.png', 'fundo' => '#ffffff', 'simbolo_largura' => null]);
});

test('entrada de `orgaos.tribunais` vence a de `marcas` e traz fundo e janela do símbolo', function () {
    expect(LogoTribunal::para('tjpr'))->toMatchArray(['codigo' => 'TJPR', 'fundo' => '#193a60', 'simbolo_largura' => 20]);
});

test('TRT usa o símbolo da Justiça do Trabalho; TRF sem marca própria, o da Justiça Federal', function () {
    expect(LogoTribunal::para('TRT2')['logo'])->toBe(config('orgaos.tribunais.justica_trabalho.logo'))
        ->and(LogoTribunal::para('TRF1')['logo'])->toBe('images/orgaos/justica-federal.svg');
});

test('sem sigla, a chave da fonte diz o tribunal; desconhecido não tem logo', function () {
    expect(LogoTribunal::para('', 'tjsp_primeiro_grau')['codigo'])->toBe('TJSP')
        ->and(LogoTribunal::para('XYZ'))->toBeNull()
        ->and(LogoTribunal::para(''))->toBeNull()
        ->and(LogoTribunal::para(null))->toBeNull();
});

test('mapa por sigla para o navegador: só quem tem logo, caminho a partir da raiz', function () {
    $mapa = LogoTribunal::mapa();

    expect($mapa['TJBA']['logo'])->toBe('/images/orgaos/tjba.png')
        ->and($mapa['TRF4']['logo'])->toBe('/images/orgaos/justica-federal.svg')
        ->and($mapa)->toHaveKey('TRT2')
        ->and(collect($mapa)->every(fn ($m) => str_starts_with($m['logo'], '/images/')))->toBeTrue();
});
