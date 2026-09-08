<?php

use App\Support\TrialOferta;

/**
 * Fonte única da frase do trial nas páginas públicas.
 *
 * O fragmento "R$ 20,00 de saldo grátis por 30 dias" estava escrito à mão em 5 blades. Desde
 * 2026-09-08 o saldo só entra depois de confirmar o e-mail, e a promessa precisava dizer isso —
 * corrigir em 5 lugares é como o número acaba divergindo entre uma landing e outra.
 */
it('monta a oferta a partir do config, nunca de número escrito à mão', function () {
    config(['trial.saldo_reais' => 20.0, 'trial.validade_dias' => 30]);

    expect(TrialOferta::valorEPrazo())->toBe("R$\u{A0}20,00 de saldo grátis por 30 dias");
});

it('acompanha uma mudança de config sem tocar em blade', function () {
    config(['trial.saldo_reais' => 50.0, 'trial.validade_dias' => 15]);

    expect(TrialOferta::valorEPrazo())->toBe("R$\u{A0}50,00 de saldo grátis por 15 dias");
});

it('diz que o saldo depende de confirmar o e-mail', function () {
    config(['trial.saldo_reais' => 20.0, 'trial.validade_dias' => 30]);

    expect(TrialOferta::comCondicao())
        ->toBe("R$\u{A0}20,00 de saldo grátis por 30 dias, liberados ao confirmar seu e-mail");
});
