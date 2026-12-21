<?php

use App\Support\Investigacao\ReconhecerAlvo;

$casos = json_decode(file_get_contents(__DIR__.'/../../fixtures/reconhecer-alvo.json'), true, flags: JSON_THROW_ON_ERROR);

it('reconhece cada alvo sem escolher entre CPF e celular', function (string $texto, array $esperado) {
    expect(ReconhecerAlvo::reconhecer($texto))->toBe($esperado);
})->with($casos['avulsos']);

it('separa e deduplica a lista na ordem de entrada', function (string $texto, array $esperado) {
    expect(ReconhecerAlvo::reconhecerLista($texto))->toBe($esperado);
})->with($casos['listas']);
