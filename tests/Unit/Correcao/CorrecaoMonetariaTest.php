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
