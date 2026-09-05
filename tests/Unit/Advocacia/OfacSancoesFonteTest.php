<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Fontes\Advocacia\OfacSancoesFonte;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['ofac_sancoes']);
});

test('OFAC fica selecionável após smoke 200 e mantém aviso de revisão humana', function () {
    $fonte = new OfacSancoesFonte;
    $item = collect(app(CatalogoFontesAvulsas::class)->grupos())
        ->flatMap(fn (array $grupo) => $grupo['fontes'])
        ->firstWhere('chave', 'ofac_sancoes');

    expect($fonte->pronta())->toBeTrue()
        ->and($item['em_manutencao'])->toBeFalse()
        ->and($item['selecionavel'])->toBeTrue()
        ->and($item['descricao'])->toContain('correspondência potencial')
        ->and($item['especificidades'][0]['texto'])->toContain('revisão humana');
});

test('OFAC usa nome ou razão social sem inventar country ou min_score', function () {
    $fonte = new OfacSancoesFonte;

    expect($fonte->params([
        'tipo_pessoa' => 'PJ',
        'razao_social' => 'Empresa de Exemplo Ltda.',
        'country' => 'Brazil',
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

test('OFAC normaliza possíveis correspondências e exige revisão manual no 200', function () {
    $resultado = (new OfacSancoesFonte)->normalizar([
        'data_count' => 1,
        'data' => [[
            'resultados' => [
                [
                    'url' => 'https://example.test/ofac/1',
                    'name' => 'Nome de Exemplo',
                    'address' => '',
                    'type' => 'Entity',
                    'program' => 'FTO, SDGT',
                    'list' => 'SDN',
                    'score' => '100',
                ],
                [
                    'url' => 'https://example.test/ofac/2',
                    'name' => 'Nome Semelhante',
                    'address' => '201 E. Cherry Street, Suite D',
                    'type' => 'Entity',
                    'program' => 'SDGT',
                    'list' => 'SDN',
                    'score' => '88',
                ],
            ],
            'site_receipt' => 'https://example.test/ofac.pdf',
        ]],
        'site_receipts' => ['https://example.test/ofac.pdf'],
    ], 'sucesso')['ofac_sancoes'];

    expect($resultado)->toMatchArray([
        'status' => 'Positiva',
        'nada_consta' => false,
        'total_registros' => 2,
        'requer_revisao_manual' => true,
        'comprovante' => 'https://example.test/ofac.pdf',
    ])->and($resultado['mensagem'])->toContain('possível(is) correspondência(s)')
        ->and($resultado['registros'])->toHaveCount(2)
        ->and($resultado['registros'][0]['list'])->toBe('SDN')
        ->and($resultado['registros'][0]['score'])->toBe('100')
        ->and($resultado['registros'][1]['address'])->toContain('Cherry Street');
});

test('OFAC mantém 611 indeterminado e converte 612 em ausência de correspondência', function () {
    $fonte = new OfacSancoesFonte;
    $incompleto = $fonte->normalizar([
        'code_message' => 'Os dados estão incompletos no site de origem.',
        'errors' => ['Os dados não podem ser exibidos. Entre em contato.'],
        'site_receipts' => ['https://example.test/ofac-611.pdf'],
    ], 'indeterminado')['ofac_sancoes'];
    $ausente = $fonte->normalizar([
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
        'site_receipts' => ['https://example.test/ofac-612.pdf'],
    ], 'nao_encontrado')['ofac_sancoes'];

    expect($incompleto['status'])->toBe('INDETERMINADO')
        ->and($incompleto['mensagem'])->toContain('Os dados não podem ser exibidos')
        ->and($incompleto['comprovante'])->toBe('https://example.test/ofac-611.pdf')
        ->and($ausente)->toMatchArray([
            'status' => 'Negativa',
            'nada_consta' => true,
            'total_registros' => 0,
            'registros' => [],
            'requer_revisao_manual' => false,
            'comprovante' => 'https://example.test/ofac-612.pdf',
        ])->and($ausente['mensagem'])->toContain('Nenhuma possível correspondência');
});
