<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;

/**
 * Lote 976 (2026-10-16): a visualização de matrícula pela API rodava também a "Situação Cadastral"
 * (`cadastro`, ~0,9 s) — fonte que ninguém pediu e que não alimenta nada quando a consulta é
 * endereçada pelo IMÓVEL. Na tela e nas APIs que dependem da UF/município da sede ela continua.
 */
it('API endereçada pelo imóvel não roda o cadastro', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);

    expect($catalogo->fontesExecutaveisPara(['registradores_matricula'], 'PJ', modoApi: true))
        ->toBe(['registradores_matricula'])
        ->and($catalogo->fontesExecutaveisPara(['registradores_certidao'], 'PJ', modoApi: true))
        ->toBe(['registradores_certidao']);
});

it('o cadastro segue na tela e nas APIs que dependem dele', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);

    expect($catalogo->fontesExecutaveisPara(['registradores_matricula'], 'PJ'))
        ->toBe(['cadastro', 'registradores_matricula'])
        ->and($catalogo->fontesExecutaveisPara(['cndt'], 'PJ', modoApi: true))
        ->toBe(['cadastro', 'cndt'])
        ->and($catalogo->fontesExecutaveisPara(['registradores_matricula', 'cndt'], 'PJ', modoApi: true))
        ->toBe(['cadastro', 'registradores_matricula', 'cndt']);
});
