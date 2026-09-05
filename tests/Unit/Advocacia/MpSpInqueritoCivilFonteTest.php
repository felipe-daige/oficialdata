<?php

use App\Services\Consultas\Fontes\Advocacia\MpSpInqueritoCivilFonte;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', []);
});

test('Inquérito Civil MP-SP permanece em manutenção até liberação pública', function () {
    expect((new MpSpInqueritoCivilFonte)->pronta())->toBeFalse();
});

test('Inquérito Civil MP-SP usa CPF ou CNPJ sem acionar modos opcionais', function () {
    $fonte = new MpSpInqueritoCivilFonte;

    expect($fonte->params(['tipo_pessoa' => 'PJ', 'documento' => '11.111.111/1111-11']))
        ->toBe(['cnpj' => '11111111111111'])
        ->and($fonte->params(['tipo_pessoa' => 'PF', 'documento' => '529.982.247-25']))
        ->toBe(['cpf' => '52998224725']);
});

test('Inquérito Civil MP-SP normaliza procedimentos e comprovante do 200', function () {
    $resultado = (new MpSpInqueritoCivilFonte)->normalizar([
        'data' => [[
            'data_informacoes' => '06/11/2025',
            'inquerito_civil' => 'Consulta de Inquérito Civil',
            'possui_inqueritos' => true,
            'procedimentos' => [
                [
                    'numero_mp' => 'MP-0001',
                    'classe' => 'Inquérito Civil',
                    'unidade_administrativa' => 'Promotoria de Justiça do Patrimônio Público e Social',
                    'area' => '111.11',
                    'assuntos' => ['DIREITO AMBIENTAL>Flora'],
                ],
            ],
            'quantidade' => 1,
            'site_receipt' => 'https://example.test/mp-sp.pdf',
        ]],
    ], 'sucesso')['mp_sp_inquerito_civil'];

    expect($resultado)->toMatchArray([
        'status' => 'Positiva',
        'nada_consta' => false,
        'total_registros' => 1,
        'data_informacoes' => '06/11/2025',
        'inquerito_civil' => 'Consulta de Inquérito Civil',
        'possui_inqueritos' => true,
        'comprovante' => 'https://example.test/mp-sp.pdf',
    ])->and($resultado['registros'])->toHaveCount(1)
        ->and($resultado['registros'][0]['numero_mp'])->toBe('MP-0001')
        ->and($resultado['registros'][0]['assuntos'])->toBe(['DIREITO AMBIENTAL>Flora']);
});

test('Inquérito Civil MP-SP mantém 611 indeterminado e converte 612 em nada consta', function () {
    $fonte = new MpSpInqueritoCivilFonte;
    $incompleto = $fonte->normalizar([
        'code_message' => 'Os dados estão incompletos no site de origem.',
        'errors' => ['Os dados não podem ser exibidos. Entre em contato.'],
        'site_receipts' => ['https://example.test/mp-sp-611.pdf'],
    ], 'indeterminado')['mp_sp_inquerito_civil'];
    $ausente = $fonte->normalizar([
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
        'site_receipts' => ['https://example.test/mp-sp-612.pdf'],
    ], 'nao_encontrado')['mp_sp_inquerito_civil'];

    expect($incompleto['status'])->toBe('INDETERMINADO')
        ->and($incompleto['mensagem'])->toContain('Os dados não podem ser exibidos')
        ->and($incompleto['comprovante'])->toBe('https://example.test/mp-sp-611.pdf')
        ->and($ausente)->toMatchArray([
            'status' => 'Negativa',
            'nada_consta' => true,
            'total_registros' => 0,
            'registros' => [],
            'comprovante' => 'https://example.test/mp-sp-612.pdf',
        ]);
});
