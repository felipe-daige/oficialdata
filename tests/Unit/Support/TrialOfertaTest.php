<?php

use App\Support\TrialOferta;

/** Trial Corporativo e saldo entram no cadastro; confirmar e-mail não renova o benefício. */
it('monta a oferta a partir do config, nunca de número escrito à mão', function () {
    config(['trial.saldo_reais' => 20.0, 'trial.validade_dias' => 30]);

    expect(TrialOferta::valorEPrazo())->toBe("R$\u{A0}20,00 de saldo grátis por 30 dias");
});

it('acompanha uma mudança de config sem tocar em blade', function () {
    config(['trial.saldo_reais' => 50.0, 'trial.validade_dias' => 15]);

    expect(TrialOferta::valorEPrazo())->toBe("R$\u{A0}50,00 de saldo grátis por 15 dias");
});

it('anuncia benefícios do Corporativo desde o cadastro', function () {
    config(['trial.saldo_reais' => 20.0, 'trial.validade_dias' => 30]);

    expect(TrialOferta::comCondicao())
        ->toBe("R$\u{A0}20,00 de saldo grátis por 30 dias, com os benefícios do Corporativo desde o cadastro");
});
