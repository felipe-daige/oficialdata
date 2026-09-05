<?php

use App\Services\Consultas\Fontes\Advocacia\TjmsPedidoFonte;

/**
 * Regressão de 2026-07-31: a `TjmsPedidoFonte` **ignorava o gate**. `FonteCertidaoInfoSimples` não
 * chama `validadaParaPublico()`, então bastava o token do provedor para o TJMS aparecer vendável,
 * mesmo estando FORA de `advocacia.fontes_publicas_liberadas`.
 *
 * Descoberto ao desligar as certidões de 2 etapas a pedido do dono: TJRJ, TJSP e TJSC saíram do
 * catálogo e o TJMS FICOU. Fonte de 2 etapas fora do gate é pior que fonte comum — ela cobra na
 * etapa 1 e só falha dias depois, quando o dinheiro já saiu.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.email_solicitante', 'contato@oficialdata.com.br');
});

test('fora do gate a fonte NÃO fica pronta, mesmo com provedor ativo e token válido', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cadastro_pf']);

    expect((new TjmsPedidoFonte)->pronta())->toBeFalse();
});

test('dentro do gate a fonte fica pronta', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjms']);

    expect((new TjmsPedidoFonte)->pronta())->toBeTrue();
});

test('gate vazio não libera nada', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect((new TjmsPedidoFonte)->pronta())->toBeFalse();
});
