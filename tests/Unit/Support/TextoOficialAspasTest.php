<?php

use App\Support\TextoOficial;

/**
 * Caso medido na base pública da Receita em 2026-10-19: o CNPJ 01785999000194 tem a razão social
 * publicada entre duas aspas simples duplicadas.
 */
it('tira aspas que envolvem o nome inteiro', function (string $bruto, string $esperado) {
    expect(TextoOficial::semAspasDeBorda($bruto))->toBe($esperado);
})->with([
    ["'' SISTAL - ALIMENTACAO DE COLETIVIDADE LTDA.''", 'SISTAL - ALIMENTACAO DE COLETIVIDADE LTDA.'],
    ['"ACME COMERCIO LTDA"', 'ACME COMERCIO LTDA'],
    ['“ACME COMERCIO LTDA”', 'ACME COMERCIO LTDA'],
]);

it('preserva apóstrofo e aspas que não envolvem o nome', function (string $bruto) {
    expect(TextoOficial::semAspasDeBorda($bruto))->toBe($bruto);
})->with([
    "PADARIA D'AVILA LTDA",
    "SANT'ANA COMERCIO LTDA",
    '"ABC" COMERCIO LTDA',
    '"ABC" COMERCIO "XYZ"',
]);

it('devolve null para vazio', function () {
    expect(TextoOficial::semAspasDeBorda("  ''  "))->toBeNull();
    expect(TextoOficial::semAspasDeBorda(null))->toBeNull();
});
