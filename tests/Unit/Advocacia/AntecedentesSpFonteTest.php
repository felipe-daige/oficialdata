<?php

use App\Services\Consultas\Fontes\Advocacia\AntecedentesSpFonte;

/**
 * Atestado de Antecedentes da SSP-SP. Contrato do painel colado em 2026-07-29, sem chamada externa.
 *
 * Dois riscos guiam os testes: `611`/`612` são BILLABLE (então dado faltando tem de barrar ANTES da
 * chamada) e `conseguiu_emitir_certidao_negativa: false` não é "Positiva" — no exemplo do painel ele
 * vem com todos os campos vazios, ou seja, é falha de emissão.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_sensiveis.antecedentes_sp', true);
});

/** Alvo com o ramo CIN completo (o mais curto: CPF + data de expedição). */
function alvoSpCin(array $extra = []): array
{
    return array_merge([
        'tipo_pessoa' => 'PF',
        'documento' => '52998224725',
        'cpf' => '52998224725',
        'nome' => 'MARIA DE EXEMPLO',
        'birthdate' => '1985-04-22',
        'genero' => 'FEMININO',
        'cin_expedicao' => '2024-01-10',
    ], $extra);
}

test('é sensível: fica indisponível sem a flag, mesmo com o gate global ligado', function () {
    config()->set('advocacia.fontes_sensiveis.antecedentes_sp', false);

    expect((new AntecedentesSpFonte)->pronta())->toBeFalse();

    config()->set('advocacia.fontes_sensiveis.antecedentes_sp', true);

    expect((new AntecedentesSpFonte)->pronta())->toBeTrue()
        ->and((new AntecedentesSpFonte)->chave())->toBe('antecedentes_sp')
        ->and((new AntecedentesSpFonte)->slug())->toBe('antecedentes-criminais/sp')
        ->and((new AntecedentesSpFonte)->aceitaPessoa())->toBe(['PF']);
});

test('ramo CIN manda o CPF como cin_cpf e não manda RG', function () {
    $params = (new AntecedentesSpFonte)->params(alvoSpCin(['nome_mae' => 'ANA DE EXEMPLO']));

    expect($params)->toBe([
        'nome' => 'MARIA DE EXEMPLO',
        'birthdate' => '1985-04-22',
        'genero' => 'FEMININO',
        'cin_cpf' => '52998224725',
        'cin_expedicao' => '2024-01-10',
        // Grafia da origem é `mae`/`pai` — não `nome_mae`, como na irmã federal.
        'mae' => 'ANA DE EXEMPLO',
    ]);
});

test('RG completo tem precedência e exclui o ramo CIN', function () {
    // Mandar os dois ramos deixaria a origem escolher; quem decide é o que foi preenchido.
    $params = (new AntecedentesSpFonte)->params(alvoSpCin([
        'rg' => '21.274.123',
        'rg_digito' => '2',
        'rg_expedicao' => '2010-03-05',
    ]));

    expect($params)->toHaveKeys(['rg', 'rg_digito', 'rg_expedicao'])
        ->and($params)->not->toHaveKey('cin_cpf')
        ->and($params)->not->toHaveKey('cin_expedicao')
        ->and($params['rg'])->toBe('21274123');
});

test('gênero é normalizado para a grafia da origem', function () {
    $fonte = new AntecedentesSpFonte;

    expect($fonte->params(alvoSpCin(['genero' => 'masculino']))['genero'])->toBe('MASCULINO')
        ->and($fonte->params(alvoSpCin(['genero' => 'F']))['genero'])->toBe('FEMININO')
        ->and($fonte->params(alvoSpCin(['genero' => 'Feminino']))['genero'])->toBe('FEMININO');
});

test('gênero fora dos dois valores da origem não é chutado', function () {
    $fonte = new AntecedentesSpFonte;
    $alvo = alvoSpCin(['genero' => 'outro']);

    expect($fonte->params($alvo)['genero'])->toBe('')
        ->and($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvo))->toContain('gênero registrado no documento');
});

test('sem documento de identidade a fonte não chama — 611 e 612 são billable', function () {
    $fonte = new AntecedentesSpFonte;
    $semDocumento = alvoSpCin(['cin_expedicao' => '']);

    expect($fonte->aplicavelPara($semDocumento))->toBeFalse()
        ->and($fonte->motivoIndisponivel($semDocumento))->toContain('documento de identidade')
        // RG pela metade também não passa: a origem exige o trio.
        ->and($fonte->aplicavelPara(alvoSpCin(['cin_expedicao' => '', 'rg' => '21274123'])))->toBeFalse();
});

test('aplicável quando nome, nascimento, gênero e um dos ramos estão completos', function () {
    $fonte = new AntecedentesSpFonte;

    expect($fonte->aplicavelPara(alvoSpCin()))->toBeTrue()
        ->and($fonte->aplicavelPara(alvoSpCin([
            'cin_expedicao' => '',
            'rg' => '21274123',
            'rg_digito' => '2',
            'rg_expedicao' => '2010-03-05',
        ])))->toBeTrue();
});

test('nascimento que contradiz a Receita barra antes de cobrar', function () {
    $fonte = new AntecedentesSpFonte;
    $alvo = alvoSpCin(['birthdate_oficial' => '22/04/1986']);

    expect($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvo))->toContain('22/04/1986');
});

test('atestado emitido com código é Negativa', function () {
    $resultado = (new AntecedentesSpFonte)->normalizar([
        'data' => [[
            'atestado_codigo' => 'ABC123',
            'conseguiu_emitir_certidao_negativa' => true,
            'emissao_datahora' => '29/07/2026 21h30',
            'normalizado_emissao_datahora' => '2026-07-29 21:30:00',
            'mensagem' => 'NADA CONSTA',
        ]],
        'site_receipts' => ['https://example.test/atestado.pdf'],
    ], 'sucesso')['antecedentes_sp'];

    expect($resultado['status'])->toBe('Negativa')
        ->and($resultado['conseguiu_emitir'])->toBeTrue()
        ->and($resultado['certidao_codigo'])->toBe('ABC123')
        ->and($resultado['emissao_data'])->toBe('2026-07-29 21:30:00')
        ->and($resultado['comprovante'])->toBe('https://example.test/atestado.pdf');
});

test('o 200 do exemplo do painel (tudo vazio) é INDETERMINADO, nunca Positiva', function () {
    // `conseguiu_emitir_certidao_negativa: false` com código, emissão e mensagem vazios é falha de
    // emissão — mesma regra do pref/sp/iptu e do PgeSpCndt. Afirmar "consta" aqui seria inventar.
    $resultado = (new AntecedentesSpFonte)->normalizar([
        'data' => [[
            'atestado_codigo' => '',
            'conseguiu_emitir_certidao_negativa' => false,
            'emissao_datahora' => '',
            'mensagem' => '',
            'normalizado_emissao_datahora' => '',
        ]],
    ], 'sucesso')['antecedentes_sp'];

    expect($resultado['status'])->toBe('INDETERMINADO')
        ->and($resultado['conseguiu_emitir'])->toBeFalse()
        // String vazia da origem é ausência, não valor.
        ->and($resultado['certidao_codigo'])->toBeNull()
        ->and($resultado['emissao_data'])->toBeNull();
});

test('emissão declarada SEM código do atestado não vira Negativa', function () {
    $resultado = (new AntecedentesSpFonte)->normalizar([
        'data' => [['conseguiu_emitir_certidao_negativa' => true, 'atestado_codigo' => '']],
    ], 'sucesso')['antecedentes_sp'];

    expect($resultado['status'])->toBe('INDETERMINADO')
        ->and($resultado['mensagem'])->toContain('não devolveu o código do atestado');
});
