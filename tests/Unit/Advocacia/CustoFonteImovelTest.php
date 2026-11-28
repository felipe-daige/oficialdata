<?php

use App\Support\Consultas\CustoFonte;

/**
 * A certidão do imóvel não tem provedor pago: o custo nosso é o captcha (2Captcha em SP, CapSolver
 * em BH e no Tributos Web), ~R$ 0,02 por emissão medido em 27/11/2026. Sem a linha em
 * `advocacia.custo_proprio`, o ledger leria margem de 100% numa fonte que gasta.
 */
it('certidão do imóvel tem custo próprio de captcha', function () {
    expect(CustoFonte::de('cnd_imovel_municipal'))->toBe(0.02);
});
