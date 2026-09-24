<?php

use App\Services\Correcao\CorrecaoMonetaria;
use App\Services\Correcao\RepositorioIndices;
use Carbon\Carbon;

function corrigeCom(array $indices, ?Carbon $ultimoMes = null): CorrecaoMonetaria
{
    // $indices: ['Y-m' => valor]
    $repo = Mockery::mock(RepositorioIndices::class);
    $repo->shouldReceive('indiceDoMes')->andReturnUsing(
        fn (string $i, Carbon $m) => $indices[$m->format('Y-m')] ?? null
    );
    $repo->shouldReceive('ultimoMesDisponivel')->andReturn($ultimoMes);

    return new CorrecaoMonetaria($repo);
}

it('índice que dobra, dobra o valor', function () {
    $r = corrigeCom(['2021-01' => 100.0, '2022-01' => 200.0])
        ->corrigir(50000, Carbon::parse('2021-01-10'), Carbon::parse('2022-01-20'), 'inpc');

    expect($r['valor_corrigido_cents'])->toBe(100000);
    expect($r['fator'])->toBe(2.0);
    expect($r['defasado'])->toBeFalse();
});

it('mesmo mês: fator 1, valor inalterado', function () {
    $r = corrigeCom(['2021-05' => 123.0])
        ->corrigir(50000, Carbon::parse('2021-05-01'), Carbon::parse('2021-05-28'), 'inpc');

    expect($r['valor_corrigido_cents'])->toBe(50000);
    expect($r['fator'])->toBe(1.0);
});

it('mês-alvo sem índice: usa o último disponível e marca defasado', function () {
    $r = corrigeCom(
        ['2021-01' => 100.0, '2021-06' => 130.0],
        Carbon::parse('2021-06-01'),
    )->corrigir(100000, Carbon::parse('2021-01-15'), Carbon::parse('2021-09-01'), 'inpc');

    // alvo set/2021 não existe → usa jun/2021 (130/100 = 1.3)
    expect($r['valor_corrigido_cents'])->toBe(130000);
    expect($r['defasado'])->toBeTrue();
    expect($r['corrigido_ate'])->toBe('06/2021');
});

it('não tem float-drift em centavos (12.5% de variação)', function () {
    $r = corrigeCom(['2021-01' => 100.0, '2021-02' => 112.5])
        ->corrigir(10001, Carbon::parse('2021-01-01'), Carbon::parse('2021-02-01'), 'inpc');

    // 10001 * 1.125 = 11251.125 -> round -> 11251
    expect($r['valor_corrigido_cents'])->toBe(11251);
});

it('devolve os índices usados, para a memória mostrar de onde saiu o fator', function () {
    $r = corrigeCom(['2021-01' => 100.0, '2022-01' => 200.0])
        ->corrigir(50000, Carbon::parse('2021-01-10'), Carbon::parse('2022-01-20'), 'inpc');

    expect($r['trecho'])->toBe([
        'indice' => 'inpc', 'mes_de' => '2021-01', 'indice_de' => 100.0,
        'mes_ate' => '2022-01', 'indice_ate' => 200.0, 'fator' => 2.0,
    ]);
});

it('defasado: o trecho mostra o mês REALMENTE usado, não o pedido', function () {
    $r = corrigeCom(['2021-01' => 100.0, '2021-06' => 130.0], Carbon::parse('2021-06-01'))
        ->corrigir(100000, Carbon::parse('2021-01-15'), Carbon::parse('2021-09-01'), 'inpc');

    expect($r['trecho']['mes_ate'])->toBe('2021-06')->and($r['trecho']['indice_ate'])->toBe(130.0);
});

it('sem índice utilizável: sem trecho (não inventa rastreio de conta que não houve)', function () {
    $r = corrigeCom([])->corrigir(100000, Carbon::parse('2021-01-15'), Carbon::parse('2021-09-01'), 'inpc');

    expect($r['trecho'])->toBeNull();
});

it('data antes do início da série não corrige calada: devolve aviso', function () {
    // Bug de 2026-09-24: débito de 2010 na fase "TR + poupança" saía com juros ZERO — a série da
    // poupança só começa em 2012 e o fator virava 1 sem ninguém saber.
    $r = corrigeCom(['2022-01' => 200.0])
        ->corrigir(50000, Carbon::parse('2010-06-10'), Carbon::parse('2022-01-20'), 'poupanca');

    expect($r['valor_corrigido_cents'])->toBe(50000)
        ->and($r['aviso'])->toContain('Poupança (BCB)')
        ->toContain('06/2010');
});

it('correção normal não traz aviso', function () {
    $r = corrigeCom(['2021-01' => 100.0, '2022-01' => 200.0])
        ->corrigir(50000, Carbon::parse('2021-01-10'), Carbon::parse('2022-01-20'), 'inpc');

    expect($r['aviso'])->toBeNull();
});
