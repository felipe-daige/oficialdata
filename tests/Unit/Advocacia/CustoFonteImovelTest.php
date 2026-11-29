<?php

use App\Support\Consultas\CustoFonte;

/**
 * A certidão do imóvel não tem provedor pago: o custo nosso é o captcha (2Captcha em SP, CapSolver
 * em BH e no Tributos Web), até ~R$ 0,04 por emissão (BH, dois tokens), medido em 27 e 28/11/2026. Sem a linha em
 * `advocacia.custo_proprio`, o ledger leria margem de 100% numa fonte que gasta.
 */
it('certidão do imóvel tem custo próprio de captcha', function () {
    expect(CustoFonte::de('cnd_imovel_municipal'))->toBe(0.04);
});

/**
 * Entra na cota do plano (Felipe, 29/11/2026: "se seguir aquela regra de custar até uns 20 centavos
 * pode ser sim dentro do plano"). O custo de R$ 0,04 cabe na `planos.reserva_ordinaria` (R$ 0,05).
 */
it('certidão do imóvel é ordinária: gasta cota do plano', function () {
    expect(\App\Support\Planos\EscadaPlanos::ordinaria('cnd_imovel_municipal'))->toBeTrue();
});
