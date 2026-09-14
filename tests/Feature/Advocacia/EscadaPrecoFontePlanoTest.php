<?php

use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Support\Consultas\CustoFonte;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * A escada real de preço por fonte (D21) e o piso no custo (D20).
 *
 * 🔴 Contexto que o código sozinho não conta: até 2026-09-14 esta escada estava DORMENTE.
 * `AcordoComercial::piso()` força `max(1.0, valor)` em toda fonte que não seja gratuidade pública,
 * e isso sobrepunha a capability em todo plano abaixo do topo — Equipe e Escritório pagavam
 * R$ 1,00 apesar de declararem 0,80 e 0,60. Medido no container de teste, não estimado.
 *
 * O piso de R$ 1,00 continua existindo, mas onde ele protege receita de verdade: na conta que não
 * paga mensalidade (Gratuito e trial). Quem não assina não recebe o que a assinatura paga.
 *
 * ⚠️ `codigo` não é o nome exibido: `escritorio` = "Equipe", `corporativo` = "Escritório",
 * `enterprise` = "Corporativo".
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    (new SubscriptionPlanSeeder)->run();
});

dataset('escada de preco por fonte', [
    'Gratuito paga o piso' => ['free', 1.00],
    'Essencial' => ['essencial', 0.80],
    'Pro' => ['profissional', 0.60],
    'Equipe' => ['escritorio', 0.40],
]);

test('fonte simples sai pelo preco do tier', function (string $codigo, float $esperado) {
    $user = usuarioNoPlano($codigo);

    // `crf_fgts` custa R$ 0,26 — abaixo de todo preço da escada, então o piso no custo não morde.
    expect(app(CatalogoFontesAvulsas::class)->precoDe('crf_fgts', [], $user->id))->toBe($esperado);
})->with('escada de preco por fonte');

test('🔴 Escritorio paga AO CUSTO, nao preco de tabela', function () {
    $user = usuarioNoPlano('corporativo');

    expect(app(CatalogoFontesAvulsas::class)->precoDe('crf_fgts', [], $user->id))
        ->toBe(CustoFonte::de('crf_fgts'));
});

test('🔴 nenhum tier vende abaixo do custo (D20)', function () {
    // `certidao_tjsc` custa R$ 0,66 de ciclo. No Equipe (R$ 0,40) seria −R$ 0,26 por consulta.
    //
    // 🔴 Correção sobre o brief (task-1-brief.md): o teste original usava `profissional`/`$pro`
    // (R$ 0,60 na escada nova) para provar "o piso não morde" — mas R$ 0,60 < R$ 0,66, então o
    // piso MORDE em Pro também (mesmo comportamento do Equipe). Quem excede o custo de R$ 0,66 na
    // escada nova é o Essencial (R$ 0,80), então é ele quem prova o outro lado da asserção. Achado
    // rodando o teste verbatim do brief — ver task-1-report.md.
    $equipe = usuarioNoPlano('escritorio');
    $essencial = usuarioNoPlano('essencial');

    expect(CustoFonte::de('certidao_tjsc'))->toBe(0.66)
        ->and(app(CatalogoFontesAvulsas::class)->precoDe('certidao_tjsc', [], $equipe->id))->toBe(0.66)
        // No Essencial o preço do tier (R$ 0,80) é maior que o custo: o piso não morde.
        ->and(app(CatalogoFontesAvulsas::class)->precoDe('certidao_tjsc', [], $essencial->id))->toBe(0.80);
});

test('🔴 trial (sem assinatura) mantem o piso de R$ 1,00', function () {
    // O trial resolve `enterprise` como benefício, mas não cria assinatura — e quem não assina não
    // recebe o que a assinatura paga. Foi a decisão de 2026-09-10, e ela continua valendo aqui.
    $user = User::factory()->create();

    expect(app(CatalogoFontesAvulsas::class)->precoDe('crf_fgts', [], $user->id))
        ->toBeGreaterThanOrEqual(1.0);
});

test('sem usuario conhecido o piso continua valendo (vitrine deslogada)', function () {
    expect(app(CatalogoFontesAvulsas::class)->precoDe('crf_fgts'))->toBeGreaterThanOrEqual(1.0);
});

test('fonte com custo desconhecido cai no preco do tier, nunca em zero', function () {
    $user = usuarioNoPlano('escritorio');

    config()->set('advocacia.custo_provedor.crf_fgts', null);
    config()->set('advocacia.custo_provedor_ciclo.crf_fgts', null);
    config()->set('advocacia.custo_provedor_tabela.crf_fgts', null);

    expect(app(CatalogoFontesAvulsas::class)->precoDe('crf_fgts', [], $user->id))->toBe(0.40);
});
