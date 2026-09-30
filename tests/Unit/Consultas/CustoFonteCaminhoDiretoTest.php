<?php

use App\Support\Consultas\CustoFonte;

/**
 * Custo é o do caminho que RODA hoje. A certidão do STJ tem tabela da revenda (R$ 0,20), mas
 * desde 2026-09-28 sai pela `certidao_stj_direta`, por HTTP, a R$ 0.
 */
beforeEach(function () {
    config()->set('advocacia.custo_provedor.certidao_stj', 0.20);
    config()->set('advocacia.custo_provedor.certidao_stj_direta', null);
});

test('com a direta liberada, o custo é o da direta', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_stj_direta']);

    expect(CustoFonte::de('certidao_stj'))->toBe(0.0);
});

test('com a direta desligada, o custo continua o da revenda', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect(CustoFonte::de('certidao_stj'))->toBe(0.2);
});

test('a direta com captcha medido devolve o custo do captcha', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_stj_direta']);
    config()->set('advocacia.custo_provedor.certidao_stj_direta', 0.015);

    expect(CustoFonte::de('certidao_stj'))->toBe(0.015);
});

test('🔴 CND Federal com o robô comentado continua paga', function () {
    config()->set('advocacia.custo_provedor.cnd_federal', 0.30);
    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect(CustoFonte::de('cnd_federal'))->toBe(0.3);
});
