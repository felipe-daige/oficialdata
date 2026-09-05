<?php

use App\Support\Cnpj;
use App\Support\Documento;

/*
 * O CNPJ alfanumérico (IN RFB 2.229/2024, em vigor desde julho de 2026).
 *
 * O registro `00000000E08G12` NÃO é sintético: é uma agência do Banco do Brasil aberta em
 * 31/07/2026, lida do `Estabelecimentos5.zip` da competência 2026-08. O DV `12` é o que a
 * Receita publica — é ele que prova a regra de cálculo, não uma tabela que inventamos.
 */

const CNPJ_ALFA_BB = '00000000E08G12';

test('Cnpj::valido aceita CNPJ numerico e rejeita DV errado, repetido, curto e vazio', function () {
    expect(Cnpj::valido('11.222.333/0001-81'))->toBeTrue()
        ->and(Cnpj::valido('11222333000181'))->toBeTrue()
        ->and(Cnpj::valido('11222333000182'))->toBeFalse()   // DV errado
        ->and(Cnpj::valido('00000000000000'))->toBeFalse()   // todos iguais
        ->and(Cnpj::valido('123'))->toBeFalse()
        ->and(Cnpj::valido(''))->toBeFalse()
        ->and(Cnpj::valido(null))->toBeFalse();
});

test('Cnpj::valido aceita o CNPJ alfanumerico que a RFB ja emite', function () {
    // raiz 00000000 · ordem E08G · DV 12 — DV conferido contra o dump 2026-08.
    expect(Cnpj::valido(CNPJ_ALFA_BB))->toBeTrue()
        ->and(Cnpj::valido('00000000E08G13'))->toBeFalse();  // mesmo documento, DV errado
});

test('Cnpj::valido normaliza a caixa, para o mesmo documento nao virar duas chaves', function () {
    expect(Cnpj::valido('00000000e08g12'))->toBeTrue()
        ->and(Cnpj::normalizar('00000000e08g12'))->toBe(CNPJ_ALFA_BB);
});

test('Cnpj::valido rejeita sequencia repetida tambem quando ela e de letras', function () {
    // O guard antigo era /^(\d)\1{13}$/ e só enxergava dígito.
    expect(Cnpj::valido('AAAAAAAAAAAAAA'))->toBeFalse();
});

test('Cnpj::normalizar preserva letra e Cnpj::digitos continua numerico', function () {
    expect(Cnpj::normalizar('00.000.000/E08G-12'))->toBe(CNPJ_ALFA_BB)
        ->and(Cnpj::digitos('00.000.000/E08G-12'))->toBe('000000000812');
});

test('Cnpj::digitos segue numerico porque Documento classifica CPF x CNPJ por tamanho', function () {
    // 🔴 Regressão que motivou manter os dois helpers: se `digitos` preservasse letra, o rótulo
    // "CPF" entraria na conta, o documento mediria 14 e um CPF seria classificado como CNPJ.
    expect(Documento::ehCpf('CPF 123.456.789-01'))->toBeTrue()
        ->and(Documento::ehCnpj('CPF 123.456.789-01'))->toBeFalse();
});

test('documento embutido em texto continua valendo pelo caminho numerico', function () {
    // `normalizar` sozinho devolveria CNPJ11222333000181 (17) e reprovaria. O fallback para os
    // dígitos preserva o comportamento que todo chamador antigo já dependia.
    expect(Cnpj::valido('CNPJ 11.222.333/0001-81'))->toBeTrue()
        ->and(Cnpj::formatar('CNPJ 11222333000181'))->toBe('11.222.333/0001-81');
});

test('Cnpj::matriz recalcula o DV e vale para raiz alfanumerica', function () {
    expect(Cnpj::matriz('11222333000260'))->toBe('11222333000181')
        ->and(Cnpj::matriz('11222333000181'))->toBe('11222333000181')
        ->and(Cnpj::valido(Cnpj::matriz('0000000AE08G12')))->toBeTrue()
        ->and(substr(Cnpj::matriz('0000000AE08G12'), 0, 12))->toBe('0000000A0001');
});

test('Cnpj::ehFilial le a ordem, inclusive quando ela tem letra', function () {
    expect(Cnpj::ehFilial('11222333000181'))->toBeFalse()   // ordem 0001 = matriz
        ->and(Cnpj::ehFilial('11222333000260'))->toBeTrue()
        ->and(Cnpj::ehFilial(CNPJ_ALFA_BB))->toBeTrue();    // ordem E08G
});

test('Cnpj::daRaiz compoe a matriz a partir da raiz, numerica ou alfanumerica', function () {
    expect(Cnpj::daRaiz('11222333'))->toBe('11222333000181')
        ->and(Cnpj::valido(Cnpj::daRaiz('0000000A')))->toBeTrue()
        ->and(Cnpj::daRaiz('123'))->toBe('123');            // fora de 8 posições, devolve como veio
});

test('Cnpj::formatar so formata com 14 posicoes', function () {
    expect(Cnpj::formatar('11222333000181'))->toBe('11.222.333/0001-81')
        ->and(Cnpj::formatar(CNPJ_ALFA_BB))->toBe('00.000.000/E08G-12')
        ->and(Cnpj::formatar('123'))->toBe('123');
});

test('o DV alfanumerico nao mudou nenhum DV numerico', function () {
    // `ord($c) - 48` é idêntico a `(int) $c` no intervalo 0-9: a troca é retrocompatível por
    // construção, e este teste é o que impede alguém de "otimizar" a conta de volta.
    foreach (['11222333000181', '11444777000161', '00000000000191'] as $cnpj) {
        expect(Cnpj::valido($cnpj))->toBeTrue();
    }
});
