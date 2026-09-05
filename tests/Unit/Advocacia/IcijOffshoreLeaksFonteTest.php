<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Fontes\Advocacia\IcijOffshoreLeaksFonte;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['icij_offshore_leaks']);
});

test('ICIJ fica selecionável após smoke 200 e mantém aviso de vínculo potencial', function () {
    $fonte = new IcijOffshoreLeaksFonte;
    $item = collect(app(CatalogoFontesAvulsas::class)->grupos())
        ->flatMap(fn (array $grupo) => $grupo['fontes'])
        ->firstWhere('chave', 'icij_offshore_leaks');

    expect($fonte->pronta())->toBeTrue()
        ->and($item['em_manutencao'])->toBeFalse()
        ->and($item['selecionavel'])->toBeTrue()
        ->and($item['descricao'])->toContain('vínculo potencial')
        ->and($item['especificidades'][0]['texto'])->toContain('não confirma vínculo');
});

test('ICIJ usa nome ou razão social sem inventar country', function () {
    $fonte = new IcijOffshoreLeaksFonte;

    expect($fonte->params([
        'tipo_pessoa' => 'PJ',
        'razao_social' => 'Empresa de Exemplo Ltda.',
        'country' => 'Brazil',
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

test('ICIJ normaliza possíveis vínculos e preserva a contagem da origem no 200', function () {
    $resultado = (new IcijOffshoreLeaksFonte)->normalizar([
        'data_count' => 1,
        'data' => [[
            'entidades' => [[
                'descricao' => '',
                'endereco_pais' => 'Nome de Exemplo',
                'origem' => 'Aruba',
                'url' => 'https://example.test/icij/entidade-1',
                'campo_nao_mapeado' => 'não persistir',
            ]],
            'entidades_count' => 1,
            'site_receipt' => 'https://example.test/icij.pdf',
        ]],
        'site_receipts' => ['https://example.test/icij.pdf'],
    ], 'sucesso')['icij_offshore_leaks'];

    expect($resultado)->toMatchArray([
        'status' => 'Positiva',
        'nada_consta' => false,
        'total_registros' => 1,
        'contagem_origem' => 1,
        'contagem_divergente' => false,
        'requer_revisao_manual' => true,
        'comprovante' => 'https://example.test/icij.pdf',
    ])->and($resultado['mensagem'])->toContain('possível(is) correspondência(s)')
        ->and($resultado['registros'])->toHaveCount(1)
        ->and($resultado['registros'][0])->toBe([
            'descricao' => '',
            'endereco_pais' => 'Nome de Exemplo',
            'origem' => 'Aruba',
            'url' => 'https://example.test/icij/entidade-1',
        ]);
});

test('ICIJ detecta divergência entre entidades_count e o array real', function () {
    $resultado = (new IcijOffshoreLeaksFonte)->normalizar([
        'data' => [[
            'entidades' => [
                ['descricao' => 'Entidade 1'],
                ['descricao' => 'Entidade 2'],
            ],
            'entidades_count' => 1,
        ]],
    ], 'sucesso')['icij_offshore_leaks'];

    expect($resultado['total_registros'])->toBe(2)
        ->and($resultado['contagem_origem'])->toBe(1)
        ->and($resultado['contagem_divergente'])->toBeTrue();
});

test('ICIJ mantém 611 indeterminado e converte 612 em ausência de correspondência', function () {
    $fonte = new IcijOffshoreLeaksFonte;
    $incompleto = $fonte->normalizar([
        'code_message' => 'Os dados estão incompletos no site de origem.',
        'errors' => ['Os dados não podem ser exibidos. Entre em contato.'],
        'site_receipts' => ['https://example.test/icij-611.pdf'],
    ], 'indeterminado')['icij_offshore_leaks'];
    $ausente = $fonte->normalizar([
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
        'site_receipts' => ['https://example.test/icij-612.pdf'],
    ], 'nao_encontrado')['icij_offshore_leaks'];

    expect($incompleto['status'])->toBe('INDETERMINADO')
        ->and($incompleto['mensagem'])->toContain('Os dados não podem ser exibidos')
        ->and($incompleto['comprovante'])->toBe('https://example.test/icij-611.pdf')
        ->and($ausente)->toMatchArray([
            'status' => 'Negativa',
            'nada_consta' => true,
            'total_registros' => 0,
            'registros' => [],
            'requer_revisao_manual' => false,
            'comprovante' => 'https://example.test/icij-612.pdf',
        ])->and($ausente['mensagem'])->toContain('Nenhuma possível correspondência');
});
