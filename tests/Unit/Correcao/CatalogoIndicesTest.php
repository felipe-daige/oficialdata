<?php

use App\Services\Correcao\CatalogoIndices;

it('o rótulo diz quem publica o índice', function () {
    // Pedido de cliente (2026-09-24): em cumprimento de sentença a pessoa precisa LER que o
    // IPCA é do IBGE — "IPCA" sozinho não diz de onde veio o número.
    expect(CatalogoIndices::rotulo('ipca'))->toBe('IPCA (IBGE)')
        ->and(CatalogoIndices::rotulo('ipcae'))->toBe('IPCA-E (IBGE)')
        ->and(CatalogoIndices::rotulo('igpm'))->toBe('IGP-M (FGV)')
        ->and(CatalogoIndices::rotulo('poupanca'))->toBe('Poupança (BCB)');
});

it('slug desconhecido não quebra o rótulo', function () {
    expect(CatalogoIndices::rotulo('xpto'))->toBe('XPTO');
});

it('a citação do IPCA aponta a tabela do SIDRA', function () {
    $c = CatalogoIndices::citacao('ipca');

    expect($c)->toContain('Índice Nacional de Preços ao Consumidor Amplo')
        ->toContain('IBGE')
        ->toContain('SIDRA')
        ->toContain('1737');
});

it('todo slug servido pelo repositório está no catálogo', function () {
    foreach (['ipca', 'ipcae', 'inpc', 'igpm', 'igpdi', 'inccdi', 'selic', 'poupanca', 'tr', 'cdi', 'tjlp'] as $slug) {
        expect(CatalogoIndices::todos())->toHaveKey($slug);
    }
});

it('acha os índices citados nos rótulos da memória, sem falso positivo de prefixo', function () {
    // "IPCA-E (IBGE)" contém "IPCA" — mas não pode fazer o IPCA cheio aparecer nas fontes.
    $slugs = CatalogoIndices::citadosEm(['IPCA-E (IBGE)', 'SELIC acumulada (BCB)', '']);

    expect($slugs)->toBe(['ipcae', 'selic']);
});

it('a citação concorda com o nome do índice ("taxa… publicada")', function () {
    expect(CatalogoIndices::citacao('selic'))->toContain('publicada pelo Banco Central')
        ->and(CatalogoIndices::citacao('tr'))->toContain('publicada')
        ->and(CatalogoIndices::citacao('ipca'))->toContain('publicado pelo IBGE');
});

it('a Taxa Legal é citada com a série oficial do BCB', function () {
    expect(CatalogoIndices::citadosEm(['Taxa Legal (Lei 14.905/2024)']))->toBe(['taxa_legal'])
        ->and(CatalogoIndices::citacao('taxa_legal'))->toContain('publicada pelo Banco Central')->toContain('29543');
});
