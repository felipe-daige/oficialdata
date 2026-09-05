<?php

use App\Services\Consultas\Fontes\Advocacia\AntecedentesPfFonte;

/** Alvo completo (todos os campos que o antecedentes exige), variando só o que o teste investiga. */
function alvoAntecedentes(array $extra = []): array
{
    return array_merge([
        'tipo_pessoa' => 'PF',
        'documento' => '08403652178',
        'cpf' => '08403652178',
        'nome' => 'FELIPE DEVECCHI DAIGE',
        'birthdate' => '2002-08-07',
        'nome_mae' => 'Samira Devecchi',
        'nome_pai' => 'Augusto Daige da Silva',
        'uf_nascimento' => 'MS',
    ], $extra);
}

test('nascimento que confere com a Receita nao bloqueia', function () {
    $fonte = new AntecedentesPfFonte;

    // A RFB devolve d/m/Y e o painel manda ISO — formatos diferentes não são divergência.
    expect($fonte->aplicavelPara(alvoAntecedentes(['birthdate_oficial' => '07/08/2002'])))->toBeTrue()
        ->and($fonte->aplicavelPara(alvoAntecedentes(['birthdate_oficial' => '2002-08-07'])))->toBeTrue();
});

test('nascimento divergente da Receita bloqueia antes de cobrar', function () {
    // O 608 da PF é FATURADO (R$ 0,24). Divergência detectável localmente não pode virar chamada.
    $fonte = new AntecedentesPfFonte;
    $alvo = alvoAntecedentes(['birthdate_oficial' => '15/03/1999']);

    expect($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvo))
        ->toContain('15/03/1999')
        ->toContain('não confere');
});

test('sem preflight da Receita a consulta segue normal', function () {
    // Ausência de `birthdate_oficial` (cadastro_pf não rodou) nunca pode derrubar a consulta.
    expect((new AntecedentesPfFonte)->aplicavelPara(alvoAntecedentes()))->toBeTrue();
});

test('data oficial ilegivel nao inventa divergencia', function () {
    $fonte = new AntecedentesPfFonte;

    expect($fonte->aplicavelPara(alvoAntecedentes(['birthdate_oficial' => 'sem informação'])))->toBeTrue();
});

test('campo obrigatorio ausente segue com a mensagem generica', function () {
    $fonte = new AntecedentesPfFonte;
    $alvo = alvoAntecedentes(['nome_mae' => '']);

    expect($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvo))->toContain('filiação');
});
