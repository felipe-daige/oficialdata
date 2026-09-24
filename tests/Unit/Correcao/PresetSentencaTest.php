<?php

use App\Services\Correcao\PresetSentenca;

it('particular: índice da sentença + 1% a.m.; IPCA + Taxa Legal desde 30/08/2024 (sem EC 113)', function () {
    $fases = PresetSentenca::fases('particular');

    expect($fases)->toHaveCount(2)
        ->and($fases[0]['data_inicio'])->toBeNull()
        ->and($fases[0]['indice'])->toBe('ipca')
        ->and($fases[0]['juros_taxa_mensal'])->toBe(1.0)
        ->and($fases[1]['data_inicio'])->toBe(PresetSentenca::LEI_14905)
        ->and($fases[1]['indice'])->toBe('ipca')
        ->and($fases[1]['juros_taxa_mensal'])->toBe(0.0)
        ->and($fases[1]['juros_indice'])->toBe('taxa_legal');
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
        ->and($fases[1]['juros_indice'])->toBe('poupanca_juros')
        ->and($fases[2]['data_inicio'])->toBe(PresetSentenca::TEMA_810)
        ->and($fases[2]['indice'])->toBe('ipcae')
        ->and($fases[2]['juros_indice'])->toBe('poupanca_juros')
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

it('descricao() é a leitura das fases, não texto solto', function () {
    expect(PresetSentenca::descricao('particular'))
        ->toBe('IPCA (IBGE) + 1% ao mês; a partir de 30/08/2024, IPCA (IBGE) + Taxa Legal (Lei 14.905).')
        ->and(PresetSentenca::descricao('particular', ['indice' => 'inpc']))
        ->toStartWith('INPC (IBGE) + 1% ao mês')
        ->and(PresetSentenca::descricao('fazenda'))
        ->toBe('TR + 0,5% ao mês; a partir de 06/2012, TR + juros da poupança; a partir de 26/03/2015, IPCA-E (IBGE) + juros da poupança (Tema 810); a partir de 09/12/2021, SELIC (EC 113).');
});
