<?php

use App\Support\Crt;

it('deriva CRT do regime publicado pela RFB', function (string $regime, ?int $esperado) {
    expect(Crt::doRegime($regime))->toBe($esperado);
})->with([
    ['Simples Nacional', Crt::SIMPLES],
    ['MEI', Crt::MEI],
    ['Lucro Real', Crt::NORMAL],
    ['Lucro Presumido', Crt::NORMAL],
    ['Lucro Arbitrado', Crt::NORMAL],
    ['Imune Do Irpj', Crt::NORMAL],
    ['Isenta Do Irpj', Crt::NORMAL],
    // A RFB não publica sublimite: excesso (CRT 2) só entra na mão.
    ['Simples Nacional — excesso de sublimite', Crt::SIMPLES_EXCESSO],
    ['Não informado', null],
    ['', null],
]);

it('aceita apenas os quatro codigos do layout', function () {
    expect(Crt::valido('1'))->toBe(1)
        ->and(Crt::valido(4))->toBe(4)
        ->and(Crt::valido(5))->toBeNull()
        ->and(Crt::valido(0))->toBeNull()
        ->and(Crt::valido(''))->toBeNull()
        ->and(Crt::valido(null))->toBeNull()
        ->and(Crt::valido('abc'))->toBeNull();
});

it('classifica MEI como categoria propria, nao como simples generico', function () {
    expect(Crt::categoria(1))->toBe('simples')
        ->and(Crt::categoria(2))->toBe('simples')
        ->and(Crt::categoria(3))->toBe('normal')
        ->and(Crt::categoria(4))->toBe('mei')
        ->and(Crt::ehSimples(4))->toBeTrue()
        ->and(Crt::ehSimples(3))->toBeFalse();
});

it('rotula com o codigo na frente, como aparece no XML', function () {
    expect(Crt::rotulo(3))->toBe('3 - Regime Normal')
        ->and(Crt::rotulo(4))->toBe('4 - Simples Nacional — MEI')
        ->and(Crt::rotulo(null))->toBeNull();
});
