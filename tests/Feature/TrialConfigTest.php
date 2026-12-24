<?php

// Trial vigente desde 09/12/2026: sem saldo, 3 dias do Escritório (eram 7 até 16/12/2026), só por aprovação manual.
it('trial sem saldo, 3 dias, aprovação manual e 15 grátis por dia', function () {
    expect(config('trial.saldo_reais'))->toBe(0.0)
        ->and(config('trial.validade_dias'))->toBe(3)
        ->and(config('trial.aprovacao_manual'))->toBeTrue()
        ->and(config('trial.plano_manual_codigo'))->toBe('escritorio')
        ->and(config('trial.limite_gratuitas_dia'))->toBe(15)
        ->and(config('trial.limite_consultas_gratuito'))->toBeNull();
});
