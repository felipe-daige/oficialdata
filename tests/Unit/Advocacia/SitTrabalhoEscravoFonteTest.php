<?php

use App\Services\Consultas\Fontes\Advocacia\SitTrabalhoEscravoFonte;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', []);
});

test('SIT permanece em manutenção até liberação pública', function () {
    expect((new SitTrabalhoEscravoFonte)->pronta())->toBeFalse();
});

test('SIT envia somente o documento do alvo', function () {
    $fonte = new SitTrabalhoEscravoFonte;

    expect($fonte->params(['tipo_pessoa' => 'PJ', 'documento' => '11.111.111/1111-11']))
        ->toBe(['cnpj' => '11111111111111'])
        ->and($fonte->params(['tipo_pessoa' => 'PF', 'documento' => '529.982.247-25']))
        ->toBe(['cpf' => '52998224725']);
});

test('SIT normaliza todos os itens de data como registros positivos', function () {
    $resultado = (new SitTrabalhoEscravoFonte)->normalizar([
        'data_count' => 2,
        'data' => [
            [
                'ano_acao' => '2014',
                'cnae' => '1111-1/11',
                'cnpj' => '11111111111111',
                'cpf' => '',
                'decisao_data' => '18/03/2015',
                'estabelecimento' => 'Obra de Exemplo',
                'inclusao_data' => '23/03/2017',
                'lista_data' => '17/07/2025',
                'nome' => 'Nome de Exemplo',
                'site_origem' => 'https://example.test/origem',
                'trabalhadores_envolvidos' => 11,
                'uf' => 'SP',
                'site_receipt' => null,
            ],
            [
                'ano_acao' => '2020',
                'nome' => 'Outro Exemplo',
                'trabalhadores_envolvidos' => 3,
                'uf' => 'MG',
                'site_receipt' => 'https://example.test/sit.pdf',
            ],
        ],
        'site_receipts' => [],
    ], 'sucesso')['sit_trabalho_escravo'];

    expect($resultado['status'])->toBe('Positiva')
        ->and($resultado['nada_consta'])->toBeFalse()
        ->and($resultado['total_registros'])->toBe(2)
        ->and($resultado['registros'])->toHaveCount(2)
        ->and($resultado['registros'][0]['trabalhadores_envolvidos'])->toBe(11)
        ->and($resultado['registros'][1]['nome'])->toBe('Outro Exemplo')
        ->and($resultado['registros'][1])->not->toHaveKey('site_receipt')
        ->and($resultado['comprovante'])->toBe('https://example.test/sit.pdf');
});

test('SIT mantém 611 indeterminado e converte 612 em nada consta', function () {
    $fonte = new SitTrabalhoEscravoFonte;
    $incompleto = $fonte->normalizar([
        'code_message' => 'Os dados estão incompletos no site de origem.',
        'errors' => ['Os dados não podem ser exibidos. Entre em contato.'],
        'site_receipts' => ['https://example.test/sit-611.pdf'],
    ], 'indeterminado')['sit_trabalho_escravo'];
    $ausente = $fonte->normalizar([
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
        'site_receipts' => ['https://example.test/sit-612.pdf'],
    ], 'nao_encontrado')['sit_trabalho_escravo'];

    expect($incompleto['status'])->toBe('INDETERMINADO')
        ->and($incompleto['mensagem'])->toContain('Os dados não podem ser exibidos')
        ->and($incompleto['comprovante'])->toBe('https://example.test/sit-611.pdf')
        ->and($ausente)->toMatchArray([
            'status' => 'Negativa',
            'nada_consta' => true,
            'total_registros' => 0,
            'registros' => [],
            'comprovante' => 'https://example.test/sit-612.pdf',
        ]);
});
