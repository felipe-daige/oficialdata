<?php

use App\Support\Reports\ValorMonetarioPdf;

it('abrevia apenas milhares exatos sem perder reais ou centavos', function ($valor, $esperado) {
    expect(ValorMonetarioPdf::formatar($valor, true))->toBe($esperado);
})->with([
    [6000, 'R$ 6 mil'], ['R$ 6.000,00', 'R$ 6 mil'], ['6000.50', 'R$ 6.000,50'],
    ['R$ 6.250,00', 'R$ 6.250,00'], [6250, 'R$ 6.250,00'], [null, 'Não informada'],
    ['De R$ 3.000,00 a R$ 6.000,00', 'De R$ 3.000,00 a R$ 6.000,00'],
    ['1.234.567,89', 'R$ 1.234.567,89'], ['0,50', 'R$ 0,50'],
]);

it('mantém o valor completo nos detalhes', function () {
    expect(ValorMonetarioPdf::formatar('R$ 6.000,00'))->toBe('R$ 6.000,00');
});
