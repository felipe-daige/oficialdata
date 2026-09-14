<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Support\Consultas\CustoFonte;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Piso no custo (D20) — nenhum tier vende fonte abaixo do que ela nos custa.
 *
 * 🔴 Não é dívida da escada nova: é bug vivo. `certidao_tjsc` custa R$ 0,66 de ciclo
 * (`advocacia.custo_provedor_ciclo`) e o plano `corporativo` cobra R$ 0,60 — prejuízo de R$ 0,06
 * por consulta, em produção, antes de qualquer mudança desta spec.
 *
 * O piso é regra e não lista de exceção de propósito: lista esquece, e fonte cara nova nasceria
 * vendendo no prejuízo de novo. Mesmo raciocínio de `AcordoComercial::regra()`, que degrada
 * cortesia para repasse sem enumerar cartório.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    (new SubscriptionPlanSeeder)->run();
});

test('🔴 certidao_tjsc nao sai abaixo do custo no Escritorio (corporativo)', function () {
    $user = usuarioNoPlano('corporativo');

    $custo = CustoFonte::de('certidao_tjsc');
    $preco = app(CatalogoFontesAvulsas::class)->precoDe('certidao_tjsc', [], $user->id);

    expect($custo)->toBe(0.66)
        ->and($preco)->toBe(0.66);
});

test('certidao_tjsc nao sai abaixo do custo no Equipe (escritorio)', function () {
    $user = usuarioNoPlano('escritorio');

    // O tier cobraria R$ 0,80 de preço fixo; o custo é R$ 0,66, o tier vence.
    expect(app(CatalogoFontesAvulsas::class)->precoDe('certidao_tjsc', [], $user->id))->toBe(0.80);
});

test('fonte simples continua no preco do tier, o piso nao encarece nada', function () {
    $user = usuarioNoPlano('corporativo');

    // `crf_fgts` custa R$ 0,26 — abaixo do preço do tier, então o piso não morde.
    expect(CustoFonte::de('crf_fgts'))->toBeLessThan(0.60)
        ->and(app(CatalogoFontesAvulsas::class)->precoDe('crf_fgts', [], $user->id))->toBe(0.60);
});

test('fonte com custo desconhecido cai no preco do tier, nunca em zero', function () {
    $user = usuarioNoPlano('corporativo');

    // Uma fonte sem linha em nenhuma das três tabelas de custo devolve `null` em `CustoFonte`.
    // O piso tem de tratar `null` como "sem piso", não como zero.
    config()->set('advocacia.custo_provedor.crf_fgts', null);
    config()->set('advocacia.custo_provedor_ciclo.crf_fgts', null);
    config()->set('advocacia.custo_provedor_tabela.crf_fgts', null);

    expect(app(CatalogoFontesAvulsas::class)->precoDe('crf_fgts', [], $user->id))->toBe(0.60);
});
