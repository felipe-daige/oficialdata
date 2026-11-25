<?php

use App\Services\Consultas\Fontes\Advocacia\AnvisaEmpresaFonte;
use App\Services\Consultas\Fontes\Advocacia\PmSpLicencaBombeirosFonte;

/**
 * Duas fontes de DADO entregues em 2026-07-30, dos contratos colados do painel.
 *
 * ANVISA aceita CNPJ direto. O AVCB é consultado pelo ENDEREÇO — e funciona sem campo novo na tela
 * porque o endereço vem da consulta cadastral grátis que roda antes no lote.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['anvisa_empresa', 'pm_sp_licenca_bombeiros']);
});

// ── ANVISA ──────────────────────────────────────────────────────────────────

test('ANVISA: params levam só o CNPJ', function () {
    expect((new AnvisaEmpresaFonte)->params(['tipo_pessoa' => 'PJ', 'documento' => '12.345.678/9012-34']))
        ->toBe(['cnpj' => '12345678901234'])
        ->and((new AnvisaEmpresaFonte)->aceitaPessoa())->toBe(['PJ']);
});

test('ANVISA: autorização vira linha com as atividades achatadas', function () {
    $bloco = (new AnvisaEmpresaFonte)->normalizar(['data' => [[
        'autorizacoes' => [[
            'empresa' => [
                'razao_social' => 'DROGARIA EXEMPLO LTDA',
                'nome_fantasia' => 'DROGA EXEMPLO',
                'cnpj' => '12.345.678/9012-34',
                'endereco' => 'Avenida Paulista, 1636',
                'cidade_uf' => 'SÃO PAULO/SP',
                'site' => 'www.exemplo.com.br',
                'representantes_tecnicos' => [],
                'representantes_legais' => [],
            ],
            'autorizacao' => [
                'numero_autorizacao' => '111',
                'situacao' => 'Ativa',
                'tipo_autorizacao' => 'Farmácia',
                'data_autorizacao' => '11/11/2011 às 11:11:11-03:00',
                'atividades_classes' => [
                    ['tipo' => 'Comércio', 'atividades' => ['Cosméticos', 'Perfumes']],
                    // "-" é o "sem detalhamento" da origem: ruído, não atividade.
                    ['tipo' => 'Ervanário', 'atividades' => ['-']],
                ],
            ],
        ]],
    ]]], 'sucesso')['anvisa_empresa'];

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['identificadores']['nome'])->toBe('DROGARIA EXEMPLO LTDA')
        ->and($bloco['dados']['total_autorizacoes'])->toBe(1)
        ->and($bloco['dados']['possui_autorizacao_ativa'])->toBeTrue()
        ->and($bloco['dados']['endereco'])->toBe('Avenida Paulista, 1636 - SÃO PAULO/SP')
        ->and($bloco['autorizacoes'][0]['atividades'])->toBe('Comércio: Cosméticos, Perfumes · Ervanário')
        ->and($bloco['autorizacoes'][0]['situacao'])->toBe('Ativa');
});

test('ANVISA: autorização não-ativa não vira "possui ativa"', function () {
    $bloco = (new AnvisaEmpresaFonte)->normalizar(['data' => [[
        'autorizacoes' => [[
            'empresa' => ['razao_social' => 'ACME'],
            'autorizacao' => ['numero_autorizacao' => '9', 'situacao' => 'Cancelada'],
        ]],
    ]]], 'sucesso')['anvisa_empresa'];

    expect($bloco['dados']['possui_autorizacao_ativa'])->toBeFalse()
        ->and($bloco['dados']['total_autorizacoes'])->toBe(1);
});

test('ANVISA: campo de representante fora da allowlist é descartado', function () {
    // Shape não observado (arrays vazios no painel) — é onde o `cutis` da JUCESP se escondia.
    $bloco = (new AnvisaEmpresaFonte)->normalizar(['data' => [[
        'autorizacoes' => [[
            'empresa' => [
                'razao_social' => 'ACME',
                'representantes_tecnicos' => [[
                    'nome' => 'FARMACEUTICA UM', 'conselho' => 'CRF', 'registro' => '12345',
                    'cpf' => '123.456.789-01', 'raca' => 'PARDA',
                ]],
                'representantes_legais' => ['SOCIO STRING'],
            ],
            'autorizacao' => ['numero_autorizacao' => '1', 'situacao' => 'Ativa'],
        ]],
    ]]], 'sucesso')['anvisa_empresa'];

    $representantes = $bloco['dados']['representantes'];

    expect($representantes[0])->toMatchArray(['tipo' => 'técnico', 'nome' => 'FARMACEUTICA UM', 'conselho' => 'CRF'])
        ->and($representantes[0])->not->toHaveKey('cpf')
        ->and($representantes[0])->not->toHaveKey('raca')
        // Item que vem como string simples também é aproveitado como nome.
        ->and($representantes[1])->toBe(['tipo' => 'legal', 'nome' => 'SOCIO STRING'])
        ->and(json_encode($bloco))->not->toContain('raca');
});

test('ANVISA: sem AFE é informação, não irregularidade', function () {
    $vazio = (new AnvisaEmpresaFonte)->normalizar(['data' => [['autorizacoes' => []]]], 'sucesso')['anvisa_empresa'];

    $naoEncontrado = (new AnvisaEmpresaFonte)->normalizar([
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
    ], 'nao_encontrado')['anvisa_empresa'];

    expect($vazio['mensagem'])->toContain('Nenhuma autorização')
        ->and($vazio)->not->toHaveKey('status')
        ->and($vazio)->not->toHaveKey('nada_consta')
        ->and($naoEncontrado['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($naoEncontrado)->not->toHaveKey('nada_consta');
});

// ── Bombeiros (AVCB) ────────────────────────────────────────────────────────

test('AVCB: params são o endereço, não o documento', function () {
    $alvo = [
        'tipo_pessoa' => 'PJ', 'documento' => '12345678901234',
        'logradouro' => 'AVENIDA PAULISTA', 'numero_endereco' => '1636', 'municipio' => 'SAO PAULO',
    ];

    expect((new PmSpLicencaBombeirosFonte)->params($alvo))->toBe([
        'endereco' => 'AVENIDA PAULISTA',
        'municipio' => 'SAO PAULO',
        'numero' => '1636',
    ]);
});

test('AVCB: endereço incompleto não chama — 611 e 612 são billable', function () {
    $fonte = new PmSpLicencaBombeirosFonte;
    $completo = [
        'logradouro' => 'AVENIDA PAULISTA', 'numero_endereco' => '1636', 'municipio' => 'SAO PAULO',
    ];

    expect($fonte->aplicavelPara($completo))->toBeTrue()
        // Sem número, a busca devolveria o AVCB de outro imóvel do logradouro — pior que não achar.
        ->and($fonte->aplicavelPara(['logradouro' => 'AVENIDA PAULISTA', 'municipio' => 'SAO PAULO']))->toBeFalse()
        ->and($fonte->aplicavelPara(['numero_endereco' => '1636', 'municipio' => 'SAO PAULO']))->toBeFalse()
        ->and($fonte->motivoIndisponivel([]))->toContain('consulta cadastral');
});

test('AVCB: licença vigente vira dado, com a grafia numero_licensa da origem', function () {
    $bloco = (new PmSpLicencaBombeirosFonte)->normalizar(['data' => [[
        'bairro' => 'Bela Vista',
        'endereco' => 'Avenida Paulista, 1636',
        'municipio' => 'SAO PAULO / SP',
        // Grafia da origem, com "s" — não corrigir.
        // Valor REAL do smoke vem prefixado; o card já rotula "Licença nº".
        'numero_licensa' => 'Nº 123456',
        'ocupacao' => 'Serviços profissionais',
        'situacao' => 'AVCB Vigente',
        'tipo_licenca' => 'AVCB',
    ]]], 'sucesso')['pm_sp_licenca_bombeiros'];

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['identificadores']['numero_licenca'])->toBe('123456')
        ->and($bloco['identificadores']['tipo_licenca'])->toBe('AVCB')
        ->and($bloco['dados']['situacao'])->toBe('AVCB Vigente')
        ->and($bloco['dados']['endereco']['bairro'])->toBe('Bela Vista')
        ->and($bloco['mensagem'])->toContain('AVCB Vigente');
});

test('AVCB: endereço sem licença é dado, não veredito de irregularidade', function () {
    // A exigência de AVCB depende da ocupação e da área — ausência não é, por si, irregularidade.
    $bloco = (new PmSpLicencaBombeirosFonte)->normalizar([
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
    ], 'nao_encontrado')['pm_sp_licenca_bombeiros'];

    expect($bloco['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($bloco)->not->toHaveKey('status')
        ->and($bloco)->not->toHaveKey('nada_consta');
});

test('as duas nascem gated', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect((new AnvisaEmpresaFonte)->pronta())->toBeFalse()
        ->and((new PmSpLicencaBombeirosFonte)->pronta())->toBeFalse();
});
