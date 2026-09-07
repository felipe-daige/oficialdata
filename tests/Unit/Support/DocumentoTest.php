<?php

use App\Support\Documento;
use Illuminate\Support\Facades\DB;

/*
 * `Documento::normalizar()` — a chave canônica das colunas MISTAS (as que guardam CPF **ou**
 * CNPJ, como `participantes.documento`). Ver docs/plataforma/cnpj-alfanumerico.md.
 */

const CNPJ_ALFA_BB_DOC = '00000000E08G12';

// CNPJ alfanumérico VÁLIDO cujo strip numérico devolve 11 posições (raiz numérica + ordem com
// 3 letras + DV). É o caso que `strlen(Cnpj::digitos())` classificava como CPF.
const CNPJ_ALFA_COLIDE_CPF = '11222333ABC480';

test('normalizar devolve os digitos quando nao ha letra nenhuma', function () {
    expect(Documento::normalizar('123.456.789-01'))->toBe('12345678901')
        ->and(Documento::normalizar('11.222.333/0001-81'))->toBe('11222333000181')
        ->and(Documento::normalizar(''))->toBe('')
        ->and(Documento::normalizar(null))->toBe('');
});

test('normalizar preserva a letra do CNPJ alfanumerico e sobe a caixa', function () {
    expect(Documento::normalizar('00.000.000/E08G-12'))->toBe(CNPJ_ALFA_BB_DOC)
        ->and(Documento::normalizar('00000000e08g12'))->toBe(CNPJ_ALFA_BB_DOC);
});

test('letra de ROTULO nao vira documento — o DV desempata', function () {
    // "CPF12345678901" também mede 14 no alfanumérico; o mod-11 não fecha, então vale o numérico.
    expect(Documento::normalizar('CPF 123.456.789-01'))->toBe('12345678901')
        ->and(Documento::ehCpf('CPF 123.456.789-01'))->toBeTrue()
        ->and(Documento::ehCnpj('CPF 123.456.789-01'))->toBeFalse()
        ->and(Documento::normalizar('CNPJ 11.222.333/0001-81'))->toBe('11222333000181')
        ->and(Documento::ehCnpj('CNPJ 11.222.333/0001-81'))->toBeTrue();
});

test('CNPJ alfanumerico e classificado como CNPJ, nao como CPF', function () {
    // 🔴 Regressão real: `strlen(Cnpj::digitos('00000000E08G12'))` é 10 — nem CPF nem CNPJ —
    // e o de baixo dá 11, que classificava um CNPJ como CPF.
    expect(Documento::ehCnpj(CNPJ_ALFA_BB_DOC))->toBeTrue()
        ->and(Documento::ehCpf(CNPJ_ALFA_BB_DOC))->toBeFalse()
        ->and(Documento::ehCnpj(CNPJ_ALFA_COLIDE_CPF))->toBeTrue()
        ->and(Documento::ehCpf(CNPJ_ALFA_COLIDE_CPF))->toBeFalse()
        ->and(Documento::normalizar(CNPJ_ALFA_COLIDE_CPF))->toBe(CNPJ_ALFA_COLIDE_CPF);
});

test('CNPJ numerico de DV invalido continua sendo CNPJ', function () {
    // Sem letra o DV não é exigido: há dado velho e dado de teste com DV que não fecha, e ele
    // sempre classificou como CNPJ. Trocar isso seria regressão em caminho quente.
    expect(Documento::ehCnpj('11222333000182'))->toBeTrue()
        ->and(Documento::ehCnpj('00000000000000'))->toBeTrue();
});

test('formatar aplica a mascara certa para cada tipo, inclusive alfanumerico', function () {
    expect(Documento::formatar('12345678901'))->toBe('123.456.789-01')
        ->and(Documento::formatar('11222333000181'))->toBe('11.222.333/0001-81')
        ->and(Documento::formatar(CNPJ_ALFA_BB_DOC))->toBe('00.000.000/E08G-12')
        ->and(Documento::formatar('123'))->toBe('123')
        ->and(Documento::formatar(null))->toBeNull();
});

test('rotuloSemConsulta so marca CPF', function () {
    expect(Documento::rotuloSemConsulta('12345678901'))->toBe(Documento::LABEL_CPF)
        ->and(Documento::rotuloSemConsulta('11222333000181'))->toBe('não consultado')
        ->and(Documento::rotuloSemConsulta(CNPJ_ALFA_BB_DOC))->toBe('não consultado');
});

test('o gemeo em SQL preserva a letra e classifica igual ao PHP', function () {
    expect(Documento::sqlChave('documento'))
        ->toBe("regexp_replace(upper(coalesce(documento, '')), '[^0-9A-Z]', '', 'g')")
        ->and(Documento::sqlChave('p.documento'))->toContain('p.documento')
        ->and(Documento::sqlEhCnpj('documento'))->toContain(') = 14')
        ->and(Documento::sqlEhCpf('documento'))->toContain(') = 11')
        ->and(Documento::sqlEhDocumento('documento'))->toContain(') in (11, 14)');

    // 🔴 O que motivou o gêmeo: a expressão antiga era '[^0-9]', que come a letra. Nenhum
    // predicado pode voltar a filtrar por dígito, ou o CNPJ alfanumérico some da consulta.
    foreach ([Documento::sqlChave('d'), Documento::sqlEhCnpj('d'), Documento::sqlEhCpf('d'), Documento::sqlEhDocumento('d')] as $sql) {
        expect($sql)->not->toContain("'[^0-9]'");
    }
});

test('o gemeo em SQL roda no Postgres e concorda com o PHP', function () {
    $casos = ['11222333000181', '12345678901', CNPJ_ALFA_BB_DOC, CNPJ_ALFA_COLIDE_CPF];

    foreach ($casos as $doc) {
        [$linha] = DB::select(
            'select '.Documento::sqlChave('?').' as chave, '
            .Documento::sqlEhCnpj('?').' as eh_cnpj, '
            .Documento::sqlEhCpf('?').' as eh_cpf',
            [$doc, $doc, $doc]
        );

        expect($linha->chave)->toBe(Documento::normalizar($doc))
            ->and((bool) $linha->eh_cnpj)->toBe(Documento::ehCnpj($doc))
            ->and((bool) $linha->eh_cpf)->toBe(Documento::ehCpf($doc));
    }
});

/*
 * `Documento::valido()` — o predicado de DÍGITO VERIFICADOR, separado de `normalizar()` de
 * propósito. `normalizar()` classifica e tolera DV quebrado (há CNPJ de dado de teste e de
 * importação velha gravado, e ele sempre classificou como CNPJ); `valido()` é a pergunta que se
 * faz ANTES de gastar dinheiro com uma origem paga.
 */

test('valido separa DV que fecha de DV que nao fecha', function () {
    expect(Documento::valido('11.222.333/0001-81'))->toBeTrue()
        ->and(Documento::valido('123.456.789-09'))->toBeTrue()
        // CNPJ alfanumérico continua valendo pelo mod-11 das 14 posições.
        ->and(Documento::valido(CNPJ_ALFA_COLIDE_CPF))->toBeTrue();
});

test('valido reprova o CNPJ de demonstracao que a InfoSimples cobra como 607', function () {
    // `$cnpjBoreal` do VideoDemoSeeder. O endpoint `tribunal/tjsp/segundo-grau` valida DV e
    // devolve `607`, que é BILLABLE: R$ 0,20 por varredura, R$ 2,60 entre 23/08 e 04/09 de 2026.
    expect(Documento::valido('98765432000110'))->toBeFalse()
        ->and(Documento::valido('45678901000122'))->toBeFalse()
        ->and(Documento::valido('12345678901'))->toBeFalse();
});

test('valido reprova o que nem chega a ser documento', function () {
    expect(Documento::valido(''))->toBeFalse()
        ->and(Documento::valido(null))->toBeFalse()
        ->and(Documento::valido('123'))->toBeFalse()
        // Repetido de 14 posições passa no mod-11 por acidente aritmético — `Cnpj::valido` já
        // barra, e é o caso que mais aparece em campo colado às pressas.
        ->and(Documento::valido('11111111111111'))->toBeFalse();
});
