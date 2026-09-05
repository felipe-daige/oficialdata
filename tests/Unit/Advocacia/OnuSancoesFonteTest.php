<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Fontes\Advocacia\OnuSancoesFonte;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['onu_sancoes']);
});

test('ONU fica selecionável após smoke 200 e mantém aviso de revisão humana', function () {
    $fonte = new OnuSancoesFonte;
    $item = collect(app(CatalogoFontesAvulsas::class)->grupos())
        ->flatMap(fn (array $grupo) => $grupo['fontes'])
        ->firstWhere('chave', 'onu_sancoes');

    expect($fonte->pronta())->toBeTrue()
        ->and($item['em_manutencao'])->toBeFalse()
        ->and($item['selecionavel'])->toBeTrue()
        ->and($item['descricao'])->toContain('Conselho de Segurança')
        ->and($item['especificidades'][0]['texto'])->toContain('search_score');
});

test('ONU usa nome ou razão social sem inferir min_score zero', function () {
    $fonte = new OnuSancoesFonte;

    expect($fonte->params([
        'tipo_pessoa' => 'PJ',
        'razao_social' => 'Empresa de Exemplo Ltda.',
        'min_score' => 95,
    ]))->toBe(['query' => 'Empresa de Exemplo Ltda.'])
        ->and($fonte->params([
            'tipo_pessoa' => 'PF',
            'razao_social' => '',
            'nome' => 'Nome de Exemplo',
        ]))->toBe(['query' => 'Nome de Exemplo'])
        ->and($fonte->aplicavelPara(['nome' => 'Nome de Exemplo']))->toBeTrue()
        ->and($fonte->aplicavelPara([]))->toBeFalse()
        ->and($fonte->motivoIndisponivel([]))->toContain('Nome completo');
});

test('ONU usa o array real quando count diverge e exige revisão manual no 200', function () {
    $resultado = (new OnuSancoesFonte)->normalizar([
        'data_count' => 1,
        'data' => [[
            'count' => 1,
            'resultados' => [
                [
                    'type' => 'INDIVIDUAL',
                    'data_id' => '1111111',
                    'first_name' => 'Nome',
                    'second_name' => 'de',
                    'third_name' => 'Exemplo',
                    'fourth_name' => '',
                    'un_list_type' => 'Somalia',
                    'reference_number' => 'SOi.111',
                    'listed_on' => '2012-08-23',
                    'gender' => '',
                    'submitted_by' => '',
                    'submitted_on' => null,
                    'comments1' => 'INTERPOL-UN Security Council Special Notice',
                    'nationality' => '',
                    'nationality2' => '',
                    'title' => '',
                    'designation' => '',
                    'list_type' => 'UN List',
                    'last_day_updated' => null,
                    'aliases' => 'Nome Alternativo',
                    'document_number' => '',
                    'delisted_on' => null,
                    'search_score' => 100,
                ],
                [
                    'type' => 'INDIVIDUAL',
                    'data_id' => '2222222',
                    'first_name' => 'Outro',
                    'second_name' => 'Nome',
                    'third_name' => '',
                    'fourth_name' => '',
                    'un_list_type' => 'Al-Qaida',
                    'reference_number' => 'QDi.111',
                    'listed_on' => '2001-10-17',
                    'gender' => '',
                    'submitted_by' => '',
                    'submitted_on' => null,
                    'comments1' => 'Registro de exemplo',
                    'nationality' => 'United Republic of Tanzania',
                    'nationality2' => '',
                    'title' => '',
                    'designation' => '',
                    'list_type' => 'UN List',
                    'last_day_updated' => '2010-10-21',
                    'aliases' => 'Outro Nome',
                    'document_number' => '',
                    'delisted_on' => null,
                ],
            ],
            'site_origem' => 'https://example.test/un-list',
            'site_receipt' => null,
        ]],
        'site_receipts' => [],
    ], 'sucesso')['onu_sancoes'];

    expect($resultado)->toMatchArray([
        'status' => 'Positiva',
        'nada_consta' => false,
        'total_registros' => 2,
        'contagem_origem' => 1,
        'contagem_divergente' => true,
        'site_origem' => 'https://example.test/un-list',
        'requer_revisao_manual' => true,
    ])->and($resultado['mensagem'])->toContain('possível(is) correspondência(s)')
        ->and($resultado['registros'])->toHaveCount(2)
        ->and($resultado['registros'][0]['reference_number'])->toBe('SOi.111')
        ->and($resultado['registros'][0]['aliases'])->toBe('Nome Alternativo')
        ->and($resultado['registros'][0]['search_score'])->toBe(100)
        ->and($resultado['comprovante'])->toBeNull();
});

test('ONU mantém 611 indeterminado e converte 612 em ausência de correspondência', function () {
    $fonte = new OnuSancoesFonte;
    $incompleto = $fonte->normalizar([
        'code_message' => 'Os dados estão incompletos no site de origem.',
        'errors' => ['Os dados não podem ser exibidos. Entre em contato.'],
        'site_receipts' => ['https://example.test/onu-611.pdf'],
    ], 'indeterminado')['onu_sancoes'];
    $ausente = $fonte->normalizar([
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
        'site_receipts' => ['https://example.test/onu-612.pdf'],
    ], 'nao_encontrado')['onu_sancoes'];

    expect($incompleto['status'])->toBe('INDETERMINADO')
        ->and($incompleto['mensagem'])->toContain('Os dados não podem ser exibidos')
        ->and($incompleto['comprovante'])->toBe('https://example.test/onu-611.pdf')
        ->and($ausente)->toMatchArray([
            'status' => 'Negativa',
            'nada_consta' => true,
            'total_registros' => 0,
            'registros' => [],
            'requer_revisao_manual' => false,
            'comprovante' => 'https://example.test/onu-612.pdf',
        ])->and($ausente['mensagem'])->toContain('Nenhuma possível correspondência');
});
