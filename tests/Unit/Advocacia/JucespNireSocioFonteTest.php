<?php

use App\Services\Consultas\Fontes\Advocacia\JucespNireSocioFonte;

/**
 * JUCESP busca inversa (sócio → empresas). Contrato do painel colado em 2026-07-29.
 *
 * É o caminho que fecha a árvore de alvos: a ficha vai da empresa aos sócios, esta vai do sócio às
 * empresas. Fonte de DADO — constar em 5 empresas não é veredito nenhum.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['jucesp_nire_socio']);
    config()->set('consultas.govbr.login_cpf', '08403652178');
    config()->set('consultas.govbr.login_senha', 'segredo');
});

function nireSocioData(array $resultados): array
{
    return ['data' => [['resultados' => $resultados, 'site_receipt' => 'https://x.test/socio.html']]];
}

test('PF vai em socio_cpf, PJ em socio_cnpj — nunca em socio_nome', function () {
    // Busca nominal produz homônimo, e atribuir a empresa de um homônimo ao alvo é pior que não
    // achar nada.
    $pf = (new JucespNireSocioFonte)->params(['tipo_pessoa' => 'PF', 'documento' => '529.982.247-25']);
    $pj = (new JucespNireSocioFonte)->params(['tipo_pessoa' => 'PJ', 'documento' => '12.345.678/9012-34']);

    expect($pf)->toBe([
        'socio_cpf' => '52998224725',
        'inclui_inativas' => '1',
        'login_cpf' => '08403652178',
        'login_senha' => 'segredo',
    ])
        ->and($pj['socio_cnpj'])->toBe('12345678901234')
        ->and($pj)->not->toHaveKey('socio_nome')
        ->and($pf)->not->toHaveKey('socio_nome');
});

test('inclui_inativas é configurável e vem ligado por padrão', function () {
    config()->set('advocacia.jucesp.inclui_inativas', false);

    expect((new JucespNireSocioFonte)->params(['tipo_pessoa' => 'PF', 'documento' => '52998224725'])['inclui_inativas'])
        ->toBe('0');
});

test('as empresas encontradas viram a relação, e cada uma é um alvo em potencial', function () {
    $bloco = (new JucespNireSocioFonte)->normalizar(nireSocioData([
        ['nire' => '35300158814', 'empresa' => 'ACME LTDA', 'municipio' => 'São Paulo', 'nome' => 'JOSE DA SILVA', 'documento' => '123.456.789-01'],
        ['nire' => '35211111111', 'empresa' => 'BETA HOLDING SA', 'municipio' => 'Campinas', 'nome' => 'JOSE DA SILVA', 'documento' => '123.456.789-01'],
    ]), 'sucesso')['jucesp_nire_socio'];

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['dados']['total_empresas'])->toBe(2)
        ->and($bloco['empresas'][0])->toBe([
            'nire' => '35300158814',
            'empresa' => 'ACME LTDA',
            'municipio' => 'São Paulo',
            'nome' => 'JOSE DA SILVA',
            'documento' => '123.456.789-01',
        ])
        ->and($bloco['mensagem'])->toContain('2 empresa(s)')
        ->and($bloco['comprovante'])->toBe('https://x.test/socio.html');
});

test('linha repetida por acúmulo de cargo não infla a contagem', function () {
    // O exemplo do painel traz 3 entradas idênticas — contar 3 empresas seria mentir no card.
    $linha = ['nire' => '35300158814', 'empresa' => 'ACME LTDA', 'municipio' => 'São Paulo', 'documento' => '123.456.789-01'];

    $bloco = (new JucespNireSocioFonte)->normalizar(nireSocioData([$linha, $linha, $linha]), 'sucesso')['jucesp_nire_socio'];

    expect($bloco['dados']['total_empresas'])->toBe(1)
        ->and($bloco['empresas'])->toHaveCount(1);
});

test('é fonte de DADO: nenhuma empresa não é regularidade', function () {
    $vazio = (new JucespNireSocioFonte)->normalizar(nireSocioData([]), 'sucesso')['jucesp_nire_socio'];

    $naoEncontrado = (new JucespNireSocioFonte)->normalizar([
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
    ], 'nao_encontrado')['jucesp_nire_socio'];

    expect($vazio['status_consulta'])->toBe('SUCESSO')
        ->and($vazio['mensagem'])->toContain('Nenhuma empresa encontrada')
        ->and($vazio)->not->toHaveKey('status')
        ->and($vazio)->not->toHaveKey('nada_consta')
        ->and($naoEncontrado['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($naoEncontrado)->not->toHaveKey('nada_consta');
});

test('exige credencial e gate, como a ficha', function () {
    expect((new JucespNireSocioFonte)->pronta())->toBeTrue()
        ->and((new JucespNireSocioFonte)->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and((new JucespNireSocioFonte)->slug())->toBe('junta-comercial/sp/nire-socio');

    config()->set('consultas.govbr.login_senha', '');
    expect((new JucespNireSocioFonte)->pronta())->toBeFalse();

    config()->set('consultas.govbr.login_senha', 'segredo');
    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect((new JucespNireSocioFonte)->pronta())->toBeFalse();
});

test('620 de primeira autorização é estado acionável', function () {
    $bloco = (new JucespNireSocioFonte)->normalizar([
        'code_message' => 'É necessário autorizar o acesso no gov.br (https://sso.acesso.gov.br/autorizar)',
    ], 'erro_participante')['jucesp_nire_socio'];

    expect($bloco['status_consulta'])->toBe('AUTORIZACAO_PENDENTE')
        ->and($bloco['url_autorizacao'])->toBe('https://sso.acesso.gov.br/autorizar');
});
