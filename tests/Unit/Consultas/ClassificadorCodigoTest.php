<?php

use App\Services\Consultas\ClassificadorCodigo;

it('classifica toda a faixa documentada da InfoSimples', function (int $codigo, string $status) {
    expect((new ClassificadorCodigo)->classificar($codigo))->toBe($status);
})->with([
    [200, 'sucesso'],
    [600, 'retry'],
    [601, 'fatal'],
    [602, 'fatal'],
    [603, 'fatal'],
    [604, 'fatal'],
    [605, 'retry'],
    [606, 'fatal'],
    [607, 'fatal'],
    [608, 'erro_participante'],
    [609, 'retry'],
    [610, 'retry'],
    [611, 'indeterminado'],
    [612, 'nao_encontrado'],
    [613, 'retry'],
    [614, 'retry'],
    [615, 'retry'],
    [616, 'fatal'],
    [617, 'fatal'],
    [618, 'retry'],
    [619, 'erro_participante'],
    [620, 'erro_participante'],
    [621, 'fatal'],
    [622, 'fatal'],
]);

it('não aceita 201 como sucesso porque o contrato possui somente code 200', function () {
    expect((new ClassificadorCodigo)->classificar(201))->toBe('fatal');
});

it('trata código desconhecido como fatal (conservador)', function () {
    expect((new ClassificadorCodigo)->classificar(999))->toBe('fatal');
});
