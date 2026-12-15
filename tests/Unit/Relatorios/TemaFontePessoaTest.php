<?php

use App\Services\Relatorios\LeitorResultados;
use App\Services\Relatorios\MontarRelatorioImovel;

uses(Tests\TestCase::class);

/*
 * Página Pessoas da Ficha (docs/superpowers/specs/2026-12-15-pessoas-pagina-design.md, local): cada fonte de
 * `pessoas[]` cai num dos 5 temas fixos e a pessoa leva os títulos protestados.
 */

it('cada grupo de fonte cai num dos 5 temas da ficha da pessoa; identificação e crédito ficam fora', function () {
    expect(LeitorResultados::temaDe('processos'))->toBe('processos')
        ->and(LeitorResultados::temaDe('protesto'))->toBe('protestos')
        ->and(LeitorResultados::temaDe('divida'))->toBe('dividas')
        ->and(LeitorResultados::temaDe('fiscal'))->toBe('dividas')
        ->and(LeitorResultados::temaDe('trabalhista'))->toBe('certidoes')
        ->and(LeitorResultados::temaDe('judicial_federal'))->toBe('certidoes')
        ->and(LeitorResultados::temaDe('tj_civel'))->toBe('certidoes')
        ->and(LeitorResultados::temaDe('tj_criminal'))->toBe('certidoes')
        ->and(LeitorResultados::temaDe('sancao'))->toBe('sancoes')
        ->and(LeitorResultados::temaDe('identificacao'))->toBeNull()
        ->and(LeitorResultados::temaDe('privada'))->toBeNull()
        ->and(LeitorResultados::temaDe('outros'))->toBeNull();
});

it('protestos() devolve os títulos da fonte de protesto da pessoa: cartório, cidade, UF, data e valor', function () {
    $linhas = [
        'protestos' => ['chave' => 'protestos', 'grupo' => 'protesto'],
        'cndt' => ['chave' => 'cndt', 'grupo' => 'trabalhista'],
    ];
    $resultados = [
        'protestos' => ['status' => 'Positiva', 'registros' => [
            ['uf' => 'SP', 'cidade' => 'CAMPINAS', 'cartorio' => '1º TABELIÃO DE PROTESTO', 'data_protesto' => '05/08/2025', 'valor_protestado' => 12000.0],
            ['uf' => 'SP', 'cidade' => 'VALINHOS', 'cartorio' => 'TABELIÃO DE VALINHOS', 'data_protesto' => '30/10/2026'],
        ]],
        'cndt' => ['status' => 'Negativa', 'registros' => [['cartorio' => 'não é protesto']]],
    ];

    expect(app(MontarRelatorioImovel::class)->protestos($linhas, $resultados))->toBe([
        ['cartorio' => '1º TABELIÃO DE PROTESTO', 'cidade' => 'CAMPINAS', 'uf' => 'SP', 'data' => '05/08/2025', 'valor' => 12000.0],
        ['cartorio' => 'TABELIÃO DE VALINHOS', 'cidade' => 'VALINHOS', 'uf' => 'SP', 'data' => '30/10/2026', 'valor' => null],
    ]);
});

it('pessoasAchados leva os protestos da pessoa consultada; quem ficou de fora sai com lista vazia', function () {
    $vendedor = ['documento' => '11144477735', 'nome' => 'MARIA', 'tipo_pessoa' => 'PF', 'papel' => 'vendedor', 'linhas' => [], 'processos' => [],
        'protestos' => [['cartorio' => 'X', 'cidade' => 'Y', 'uf' => 'SP', 'data' => '01/01/2026', 'valor' => 10.0]]];
    $fora = [['nome' => 'JOAO', 'documento' => '52998224725', 'papel' => 'conjuge', 'vinculo' => 'cônjuge de MARIA', 'motivo' => 'acima_do_limite']];

    $pessoas = MontarRelatorioImovel::pessoasAchados([$vendedor], [], [], $fora, []);

    expect($pessoas[0]['protestos'])->toBe($vendedor['protestos'])
        ->and($pessoas[1]['protestos'])->toBe([]);
});
