<?php

use App\Models\ConsultaResultado;

function resultadoCom(array $dados): ConsultaResultado
{
    $r = new ConsultaResultado;
    $r->resultado_dados = $dados;

    return $r;
}

test('🔴 certidão EMITIDA nunca é "sem resultado", mesmo com nada_consta true', function () {
    // Em certidão, `nada_consta = true` é NEGATIVA: o documento limpo que o cliente comprou.
    // O lote #432 (TJMG cível+criminal, pagas) anunciava "não localizou correspondências".
    $r = resultadoCom([
        'certidao_tjmg_civel' => ['status' => 'Negativa', 'nada_consta' => true, 'certidao_codigo' => '2608-2811'],
    ]);

    expect($r->temRespostaSemResultado())->toBeFalse();
});

test('lista genuinamente vazia continua sendo "sem resultado"', function () {
    expect(resultadoCom(['busca_cpf_por_nome' => ['nada_consta' => true, 'total_registros' => 0]])->temRespostaSemResultado())
        ->toBeTrue()
        ->and(resultadoCom(['obito' => ['nada_consta' => true, 'status_consulta' => 'SUCESSO']])->temRespostaSemResultado())
        ->toBeTrue()
        ->and(resultadoCom(['x' => ['status_consulta' => 'NAO_ENCONTRADO']])->temRespostaSemResultado())
        ->toBeTrue();
});

test('🔴 UMA fonte sem achado não é o veredito do alvo inteiro', function () {
    // Foi o defeito do #432: o CADIN corretamente não tinha o CNPJ, e isso apagava da tela as
    // duas certidões entregues ao lado.
    $r = resultadoCom([
        'sefaz_mg_cadin' => ['status' => 'Negativa', 'nada_consta' => true],
        'certidao_tjmg_civel' => ['status' => 'Negativa', 'nada_consta' => true, 'certidao_codigo' => '2608-2811'],
    ]);

    expect($r->temRespostaSemResultado())->toBeFalse();

    // Todas vazias, aí sim.
    expect(resultadoCom([
        'sefaz_mg_cadin' => ['nada_consta' => true],
        'sefaz_mg_protesto' => ['nada_consta' => true],
    ])->temRespostaSemResultado())->toBeTrue();
});

test('bloco cadastral não vota: ele não fala de achado', function () {
    // `qsa`/`cnaes` não têm vocabulário de desfecho — contá-los faria toda consulta "ter resultado".
    $r = resultadoCom([
        'qsa' => ['socios' => []],
        'cnaes' => ['principal' => '6920-6/01'],
        'busca_cpf_por_nome' => ['nada_consta' => true],
    ]);

    expect($r->temRespostaSemResultado())->toBeTrue();

    // Sem nenhuma fonte avaliável, não há o que afirmar.
    expect(resultadoCom(['qsa' => ['socios' => []]])->temRespostaSemResultado())->toBeFalse();
});
