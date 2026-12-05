<?php

// Trial vigente desde 13/10/2026: sem saldo, 7 dias do Comercial, só por aprovação manual.
it('trial sem saldo, 7 dias, aprovação manual e cap gratuito 5', function () {
    expect(config('trial.saldo_reais'))->toBe(0.0)
        ->and(config('trial.validade_dias'))->toBe(7)
        ->and(config('trial.aprovacao_manual'))->toBeTrue()
        ->and(config('trial.plano_manual_codigo'))->toBe('corporativo')
        ->and(config('trial.limite_consultas_gratuito'))->toBe(5);
});
