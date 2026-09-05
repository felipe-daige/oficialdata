<?php

use App\Services\Consultas\Fontes\Advocacia\CarfProcessoFonte;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', []);
});

test('CARF permanece em manutenção até liberação pública', function () {
    expect((new CarfProcessoFonte)->pronta())->toBeFalse();
});

test('CARF usa CPF ou CNPJ sem acionar processo ou período opcionais', function () {
    $fonte = new CarfProcessoFonte;

    expect($fonte->params(['tipo_pessoa' => 'PJ', 'documento' => '11.111.111/1111-11']))
        ->toBe(['cnpj' => '11111111111111'])
        ->and($fonte->params(['tipo_pessoa' => 'PF', 'documento' => '529.982.247-25']))
        ->toBe(['cpf' => '52998224725']);
});

test('CARF normaliza todos os processos com andamentos e recursos do 200', function () {
    config()->set('consultas.lista_max_registros_processual', 200);

    $resultado = (new CarfProcessoFonte)->normalizar([
        'data_count' => 2,
        'data' => [
            [
                'processo' => '11111.111111/1111-11',
                'contribuinte' => 'Contribuinte de Exemplo',
                'data' => '11/11/1111',
                'tributo' => 'IRPF',
                'andamentos' => [[
                    'data' => '11/11/1111',
                    'ocorrencia' => 'DISTRIBUÍDO PARA RELATOR',
                ]],
                'recursos' => [[
                    'data' => '11/11/1111',
                    'tipo' => 'RECURSO VOLUNTÁRIO',
                ]],
                'site_receipt' => null,
            ],
            [
                'processo' => '22222.222222/2222-22',
                'contribuinte' => 'Outro Contribuinte',
                'data' => '12/12/1111',
                'tributo' => 'IRPJ',
                'andamentos' => [],
                'recursos' => [],
                'site_receipt' => 'https://example.test/carf.pdf',
            ],
        ],
        'site_receipts' => [],
    ], 'sucesso')['carf_processo'];

    expect($resultado)->toMatchArray([
        'status' => 'Positiva',
        'nada_consta' => false,
        'total_registros' => 2,
        'comprovante' => 'https://example.test/carf.pdf',
    ])->and($resultado['registros'])->toHaveCount(2)
        ->and($resultado['registros'][0]['processo'])->toBe('11111.111111/1111-11')
        ->and($resultado['registros'][0]['andamentos'][0]['ocorrencia'])->toBe('DISTRIBUÍDO PARA RELATOR')
        ->and($resultado['registros'][0]['recursos'][0]['tipo'])->toBe('RECURSO VOLUNTÁRIO')
        ->and($resultado['registros'][1]['tributo'])->toBe('IRPJ')
        ->and($resultado['registros'][1])->not->toHaveKey('site_receipt');
});

test('CARF mantém 611 indeterminado e converte 612 em nada consta', function () {
    $fonte = new CarfProcessoFonte;
    $incompleto = $fonte->normalizar([
        'code_message' => 'Os dados estão incompletos no site de origem.',
        'errors' => ['Os dados não podem ser exibidos. Entre em contato.'],
        'site_receipts' => ['https://example.test/carf-611.pdf'],
    ], 'indeterminado')['carf_processo'];
    $ausente = $fonte->normalizar([
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
        'site_receipts' => ['https://example.test/carf-612.pdf'],
    ], 'nao_encontrado')['carf_processo'];

    expect($incompleto['status'])->toBe('INDETERMINADO')
        ->and($incompleto['mensagem'])->toContain('Os dados não podem ser exibidos')
        ->and($incompleto['comprovante'])->toBe('https://example.test/carf-611.pdf')
        ->and($ausente)->toMatchArray([
            'status' => 'Negativa',
            'nada_consta' => true,
            'total_registros' => 0,
            'registros' => [],
            'comprovante' => 'https://example.test/carf-612.pdf',
        ]);
});
