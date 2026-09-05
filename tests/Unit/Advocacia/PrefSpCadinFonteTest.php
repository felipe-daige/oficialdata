<?php

use App\Services\Consultas\Fontes\Advocacia\PrefSpCadinFonte;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', []);
});

test('CADIN SP permanece em manutenção até liberação pública', function () {
    expect((new PrefSpCadinFonte)->pronta())->toBeFalse();
});

test('CADIN SP envia somente CPF ou CNPJ do alvo', function () {
    $fonte = new PrefSpCadinFonte;

    expect($fonte->params(['tipo_pessoa' => 'PJ', 'documento' => '11.111.111/1111-11']))
        ->toBe(['cnpj' => '11111111111111'])
        ->and($fonte->params(['tipo_pessoa' => 'PF', 'documento' => '529.982.247-25']))
        ->toBe(['cpf' => '52998224725']);
});

test('CADIN SP normaliza órgãos, quantidade de pendências e comprovante do 200', function () {
    $resultado = (new PrefSpCadinFonte)->normalizar([
        'data' => [[
            'mensagem' => '',
            'pendencias' => [
                [
                    'orgao_responsavel' => 'Secretaria Municipal da Fazenda',
                    'pendencias' => '14',
                    'local_para_regularizacao' => 'Avenida Paulista',
                ],
                [
                    'orgao_responsavel' => 'Departamento Judicial',
                    'pendencias' => '21',
                    'local_para_regularizacao' => 'Avenida Paulista',
                ],
            ],
            'site_receipt' => 'https://example.test/cadin.pdf',
        ]],
    ], 'sucesso')['pref_sp_cadin'];

    expect($resultado)->toMatchArray([
        'status' => 'Positiva',
        'nada_consta' => false,
        'total_registros' => 2,
        'total_pendencias' => 35,
        'comprovante' => 'https://example.test/cadin.pdf',
    ])->and($resultado['registros'])->toHaveCount(2)
        ->and($resultado['registros'][0]['orgao_responsavel'])->toBe('Secretaria Municipal da Fazenda')
        ->and($resultado['registros'][1]['pendencias'])->toBe('21');
});

test('CADIN SP mantém 611 indeterminado e converte 612 em nada consta', function () {
    $fonte = new PrefSpCadinFonte;
    $incompleto = $fonte->normalizar([
        'code_message' => 'Os dados estão incompletos no site de origem.',
        'errors' => ['Os dados não podem ser exibidos. Entre em contato.'],
        'site_receipts' => ['https://example.test/cadin-611.pdf'],
    ], 'indeterminado')['pref_sp_cadin'];
    $ausente = $fonte->normalizar([
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
        'site_receipts' => ['https://example.test/cadin-612.pdf'],
    ], 'nao_encontrado')['pref_sp_cadin'];

    expect($incompleto['status'])->toBe('INDETERMINADO')
        ->and($incompleto['mensagem'])->toContain('Os dados não podem ser exibidos')
        ->and($incompleto['comprovante'])->toBe('https://example.test/cadin-611.pdf')
        ->and($ausente)->toMatchArray([
            'status' => 'Negativa',
            'nada_consta' => true,
            'total_registros' => 0,
            'registros' => [],
            'comprovante' => 'https://example.test/cadin-612.pdf',
        ]);
});
