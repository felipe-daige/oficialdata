<?php

use App\Services\CustoProcesso\MotorCustoProcesso;

/**
 * Motor do Cálculo de Custo de Processo. Ver docs/produtos/calculos/custo-processo.md.
 *
 * A conta é aritmética pura — sem banco, sem HTTP, sem relógio. Os números
 * abaixo são conferíveis à mão de propósito: se um teste quebrar, dá para
 * refazer a multiplicação no papel e saber de que lado está o erro.
 */
function motorCusto(): MotorCustoProcesso
{
    return new MotorCustoProcesso;
}

function itemCusto(array $extra = []): array
{
    return array_merge([
        'categoria' => 'outros',
        'descricao' => 'Linha',
        'tipo' => 'avulso',
        'quantidade' => 1,
        'horas' => 0,
        'frequencia' => null,
        'valor_unit_cents' => 0,
        'mes_inicio' => 1,
        'meses' => null,
        'alocacao_pct' => 100,
        'reembolsavel' => false,
    ], $extra);
}

// ─── Tipo `hora` e as frequências ─────────────────────────────────────────────

it('multiplica horas por dia pelos dias úteis e pelos meses', function () {
    // 2 pessoas × 4 h/dia × 21 dias × 3 meses = 504 h × R$ 100 = R$ 50.400
    $m = motorCusto()->calcular([
        'duracao_meses' => 3,
        'dias_uteis_mes' => 21,
        'itens' => [itemCusto([
            'categoria' => 'equipe', 'tipo' => 'hora', 'frequencia' => 'dia',
            'quantidade' => 2, 'horas' => 4, 'valor_unit_cents' => 10000,
        ])],
    ]);

    expect($m['linhas'][0]['horas_totais'])->toBe(504.0)
        ->and($m['total_cents'])->toBe(5040000)
        ->and($m['horas_totais'])->toBe(504.0);
});

it('usa semanas por mês nas linhas por semana', function () {
    // 1 × 5 h/semana × 4,33 semanas × 12 meses = 259,8 h × R$ 200 = R$ 51.960
    $m = motorCusto()->calcular([
        'duracao_meses' => 12,
        'semanas_mes' => 4.33,
        'itens' => [itemCusto([
            'tipo' => 'hora', 'frequencia' => 'semana',
            'quantidade' => 1, 'horas' => 5, 'valor_unit_cents' => 20000,
        ])],
    ]);

    expect($m['linhas'][0]['horas_totais'])->toBe(259.8)
        ->and($m['total_cents'])->toBe(5196000);
});

it('a frequência "total" não multiplica pelo período', function () {
    // Esforço fechado: 30 h para redigir a inicial NÃO viram 30 h × 24 meses.
    $m = motorCusto()->calcular([
        'duracao_meses' => 24,
        'itens' => [itemCusto([
            'tipo' => 'hora', 'frequencia' => 'total',
            'quantidade' => 1, 'horas' => 30, 'valor_unit_cents' => 15000,
        ])],
    ]);

    expect($m['linhas'][0]['horas_totais'])->toBe(30.0)
        ->and($m['total_cents'])->toBe(450000);
});

// ─── Recorrente e avulso ──────────────────────────────────────────────────────

it('multiplica a linha mensal pelos meses do período', function () {
    $m = motorCusto()->calcular([
        'duracao_meses' => 10,
        'itens' => [itemCusto(['tipo' => 'recorrente', 'valor_unit_cents' => 350000])],
    ]);

    expect($m['total_cents'])->toBe(3500000);
});

it('a linha avulsa não é multiplicada pelo período', function () {
    $m = motorCusto()->calcular([
        'duracao_meses' => 48,
        'itens' => [itemCusto(['tipo' => 'avulso', 'quantidade' => 2, 'valor_unit_cents' => 120000])],
    ]);

    expect($m['total_cents'])->toBe(240000)
        ->and($m['linhas'][0]['meses_efetivos'])->toBe(1);
});

// ─── Recorte do período ───────────────────────────────────────────────────────

it('respeita a duração própria da linha', function () {
    // O perito atua 2 meses; sem isto ele seria cobrado pelos 48 do processo.
    $m = motorCusto()->calcular([
        'duracao_meses' => 48,
        'itens' => [itemCusto(['tipo' => 'recorrente', 'valor_unit_cents' => 100000, 'meses' => 2])],
    ]);

    expect($m['total_cents'])->toBe(200000);
});

it('linha sem duração informada vai do mês de início até o fim', function () {
    $m = motorCusto()->calcular([
        'duracao_meses' => 12,
        'itens' => [itemCusto(['tipo' => 'recorrente', 'valor_unit_cents' => 100000, 'mes_inicio' => 10])],
    ]);

    // Meses 10, 11 e 12.
    expect($m['linhas'][0]['meses_efetivos'])->toBe(3)
        ->and($m['total_cents'])->toBe(300000);
});

it('corta a linha que estoura o período e avisa em vez de zerar em silêncio', function () {
    $m = motorCusto()->calcular([
        'duracao_meses' => 6,
        'itens' => [itemCusto([
            'descricao' => 'Sistema jurídico', 'tipo' => 'recorrente',
            'valor_unit_cents' => 50000, 'mes_inicio' => 5, 'meses' => 12,
        ])],
    ]);

    expect($m['linhas'][0]['meses_efetivos'])->toBe(2)
        ->and($m['linhas'][0]['recortado'])->toBeTrue()
        ->and($m['total_cents'])->toBe(100000)
        ->and($m['avisos'])->toHaveCount(1)
        ->and($m['avisos'][0])->toContain('Sistema jurídico');
});

it('gruda no último mês a linha que começa depois do fim do período', function () {
    // Zerar a linha seria pior: o custo sumiria da tela sem o usuário perceber.
    $m = motorCusto()->calcular([
        'duracao_meses' => 4,
        'itens' => [itemCusto(['tipo' => 'avulso', 'valor_unit_cents' => 90000, 'mes_inicio' => 40])],
    ]);

    expect($m['linhas'][0]['mes_inicio'])->toBe(4)
        ->and($m['linhas'][0]['recortado'])->toBeTrue()
        ->and($m['total_cents'])->toBe(90000);
});

// ─── Alocação ─────────────────────────────────────────────────────────────────

it('aplica a alocação sobre o bruto e mantém os dois valores visíveis', function () {
    $m = motorCusto()->calcular([
        'duracao_meses' => 10,
        'itens' => [itemCusto([
            'categoria' => 'escritorio', 'tipo' => 'recorrente',
            'valor_unit_cents' => 400000, 'alocacao_pct' => 5,
        ])],
    ]);

    expect($m['linhas'][0]['bruto_cents'])->toBe(4000000)
        ->and($m['linhas'][0]['total_cents'])->toBe(200000)
        ->and($m['total_cents'])->toBe(200000);
});

it('alocação 100 é o padrão quando o campo não vem', function () {
    $item = itemCusto(['tipo' => 'recorrente', 'valor_unit_cents' => 100000]);
    unset($item['alocacao_pct']);

    $m = motorCusto()->calcular(['duracao_meses' => 1, 'itens' => [$item]]);

    expect($m['linhas'][0]['alocacao_pct'])->toBe(100.0)
        ->and($m['total_cents'])->toBe(100000);
});

// ─── Reembolsável ─────────────────────────────────────────────────────────────

it('separa o reembolsável do custo líquido sem tirá-lo do total', function () {
    // O dinheiro sai do caixa na hora — por isso continua no total — mas volta,
    // por isso não entra no líquido. Somar as duas coisas seria contar duas vezes.
    $m = motorCusto()->calcular([
        'duracao_meses' => 12,
        'itens' => [
            itemCusto(['descricao' => 'Custas', 'categoria' => 'judicial', 'valor_unit_cents' => 300000, 'reembolsavel' => true]),
            itemCusto(['descricao' => 'Equipe', 'categoria' => 'equipe', 'tipo' => 'hora', 'frequencia' => 'total', 'horas' => 10, 'valor_unit_cents' => 20000]),
        ],
    ]);

    expect($m['total_cents'])->toBe(500000)
        ->and($m['total_reembolsavel_cents'])->toBe(300000)
        ->and($m['custo_liquido_cents'])->toBe(200000);
});

// ─── Agregações ───────────────────────────────────────────────────────────────

it('agrupa por categoria com percentual sobre o total', function () {
    $m = motorCusto()->calcular([
        'duracao_meses' => 1,
        'itens' => [
            itemCusto(['categoria' => 'equipe', 'valor_unit_cents' => 75000]),
            itemCusto(['categoria' => 'judicial', 'valor_unit_cents' => 25000]),
        ],
    ]);

    $porCategoria = collect($m['por_categoria'])->keyBy('categoria');

    expect($m['total_cents'])->toBe(100000)
        ->and($porCategoria['equipe']['pct'])->toBe(75.0)
        ->and($porCategoria['judicial']['pct'])->toBe(25.0)
        ->and($porCategoria)->toHaveCount(2);
});

it('o fluxo mensal fecha exatamente com o total', function () {
    // A divisão inteira do custo entre os meses deixa sobra; ela vai no primeiro
    // mês em vez de sumir. Sem isso o fluxo não bateria com o total.
    $m = motorCusto()->calcular([
        'duracao_meses' => 7,
        'itens' => [
            itemCusto(['tipo' => 'recorrente', 'valor_unit_cents' => 33333]),
            itemCusto(['tipo' => 'avulso', 'valor_unit_cents' => 12345, 'mes_inicio' => 4]),
        ],
    ]);

    expect(array_sum(array_column($m['fluxo_mensal'], 'total_cents')))->toBe($m['total_cents'])
        ->and($m['fluxo_mensal'])->toHaveCount(7)
        ->and(end($m['fluxo_mensal'])['acumulado_cents'])->toBe($m['total_cents']);
});

it('a linha avulsa cai inteira no mês de início do fluxo', function () {
    $m = motorCusto()->calcular([
        'duracao_meses' => 5,
        'itens' => [itemCusto(['tipo' => 'avulso', 'valor_unit_cents' => 500000, 'mes_inicio' => 3])],
    ]);

    $porMes = collect($m['fluxo_mensal'])->keyBy('mes');

    expect($porMes[3]['total_cents'])->toBe(500000)
        ->and($porMes[1]['total_cents'])->toBe(0)
        ->and($porMes[5]['total_cents'])->toBe(0);
});

it('o total é a soma das linhas já arredondadas', function () {
    // Garante que a tela não mostre linhas que não fecham com o rodapé: cada
    // linha arredonda uma vez, e o total só soma inteiros.
    $m = motorCusto()->calcular([
        'duracao_meses' => 3,
        'semanas_mes' => 4.33,
        'itens' => [
            itemCusto(['tipo' => 'hora', 'frequencia' => 'semana', 'horas' => 1, 'valor_unit_cents' => 33333]),
            itemCusto(['tipo' => 'hora', 'frequencia' => 'semana', 'horas' => 1, 'valor_unit_cents' => 33333]),
        ],
    ]);

    expect($m['total_cents'])->toBe(array_sum(array_column($m['linhas'], 'total_cents')));
});

// ─── Memória da linha ─────────────────────────────────────────────────────────

it('escreve a multiplicação por extenso para o usuário conferir', function () {
    $m = motorCusto()->calcular([
        'duracao_meses' => 3,
        'dias_uteis_mes' => 21,
        'itens' => [itemCusto([
            'tipo' => 'hora', 'frequencia' => 'dia',
            'quantidade' => 2, 'horas' => 4, 'valor_unit_cents' => 10000,
        ])],
    ]);

    expect($m['linhas'][0]['detalhe'])
        ->toContain('2 × 4 h por dia')
        ->toContain('21 dias')
        ->toContain('3 meses')
        ->toContain('504 h')
        ->toContain('R$ 100,00/h');
});

// ─── Bordas ───────────────────────────────────────────────────────────────────

it('cálculo sem linhas devolve zeros sem quebrar', function () {
    $m = motorCusto()->calcular(['duracao_meses' => 6, 'itens' => []]);

    expect($m['total_cents'])->toBe(0)
        ->and($m['custo_liquido_cents'])->toBe(0)
        ->and($m['por_categoria'])->toBe([])
        ->and($m['fluxo_mensal'])->toHaveCount(6);
});

it('normaliza período e multiplicadores inválidos em vez de dividir por zero', function () {
    $m = motorCusto()->calcular([
        'duracao_meses' => 0,
        'dias_uteis_mes' => 0,
        'semanas_mes' => 0,
        'itens' => [itemCusto(['valor_unit_cents' => 1000])],
    ]);

    expect($m['duracao_meses'])->toBe(1)
        ->and($m['dias_uteis_mes'])->toBe(1)
        ->and($m['semanas_mes'])->toBe(MotorCustoProcesso::SEMANAS_MES_PADRAO)
        ->and($m['media_mensal_cents'])->toBe(1000);
});

it('categoria e tipo desconhecidos caem em padrões seguros', function () {
    $m = motorCusto()->calcular([
        'duracao_meses' => 1,
        'itens' => [itemCusto(['categoria' => 'inventada', 'tipo' => 'inventado', 'valor_unit_cents' => 5000])],
    ]);

    expect($m['linhas'][0]['categoria'])->toBe('outros')
        ->and($m['linhas'][0]['tipo'])->toBe('avulso')
        ->and($m['total_cents'])->toBe(5000);
});

it('não deixa a duração passar do teto', function () {
    $m = motorCusto()->calcular(['duracao_meses' => 99999, 'itens' => []]);

    expect($m['duracao_meses'])->toBe(MotorCustoProcesso::DURACAO_MAXIMA_MESES);
});
