<?php

use App\Support\DataInformada;

it('aceita data civil em ISO e em d/m/Y, normalizando p/ Y-m-d', function () {
    expect(DataInformada::normalizar('1990-05-20'))->toBe('1990-05-20')
        ->and(DataInformada::normalizar('20/05/1990'))->toBe('1990-05-20')
        ->and(DataInformada::normalizar(now()->format('Y-m-d')))->toBe(now()->format('Y-m-d'));
});

it('recusa o ano parcial que o input type=date produz', function () {
    // O campo já vale uma data COMPLETA no 1º dígito do ano, e o `change` do browser dispara ali.
    // Era o que gravava `0002-04-08` no perfil durável e queimava `608` faturado na origem.
    expect(DataInformada::normalizar('0002-04-08'))->toBeNull()
        ->and(DataInformada::normalizar('0001-05-04'))->toBeNull()
        ->and(DataInformada::normalizar('0020-04-08'))->toBeNull()
        ->and(DataInformada::normalizar('1899-12-31'))->toBeNull();
});

it('recusa data futura, inexistente, vazia e lixo', function () {
    expect(DataInformada::normalizar(now()->addDay()->format('Y-m-d')))->toBeNull()
        ->and(DataInformada::normalizar('1990-02-31'))->toBeNull()  // transbordaria p/ 03/03
        ->and(DataInformada::normalizar('31/02/1990'))->toBeNull()
        ->and(DataInformada::normalizar(''))->toBeNull()
        ->and(DataInformada::normalizar(null))->toBeNull()
        ->and(DataInformada::normalizar('20-05-1990'))->toBeNull()
        ->and(DataInformada::normalizar('ontem'))->toBeNull();
});

it('a borda da janela entra: 1900-01-01 e hoje', function () {
    expect(DataInformada::valida(DataInformada::MINIMA))->toBeTrue()
        ->and(DataInformada::valida(now()->format('Y-m-d')))->toBeTrue()
        ->and(DataInformada::valida('1899-12-31'))->toBeFalse();
});

it('regra() falha só para data fora da janela — vazio passa (campo opcional)', function () {
    $falhas = [];
    $coletar = function (string $mensagem) use (&$falhas) {
        $falhas[] = $mensagem;
    };

    $regra = DataInformada::regra('Data de nascimento');
    $regra('birthdate', '', $coletar);
    $regra('birthdate', null, $coletar);
    $regra('birthdate', '1990-05-20', $coletar);
    expect($falhas)->toBeEmpty();

    $regra('birthdate', '0002-04-08', $coletar);
    expect($falhas)->toHaveCount(1)
        ->and($falhas[0])->toContain('Data de nascimento inválida');
});
