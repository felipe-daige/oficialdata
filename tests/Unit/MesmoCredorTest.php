<?php

use App\Support\MesmoCredor;

it('normaliza o nome inteiro do credor', function () {
    expect(MesmoCredor::chave(' BCO Modelo S/A '))->toBe('BANCO MODELO')
        ->and(MesmoCredor::chave('Telefônica Brasil LTDA.'))->toBe('TELEFONICA BRASIL')
        ->and(MesmoCredor::chave('União Comercial EIRELI'))->toBe('UNIAO COMERCIAL')
        ->and(MesmoCredor::chave('Loja dos Modelos EPP'))->toBe('LOJA DOS MODELOS')
        ->and(MesmoCredor::chave('Editora Modelo ME'))->toBe('EDITORA MODELO');
});

it('só aceita nomes completos e distintos o suficiente', function (?string $a, ?string $b, bool $iguais) {
    expect(MesmoCredor::igual($a, $b))->toBe($iguais);
})->with([
    ['BCO MODELO S/A', 'Banco Modelo S.A.', true],
    ['Telefônica Brasil LTDA', 'TELEFONICA BRASIL', true],
    ['Banco Modelo', 'Banco Modelo Leasing', false],
    ['Banco', 'BANCO', false],
    ['Lojas S.A.', 'LOJAS', false],
    ['Loja EPP', 'LOJA', false],
    ['Financeira Ltda', 'FINANCEIRA', false],
    ['ABC S.A.', 'ABC', false],
    ['A-123', 'A-123', false],
    [null, null, false],
]);
