<?php

use App\Support\Admin\EscalaGrafico;

it('arredonda o teto para passos legíveis', function () {
    expect(EscalaGrafico::para(555.98))->toBe(['teto' => 600.0, 'ticks' => [0.0, 200.0, 400.0, 600.0]])
        ->and(EscalaGrafico::para(1100))->toBe(['teto' => 1500.0, 'ticks' => [0.0, 500.0, 1000.0, 1500.0]]);
});

it('usa passo inteiro para contagens pequenas', function () {
    expect(EscalaGrafico::para(3, inteiro: true))->toBe(['teto' => 3.0, 'ticks' => [0.0, 1.0, 2.0, 3.0]])
        ->and(EscalaGrafico::para(16, inteiro: true))->toBe(['teto' => 20.0, 'ticks' => [0.0, 5.0, 10.0, 15.0, 20.0]])
        ->and(EscalaGrafico::para(1, inteiro: true))->toBe(['teto' => 1.0, 'ticks' => [0.0, 1.0]]);
});

it('série vazia ainda desenha um eixo', function () {
    expect(EscalaGrafico::para(0, inteiro: true))->toBe(['teto' => 1.0, 'ticks' => [0.0, 1.0]])
        ->and(EscalaGrafico::para(0)['teto'])->toBeGreaterThan(0);
});
