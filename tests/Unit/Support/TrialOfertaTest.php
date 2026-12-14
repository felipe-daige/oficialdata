<?php

use App\Support\TrialOferta;

/**
 * Desde 13/10/2026 a oferta pública é o PEDIDO de trial do Comercial, aprovado à mão, sem saldo
 * (config/trial.php). O texto sai do config, nunca de número escrito à mão.
 */
it('oferece o trial do plano, sem saldo, sujeito à aprovação', function () {
    expect(TrialOferta::maximo())->toBe(0.0)
        ->and(TrialOferta::valorEPrazo())->toBe('trial do plano '.TrialOferta::plano().' de 7 dias, sujeito à aprovação do administrador');
});

it('acompanha uma mudança de config sem tocar em blade', function () {
    config(['trial.validade_dias' => 15]);

    expect(TrialOferta::valorEPrazo())->toContain(' de 15 dias,');
});

it('não promete Corporativo nem saldo no cadastro', function () {
    expect(TrialOferta::comCondicao())
        ->toBe('conta grátis e solicite o '.TrialOferta::valorEPrazo())
        ->not->toContain('Corporativo')
        ->not->toContain('R$');
});
