<?php

use App\Services\ListasPublicas\NomeTokens;

it('normaliza acento, caixa, pontuação, partícula e sufixo societário, sem ordem', function () {
    expect(NomeTokens::de('MADURO MOROS, Nicolás'))->toBe(['MADURO', 'MOROS', 'NICOLAS'])
        ->and(NomeTokens::de('Nicolas Maduro Moros'))->toBe(['MADURO', 'MOROS', 'NICOLAS'])
        ->and(NomeTokens::de('Petróleos de Venezuela, S.A.'))->toBe(['PETROLEOS', 'VENEZUELA'])
        ->and(NomeTokens::de('João da Silva & Cia. Ltda.'))->toBe(['JOAO', 'SILVA'])
        ->and(NomeTokens::de(''))->toBe([])
        ->and(NomeTokens::de(null))->toBe([]);
});

it('pontua pelo Jaccard de 0 a 100', function () {
    expect(NomeTokens::score(['A', 'B'], ['A', 'B']))->toBe(100)
        ->and(NomeTokens::score(['A', 'B'], ['A', 'B', 'C', 'D']))->toBe(50)
        ->and(NomeTokens::score(['A'], ['B']))->toBe(0)
        ->and(NomeTokens::score([], []))->toBe(0);
});

it('monta o literal de array do Postgres com aspas', function () {
    expect(NomeTokens::literal(['A', 'B2']))->toBe('{"A","B2"}')
        ->and(NomeTokens::literal([]))->toBe('{}');
});
