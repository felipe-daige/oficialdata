<?php

use App\Services\Investigacao\CreditoReunido;

uses(Tests\TestCase::class);

function dividaCreditoReunido(mixed $valor, ?string $data = '21/11/2025', string $credor = 'FINANCEIRA MODELO'): array
{
    return ['informante' => $credor, 'valor' => $valor, 'data_debito' => $data];
}

function baseCreditoReunido(array $registros = [], array $campos = []): array
{
    return ['bloco' => $campos + [
        'status' => $registros ? 'Positiva' : 'Negativa', 'nada_consta' => ! $registros,
        'total_registros' => count($registros), 'registros' => $registros,
    ], 'data' => '2026-12-28T15:00:00+00:00'];
}

it('une a repetida mantendo os centavos e o nome mais completo', function () {
    $r = CreditoReunido::montar([
        'credito_score_pj' => baseCreditoReunido([dividaCreditoReunido('R$ 884,40')], ['score' => 512]),
        'serasa' => baseCreditoReunido([dividaCreditoReunido(884, '2025-11-21', 'FM')], [
            'score' => 2, 'score_motivo' => 'Dívida com banco há mais de 90 dias', 'escala' => ['minimo' => 0, 'maximo' => 1000],
        ]),
    ]);
    expect(array_column($r['bases'], 'chave'))->toBe(['boavista', 'serasa', 'quod'])
        ->and($r['bases'][1]['score'])->toBe(['valor' => 2, 'faixa' => null, 'motivo' => 'Dívida com banco há mais de 90 dias',
            'escala' => ['minimo' => 0, 'maximo' => 1000]])
        ->and($r['quantidade'])->toBe(1)->and($r['total'])->toBe(884.40)->and($r['parcial'])->toBeFalse()
        ->and($r['dividas'])->toBe([
            ['credor' => 'FINANCEIRA MODELO', 'valor' => 884.40, 'data' => '21/11/2025', 'bases' => ['boavista', 'serasa']],
        ])
        ->and($r['anos'])->toBe([['ano' => 2025, 'dividas' => ['quantidade' => 1, 'valor' => 884.40]]])
        ->and($r['credores'][0])->toBe([
            'credor' => 'FINANCEIRA MODELO', 'quantidade' => 1, 'valor' => 884.40, 'ultima_data' => '21/11/2025',
            'bases' => ['boavista', 'serasa'],
        ]);
});

it('preserva duas dívidas iguais na mesma base e casa uma por vez', function () {
    $item = dividaCreditoReunido(200);
    $r = CreditoReunido::montar([
        'credito_score_pf' => baseCreditoReunido([$item, $item]),
        'serasa' => baseCreditoReunido([$item]),
    ]);
    expect($r)->toMatchArray(['quantidade' => 2, 'total' => 400.0])
        ->and(array_column($r['dividas'], 'bases'))->toBe([['boavista', 'serasa'], ['boavista']]);
});

it('compara a diferença absoluta em centavos', function ($valor, $quantidade) {
    $r = CreditoReunido::montar([
        'credito_score_pf' => baseCreditoReunido([dividaCreditoReunido(200)]),
        'serasa' => baseCreditoReunido([dividaCreditoReunido($valor)]),
    ]);
    expect($r['quantidade'])->toBe($quantidade);
})->with([[199.01, 1], [200.99, 1], [199, 2], [201, 2]]);

it('não casa por valor sem data válida nem por data sem valor', function () {
    $r = CreditoReunido::montar([
        'credito_score_pf' => baseCreditoReunido([dividaCreditoReunido(200, null), dividaCreditoReunido(null)]),
        'serasa' => baseCreditoReunido([dividaCreditoReunido(200, '31/02/2025'), dividaCreditoReunido(null)]),
    ]);
    expect($r)->toMatchArray(['quantidade' => 4, 'total' => 400.0, 'parcial' => true]);
});

it('só declara nada consta quando toda base consultada confirma e não há protestos', function () {
    $blocos = ['credito_score_pf' => baseCreditoReunido(), 'serasa' => baseCreditoReunido()];
    expect(CreditoReunido::montar($blocos)['nada'])->toBeTrue()
        ->and(CreditoReunido::montar($blocos + ['quod_restritivo_acoes' => baseCreditoReunido([], ['status' => 'INDETERMINADO'])])['nada'])->toBeFalse()
        ->and(CreditoReunido::montar($blocos + ['quod_restritivo_acoes' => baseCreditoReunido()])['nada'])->toBeTrue()
        ->and(CreditoReunido::montar(['protestos' => baseCreditoReunido()]))->toBeNull();
});

it('prefere a consulta de protestos e mantém o seu valor fora das dívidas', function () {
    $blocos = ['serasa' => baseCreditoReunido([dividaCreditoReunido(500)], [
        'protestos_informados' => 4, 'protestos_valor_total' => 'R$ 600,00',
    ])];
    $propria = baseCreditoReunido([], ['status' => 'Positiva', 'total_registros' => 7, 'valor_total' => 'R$ 940,12']);
    $semTotal = ['serasa' => baseCreditoReunido([], [
        'protestos_informados' => 1, 'protestos' => [['valor' => 'R$ 75,30']],
    ])];
    expect(CreditoReunido::montar($blocos)['protestos'])->toMatchArray(['quantidade' => 4, 'valor' => 600.0, 'fonte' => 'serasa'])
        ->and(CreditoReunido::montar($semTotal)['protestos'])->toMatchArray(['quantidade' => 1, 'valor' => 75.30, 'fonte' => 'serasa'])
        ->and(CreditoReunido::montar($blocos + ['protestos' => $propria]))->toMatchArray([
            'total' => 500.0, 'quantidade' => 1, 'protestos' => ['quantidade' => 7, 'valor' => 940.12, 'fonte' => 'protestos', 'registros' => []],
        ]);
});

it('lê os itens Quod e assinala uma lista menor que a contagem da origem', function () {
    $r = CreditoReunido::montar([
        'serasa' => baseCreditoReunido([dividaCreditoReunido(200)]),
        'quod_restritivo_acoes' => ['bloco' => ['status' => 'Positiva', 'score' => 899, 'negativacoes' => [
            'quantidade' => 3, 'valor_total' => 532.50,
            'itens' => [['credor' => 'FM', 'valor' => 200.25, 'ocorrido_em' => '2025-11-21']],
        ]]],
    ]);
    expect($r['bases'][2])->toMatchArray(['consultada' => true, 'respondeu' => true, 'quantidade' => 3, 'score' => null])
        ->and($r['dividas'][0]['bases'])->toBe(['serasa', 'quod'])
        ->and($r)->toMatchArray(['total' => 200.25, 'quantidade' => 1, 'parcial' => true]);
});

it('aceita bloco malformado e preserva o score recebido sem veredito', function () {
    $r = CreditoReunido::montar([
        'credito_score_pf' => 'resposta antiga',
        'serasa' => ['bloco' => ['score' => 0, 'status' => [], 'status_consulta' => 'INDISPONIVEL',
            'registros' => ['x', ['valor' => ['inválido'], 'data_debito' => []]], 'total_registros' => []], 'data' => []],
        'quod_restritivo_acoes' => ['bloco' => ['negativacoes' => 'inválido']],
    ]);
    expect($r['bases'][1])->toMatchArray(['consultada' => true, 'respondeu' => false, 'quantidade' => null, 'data' => null,
        'score' => ['valor' => 0, 'faixa' => null, 'motivo' => null, 'escala' => null]])
        ->and($r['dividas'])->toBe([])
        ->and($r['nada'])->toBeFalse();
});

it('lê o crédito dos relatórios com uma, duas e três bases sem somar a mesma dívida', function (int $quantidade) {
    $boavista = baseCreditoReunido([dividaCreditoReunido(200)], ['score' => 512])['bloco'];
    $serasa = baseCreditoReunido([dividaCreditoReunido(200)], ['score' => 2])['bloco'];
    $quod = ['status' => 'Positiva', 'negativacoes' => ['quantidade' => 1,
        'itens' => [['credor' => 'FINANCEIRA MODELO', 'valor' => 200, 'ocorrido_em' => '2025-11-21']]]];
    $dados = array_slice(['credito_score_pj' => $boavista, 'serasa' => $serasa, 'quod_restritivo_acoes' => $quod], 0, $quantidade);
    $leitor = app(\App\Services\Relatorios\CreditoRelatorio::class);
    $credito = $leitor->ler($dados, 'PJ');

    if ($quantidade === 1) {
        expect($credito)->not->toHaveKey('reunido');
    } else {
        expect($credito['reunido']['total'])->toBe(200.0)
            ->and($credito['reunido']['dividas'][0]['bases'])->toHaveCount($quantidade)
            ->and($credito['reunido']['bases'][0]['score']['valor'])->toBe(512)
            ->and($credito['reunido']['bases'][1]['score']['valor'])->toBe(2);
    }
})->with([1, 2, 3]);

it('informa a falha mesmo com uma resposta limpa', function () {
    $servico = app(\App\Services\Relatorios\CreditoRelatorio::class);
    $r = $servico->ler([
        'credito_score_pf' => baseCreditoReunido()['bloco'],
        '_fontes_erro' => ['serasa' => ['status' => 'erro']],
    ], 'PF', $servico::fontes('PF'))['reunido'];

    expect(array_column($r['bases'], 'respondeu'))->toBe([true, false, false])
        ->and($r['nada'])->toBeFalse()
        ->and($servico::frase($r))->toContain('não permitem concluir');
});
