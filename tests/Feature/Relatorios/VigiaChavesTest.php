<?php

use App\Services\Relatorios\ChavesVigia;

/* Vigia: o que identifica um processo, um protesto e um ato da matrícula entre uma rodada e outra. */

it('processo entra pelo número CNJ; sem número fica fora; fonte que não respondeu vai para nao_responderam', function () {
    $dados = [
        'tjmg_eproc_primeiro_grau' => ['status' => 'sucesso', 'registros' => [
            ['processo' => '5001234-56.2026.8.13.0024', 'classe' => 'Execução de Título Extrajudicial', 'distribuicao' => '01/12/2026'],
            ['classe' => 'Sem número'],
        ]],
    ];
    $r = app(ChavesVigia::class)->processos($dados, ['tjmg_eproc_primeiro_grau', 'trf6_eproc_processos', 'protestos']);

    expect(array_keys($r['chaves']))->toBe(['50012345620268130024'])
        ->and($r['chaves']['50012345620268130024'])->toMatchArray(['numero' => '5001234-56.2026.8.13.0024', 'fonte' => 'tjmg_eproc_primeiro_grau',
            'classe' => 'Execução de Título Extrajudicial', 'distribuicao' => '01/12/2026'])
        ->and($r['nao_responderam'])->toBe(['trf6_eproc_processos']);
});

it('protestos: pelos registros, ou pela quantidade do cartório quando não há data', function () {
    $c = app(ChavesVigia::class);
    $comDatas = $c->protestos(['protestos' => ['status' => 'sucesso', 'registros' => [
        ['uf' => 'MG', 'cidade' => 'Belo Horizonte', 'data_protesto' => '2026-11-30', 'valor_protestado' => 1500.5],
        ['uf' => 'MG', 'cidade' => 'Belo Horizonte', 'data_protesto' => '2026-11-30', 'valor_protestado' => 1500.5],
    ]]]);
    expect($comDatas['respondeu'])->toBeTrue()->and($comDatas['chaves'])->toHaveCount(1)
        ->and(array_values($comDatas['chaves'])[0])->toMatchArray(['uf' => 'MG', 'cidade' => 'Belo Horizonte', 'data' => '2026-11-30', 'valor' => 1500.5, 'quantidade' => 2]);

    $soCartorios = $c->protestos(['protestos' => ['status' => 'sucesso', 'cartorios' => [['uf' => 'SP', 'cidade' => 'Campinas', 'quantidade' => 3]]]]);
    expect(array_values($soCartorios['chaves'])[0])->toMatchArray(['uf' => 'SP', 'cidade' => 'Campinas', 'data' => null, 'quantidade' => 3]);

    expect($c->protestos([])['respondeu'])->toBeFalse();
});

it('ato com ponto e hífen é o mesmo ato: "R.-5" e "R-5" não viram novidade', function () {
    expect(ChavesVigia::normalizarAto('R.-5'))->toBe('R-5')->and(ChavesVigia::normalizarAto('Av. -3'))->toBe('AV-3');
});

it('atos da matrícula normalizados: R-3, AV-7 e o cancelamento', function () {
    $atos = app(ChavesVigia::class)->atos([
        'cadeia' => [['ato' => 'r 3'], ['ato' => 'R.5']],
        'onus_vigentes' => [['ato' => 'av7']],
        'onus_cancelados' => [['ato' => 'R-2', 'ato_cancelamento' => 'Av-4']],
    ]);

    expect($atos)->toBe(['R-3' => 'transmissao', 'R-5' => 'transmissao', 'AV-7' => 'onus', 'R-2' => 'onus', 'AV-4' => 'cancelamento']);
});
