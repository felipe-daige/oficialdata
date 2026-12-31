<?php

use App\Support\Investigacao\ReconhecerAlvo;

$casos = json_decode(file_get_contents(__DIR__.'/../../fixtures/reconhecer-alvo.json'), true, flags: JSON_THROW_ON_ERROR);

it('reconhece o alvo pela pontuação e preserva a ambiguidade dos dígitos puros', function (string $texto, array $esperado) {
    expect(ReconhecerAlvo::reconhecer($texto))->toBe($esperado);
})->with($casos['avulsos']);

it('separa e deduplica a lista na ordem de entrada', function (string $texto, array $esperado) {
    expect(ReconhecerAlvo::reconhecerLista($texto))->toBe($esperado);
})->with($casos['listas']);

it('assume CPF com aviso apenas no lote e preserva a ordem ao deduplicar', function (string $texto, array $esperado) {
    expect(ReconhecerAlvo::reconhecerLista($texto, lote: true))->toBe($esperado);
})->with($casos['lotes']);
