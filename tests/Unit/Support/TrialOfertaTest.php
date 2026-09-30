<?php

use App\Support\TrialOferta;

/** Desde 2026-09-30 a oferta pública é o bônus de qualificação: "até" o teto, sem Corporativo. */
it('monta a oferta a partir do config, nunca de número escrito à mão', function () {
    config(['bonus_qualificacao.valor_formulario' => 10.0, 'bonus_qualificacao.teto_atendimento' => 40.0, 'bonus_qualificacao.validade_dias' => 30]);

    expect(TrialOferta::maximo())->toBe(50.0)
        ->and(TrialOferta::valorEPrazo())->toBe("até R$\u{A0}50,00 de saldo grátis por 30 dias");
});

it('acompanha uma mudança de config sem tocar em blade', function () {
    config(['bonus_qualificacao.valor_formulario' => 5.0, 'bonus_qualificacao.teto_atendimento' => 20.0, 'bonus_qualificacao.validade_dias' => 15]);

    expect(TrialOferta::valorEPrazo())->toBe("até R$\u{A0}25,00 de saldo grátis por 15 dias");
});

it('não promete Corporativo nem saldo no cadastro', function () {
    config(['bonus_qualificacao.valor_formulario' => 10.0, 'bonus_qualificacao.teto_atendimento' => 40.0, 'bonus_qualificacao.validade_dias' => 30]);

    expect(TrialOferta::comCondicao())
        ->toBe("conta grátis e até R$\u{A0}50,00 de saldo grátis por 30 dias para testar em casos reais")
        ->not->toContain('Corporativo');
});
