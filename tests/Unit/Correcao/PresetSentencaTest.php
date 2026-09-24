<?php

use App\Services\Correcao\PresetSentenca;

it('particular: 2 fases com corte na EC 113 (SELIC única, juros zerados)', function () {
    $fases = PresetSentenca::fases('particular');

    expect($fases)->toHaveCount(2)
        ->and($fases[0]['data_inicio'])->toBeNull()
        ->and($fases[0]['indice'])->toBe('igpm')
        ->and($fases[0]['juros_taxa_mensal'])->toBe(1.0)
        ->and($fases[1]['data_inicio'])->toBe(PresetSentenca::EC_113)
        ->and($fases[1]['indice'])->toBe('selic')
        ->and($fases[1]['juros_taxa_mensal'])->toBe(0.0)
        ->and($fases[1]['juros_indice'])->toBeNull();
});

it('fazenda: TR + 0,5% a.m. → TR + poupança (Lei 12.703) → IPCA-E + poupança (Tema 810) → SELIC única', function () {
    // A série da poupança do BCB (SGS 196) só começa em 05/2012. Antes disso a fase "TR +
    // poupança" saía com juros ZERO para débito antigo — a regra da época era 0,5% a.m. fixo.
    $fases = PresetSentenca::fases('fazenda');

    expect($fases)->toHaveCount(4)
        ->and($fases[0]['indice'])->toBe('tr')
        ->and($fases[0]['juros_taxa_mensal'])->toBe(0.5)
        ->and($fases[0]['juros_indice'])->toBeNull()
        ->and($fases[1]['data_inicio'])->toBe(PresetSentenca::POUPANCA_SERIE)
        ->and($fases[1]['indice'])->toBe('tr')
        ->and($fases[1]['juros_indice'])->toBe('poupanca')
        ->and($fases[2]['data_inicio'])->toBe(PresetSentenca::TEMA_810)
        ->and($fases[2]['indice'])->toBe('ipcae')
        ->and($fases[2]['juros_indice'])->toBe('poupanca')
        ->and($fases[3]['data_inicio'])->toBe(PresetSentenca::EC_113)
        ->and($fases[3]['indice'])->toBe('selic')
        ->and($fases[3]['juros_indice'])->toBeNull();
});

it('aceita o índice fixado na sentença para a 1ª fase', function () {
    expect(PresetSentenca::fases('particular', ['indice' => 'ipca'])[0]['indice'])->toBe('ipca');
});

it('preset desconhecido lança exceção', function () {
    PresetSentenca::fases('trabalhista');
})->throws(InvalidArgumentException::class);

it('todos() expõe os dois presets', function () {
    expect(PresetSentenca::todos())->toHaveKeys(['particular', 'fazenda']);
});
