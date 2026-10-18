<?php

use App\Support\Reports\ResumoBensPdf;

it('separa achados do consultado e empresas sem converter ausência em negativa', function () {
    $resumo = ResumoBensPdf::montar(
        [['tipo' => 'imovel_matriculado'], ['tipo' => 'imovel_matriculado']],
        [['bens' => [['tipo' => 'imovel_rural']], 'fontes' => [['situacao' => 'nao_respondeu']]]],
        [
            ['fonte' => 'Registro de imóveis', 'uf' => 'SP', 'situacao' => 'positiva'],
            ['fonte' => 'Registro de imóveis', 'uf' => 'MS', 'situacao' => 'nao_respondeu'],
            ['fonte' => 'Registro de imóveis', 'uf' => 'MT', 'situacao' => 'nao_respondeu'],
            ['fonte' => 'Marcas', 'situacao' => 'negativa'],
            ['fonte' => 'BCB', 'situacao' => 'nao_consultada'],
            ['fonte' => 'SPU', 'situacao' => 'indeterminada'],
        ]
    );
    expect($resumo['contagens'])->toBe([
        ['rotulo' => 'Matrículas vinculadas', 'alvo' => 2, 'empresas' => 0],
        ['rotulo' => 'Parcelas rurais', 'alvo' => 0, 'empresas' => 1],
    ])->and($resumo['pendencias'])->toBe([
        'Registro de imóveis (MS, MT) — Sem resposta',
        'BCB — Não consultado',
        'SPU — Sem conclusão',
    ])->and($resumo['pendencias_empresas'])->toBe(1);
});

it('mantém estados de cobertura distintos inclusive quando o status está ausente', function () {
    $situacoes = array_map(fn ($status) => ResumoBensPdf::situacao($status), [
        'positiva', 'negativa', 'nao_respondeu', 'nao_consultada', 'indeterminada', null,
    ]);
    expect($situacoes)->toBe(['Com registros', 'Sem registros', 'Sem resposta', 'Não consultado', 'Sem conclusão', 'Situação não informada']);
});

it('preserva participações sem documento e distingue CNPJs alfanuméricos', function () {
    $outras = ResumoBensPdf::outrasParticipacoes([
        ['cnpj' => '12.ABC.345/01DE-35'], ['cnpj' => '12XYZ34501DE35'], ['razao_social' => 'Sem documento'],
    ], [['cnpj' => '12ABC34501DE35'], ['razao_social' => 'Outra sem documento']]);
    expect($outras)->toBe([['cnpj' => '12XYZ34501DE35'], ['razao_social' => 'Sem documento']]);
});
