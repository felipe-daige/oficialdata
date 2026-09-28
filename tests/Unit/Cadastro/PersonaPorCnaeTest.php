<?php

use App\Support\Cadastro\PersonaPorCnae;

uses(Tests\TestCase::class);

it('sugere a persona pelo CNAE principal', function ($cnae, $persona) {
    expect(PersonaPorCnae::sugerir($cnae))->toBe($persona);
})->with([
    [6920601, 'contador'],
    ['6920-6/02', 'contador'],
    [6911701, 'advogado'],
    [6821801, 'imobiliaria'],
    [6822600, 'imobiliaria'],
    [6810202, 'imobiliaria'],
    [4711302, null],
    [null, null],
    ['', null],
]);
