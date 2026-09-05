<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Fontes\Advocacia\ComprotProcessoFonte;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['comprot_processo']);
});

test('COMPROT permanece em manutenção porque a origem está pausada e ainda falta input de período', function () {
    $item = collect(app(CatalogoFontesAvulsas::class)->grupos())
        ->flatMap(fn (array $grupo) => $grupo['fontes'])
        ->firstWhere('chave', 'comprot_processo');

    expect((new ComprotProcessoFonte)->pronta())->toBeFalse()
        ->and($item['em_manutencao'])->toBeTrue()
        ->and($item['selecionavel'])->toBeFalse()
        ->and($item['motivo_manutencao'])->toContain('API pausada')
        ->and($item['motivo_manutencao'])->toContain('período obrigatório');
});

test('COMPROT exige período ISO válido antes de montar chamada por CPF ou CNPJ', function () {
    $fonte = new ComprotProcessoFonte;
    $pj = [
        'tipo_pessoa' => 'PJ',
        'documento' => '11.111.111/1111-11',
        'data_inicio' => '2018-09-02',
        'data_fim' => '2018-11-05',
    ];
    $pf = array_replace($pj, [
        'tipo_pessoa' => 'PF',
        'documento' => '529.982.247-25',
    ]);

    expect($fonte->aplicavelPara($pj))->toBeTrue()
        ->and($fonte->params($pj))->toBe([
            'cnpj' => '11111111111111',
            'data_inicio' => '2018-09-02',
            'data_fim' => '2018-11-05',
        ])->and($fonte->aplicavelPara($pf))->toBeTrue()
        ->and($fonte->params($pf))->toBe([
            'cpf' => '52998224725',
            'data_inicio' => '2018-09-02',
            'data_fim' => '2018-11-05',
        ])->and($fonte->aplicavelPara(array_diff_key($pj, ['data_inicio' => true])))->toBeFalse()
        ->and($fonte->aplicavelPara(array_replace($pj, ['data_inicio' => '2018-02-30'])))->toBeFalse()
        ->and($fonte->aplicavelPara(array_replace($pj, [
            'data_inicio' => '2018-11-06',
            'data_fim' => '2018-11-05',
        ])))->toBeFalse()
        ->and($fonte->motivoIndisponivel([]))->toContain('AAAA-MM-DD');
});

test('COMPROT normaliza processos, movimentos, posicionamentos e comprovante do 200', function () {
    config()->set('consultas.lista_max_registros_processual', 200);

    $resultado = (new ComprotProcessoFonte)->normalizar([
        'data_count' => 1,
        'data' => [[
            'assunto' => '',
            'cnpj' => '',
            'cpf' => '11111111111',
            'documento_origem' => 'AUTOPERDIMENTO',
            'eprocesso' => 'Sim',
            'interessado' => 'Nome de Exemplo',
            'movimento_data' => '04/10/2018',
            'movimentos' => [[
                'data' => '04/10/2018',
                'tipo' => 'Movimentação',
                'sequencia' => '0004',
                'relacao' => '10239',
                'origem' => 'ORIGEM DE EXEMPLO',
                'destino' => 'DESTINO DE EXEMPLO',
                'principal' => '',
            ]],
            'numero' => '11111.111111/1111-11',
            'orgao' => 'ÓRGÃO DE EXEMPLO',
            'orgao_origem' => 'ORIGEM DE EXEMPLO',
            'posicionamentos' => [[
                'orgao_codigo' => '11111111',
                'orgao_sigla' => 'EX',
                'orgao' => 'ÓRGÃO DE EXEMPLO',
                'data' => '23/05/2022',
                'hora' => '17:23:59',
                'descricao' => 'Descrição de exemplo',
                'detalhe' => 'Detalhe de exemplo',
            ]],
            'procedencia' => 'PROCESSO DIGITAL',
            'profisc' => 'Não',
            'protocolo_data' => '11/11/1111',
            'rm' => '10239',
            'sequencia' => '0004',
            'sief' => 'Protocolizado pelo SIEF',
            'situacao' => 'EM ANDAMENTO',
            'tipo' => 'Digital',
            'uf' => 'SP',
            'site_receipt' => 'https://example.test/comprot.pdf',
        ]],
        'site_receipts' => ['https://example.test/comprot.pdf'],
    ], 'sucesso')['comprot_processo'];

    expect($resultado)->toMatchArray([
        'status' => 'Positiva',
        'nada_consta' => false,
        'total_registros' => 1,
        'comprovante' => 'https://example.test/comprot.pdf',
    ])->and($resultado['registros'])->toHaveCount(1)
        ->and($resultado['registros'][0]['numero'])->toBe('11111.111111/1111-11')
        ->and($resultado['registros'][0]['situacao'])->toBe('EM ANDAMENTO')
        ->and($resultado['registros'][0]['movimentos'][0]['sequencia'])->toBe('0004')
        ->and($resultado['registros'][0]['posicionamentos'][0]['hora'])->toBe('17:23:59')
        ->and($resultado['registros'][0])->not->toHaveKey('site_receipt');
});

test('COMPROT mantém 611 indeterminado e converte 612 em nada consta', function () {
    $fonte = new ComprotProcessoFonte;
    $incompleto = $fonte->normalizar([
        'code_message' => 'Os dados estão incompletos no site de origem.',
        'errors' => ['Os dados não podem ser exibidos. Entre em contato.'],
        'site_receipts' => ['https://example.test/comprot-611.pdf'],
    ], 'indeterminado')['comprot_processo'];
    $ausente = $fonte->normalizar([
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
        'site_receipts' => ['https://example.test/comprot-612.pdf'],
    ], 'nao_encontrado')['comprot_processo'];

    expect($incompleto['status'])->toBe('INDETERMINADO')
        ->and($incompleto['mensagem'])->toContain('Os dados não podem ser exibidos')
        ->and($incompleto['comprovante'])->toBe('https://example.test/comprot-611.pdf')
        ->and($ausente)->toMatchArray([
            'status' => 'Negativa',
            'nada_consta' => true,
            'total_registros' => 0,
            'registros' => [],
            'comprovante' => 'https://example.test/comprot-612.pdf',
        ]);
});
