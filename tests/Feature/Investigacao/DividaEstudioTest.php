<?php

use App\Services\Investigacao\DividaEstudio;

it('desdobra as inscrições da PGFN sem somar os subtotais das naturezas', function () {
    $divida = DividaEstudio::ler('pgfn_devedores', [
        'total_registros' => 1,
        'registros' => [['descricao' => 'Tributário', 'total' => '500,00', 'debitos' => [
            ['inscricao' => '001', 'valor_divida' => '0,10', 'data_inscricao' => '2025-02-17'],
            ['inscricao' => '002', 'valor_divida' => 0.20],
        ]]],
        'outras_inscricoes' => [['inscricao' => '003', 'valor_divida' => 20]],
    ]);

    expect($divida)->toMatchArray(['nada' => false, 'total' => 1, 'valor' => 0.30])
        ->and($divida['registros'])->toHaveCount(2)
        ->and($divida['registros'][0])->toBe([
            'credor' => 'PGFN', 'origem' => 'Tributário', 'valor' => 0.10, 'desde' => '17/02/2025', 'cidade' => null, 'uf' => null,
        ]);
});

it('só soma títulos detalhados quando todos os valores são conhecidos', function (int $total, array $registros) {
    $bloco = ['total_registros' => $total, 'registros' => $registros];

    expect(DividaEstudio::ler('protestos', $bloco))->toMatchArray(['nada' => false, 'total' => $total, 'valor' => null])
        ->and(DividaEstudio::ler('protestos', $bloco + ['valor_total' => 'R$ 1.647,06'])['valor'])->toBe(1647.06);
})->with([
    'valor ausente' => [2, [['valor_protestado' => 50], ['cartorio' => 'Cartório Modelo']]],
    'detalhamento parcial' => [4, [['valor_protestado' => 50]]],
]);

it('distingue ausência confirmada de resposta indeterminada', function () {
    expect(DividaEstudio::ler('protestos', ['status' => 'INDETERMINADO', 'total_registros' => 0]))->toBeNull()
        ->and(DividaEstudio::ler('pge_sp_divida_ativa', ['status' => 'SUCESSO', 'registros' => []]))->toBeNull()
        ->and(DividaEstudio::ler('protestos', ['status' => 'Negativa']))->toBe([
            'nada' => true, 'total' => 0, 'valor' => null, 'registros' => [],
        ]);
});

it('agrupa protestos do mesmo cartório em ordem de valor com a data mais recente', function () {
    $divida = DividaEstudio::ler('protestos', ['registros' => [
        ['cartorio' => 'Cartório Modelo', 'valor_protestado' => 10.20, 'data_protesto' => '31/12/2025'],
        ['cartorio' => 'Cartório Exemplo', 'valor_protestado' => 15.10, 'data_protesto' => '12/01/2026'],
        ['cartorio' => 'Cartório Modelo', 'valor_protestado' => 20.10, 'data_protesto' => '2026-01-02'],
    ]]);

    expect(DividaEstudio::porCredor($divida['registros']))->toBe([
        ['credor' => 'Cartório Modelo', 'quantidade' => 2, 'valor' => 30.30, 'ultima_data' => '02/01/2026'],
        ['credor' => 'Cartório Exemplo', 'quantidade' => 1, 'valor' => 15.10, 'ultima_data' => '12/01/2026'],
    ]);
});

it('acerta a grafia da cidade e tira o órgão repetido no departamento', function () {
    $cidade = fn (array $r) => DividaEstudio::registros('protestos', ['registros' => [$r + ['valor_protestado' => 1]]])[0]['cidade'];
    expect($cidade(['cidade' => 'SAO PAULO', 'uf' => 'SP']))->toBe('São Paulo')
        ->and($cidade(['cidade' => 'LUGAR INEXISTENTE', 'uf' => 'SP']))->toBe('LUGAR INEXISTENTE')
        ->and(DividaEstudio::orgao(['orgao_responsavel' => 'Órgão Modelo - Órgão Modelo']))->toBe('Órgão Modelo')
        ->and(DividaEstudio::orgao(['orgao_responsavel' => 'Procuradoria - Departamento Fiscal da Procuradoria']))->toBe('Departamento Fiscal da Procuradoria')
        ->and(DividaEstudio::orgao(['orgao_responsavel' => 'Secretaria - Departamento de Rendas']))->toBe('Secretaria - Departamento de Rendas');
});
