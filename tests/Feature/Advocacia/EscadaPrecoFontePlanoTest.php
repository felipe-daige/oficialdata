<?php

use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Support\Consultas\CustoFonte;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * A escada real de preço por fonte (D21) e o piso no custo (D20) — sucedida pela escada 2026-10
 * (task-1 de `planos-no-ar`), que troca o preço FIXO por tier por CUSTO + MARGEM (`margem_avulsa`)
 * para toda fonte com custo conhecido na InfoSimples.
 *
 * 🔴 Contexto que o código sozinho não conta: até 2026-09-14 a escada fixa (0,80/0,60/0,40) estava
 * DORMENTE — `AcordoComercial::piso()` sobrepunha com R$ 1,00. Com a escada 2026-10, o preço fixo
 * por tier (`preco_avulsa_infosimples`) vira FALLBACK: só decide quando o custo é desconhecido, a
 * fonte é inclusa no plano, a fonte é grátis na tabela, ou o canal é a API — ver
 * `CatalogoFontesAvulsas::precoDe()`. Para o resto, `margem_avulsa` decide: custo + fixo
 * (Essencial R$0,30 · Pro R$0,20 · Escritório R$0,10) ou custo + 5% (Comercial, `pct`).
 *
 * 🔴 Efeito colateral medido: `corporativo` (Comercial) tinha "ao custo" puro (0% de margem) via
 * `advocacia.planos_ao_custo` + `AcordoComercial::corporativoAssinado()` — mas esse check olha o
 * `codigo` LITERAL `enterprise`, nunca `corporativo` (nome histórico trocado, código intacto). Já
 * antes da escada 2026-10 o `corporativo` só chegava no "ao custo" por QUEDA no fallback de
 * `precoBaseDe()` (nenhum acordo resolvido antes). Agora `regraComercial()` resolve `margem_avulsa`
 * ANTES de cair nesse fallback, então o Comercial deixou de ser "ao custo" para fontes avulsas
 * comuns e passou a ser "custo + 5%" — exatamente o que a spec local
 * (`docs/comercial/precos-planos/escada-2026-10.md` §2, linha "Consulta além da cota") pede.
 * Repasse de cartório (`FontePrecoDinamico`) é outro eixo (`margem_onr_pct`) e não entra aqui.
 *
 * O piso de R$ 1,00 continua existindo, mas onde ele protege receita de verdade: na conta que não
 * paga mensalidade (Gratuito e trial). Quem não assina não recebe o que a assinatura paga.
 *
 * ⚠️ `codigo` não é o nome exibido: só `profissional` (Pro) e `corporativo` (Comercial) divergem
 * agora — `essencial` e `escritorio` exibem o próprio `codigo` como nome.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    (new SubscriptionPlanSeeder)->run();
});

dataset('escada de preco por fonte', [
    // `crf_fgts` custa R$ 0,26: Gratuito paga o piso de tabela; os três pagos pagam
    // custo + margem fixa da escada 2026-10 (0,30 / 0,20 / 0,10).
    'Gratuito paga o piso' => ['free', 1.00],
    'Essencial' => ['essencial', 0.56],
    'Pro' => ['profissional', 0.46],
    'Escritório' => ['escritorio', 0.36],
]);

test('fonte simples sai pelo custo + margem do tier (escada 2026-10)', function (string $codigo, float $esperado) {
    $user = usuarioNoPlano($codigo);

    expect(app(CatalogoFontesAvulsas::class)->precoDe('crf_fgts', [], $user->id))->toBe($esperado);
})->with('escada de preco por fonte');

test('🔴 Comercial paga custo + 5% (pct), nao mais ao custo puro', function () {
    // Escada 2026-10: o Comercial deixou de ser "ao custo" (0%) para fonte avulsa comum — ver
    // docblock do topo. `round(0.26 * 1.05, 2)` = 0,27.
    $user = usuarioNoPlano('corporativo');

    expect(app(CatalogoFontesAvulsas::class)->precoDe('crf_fgts', [], $user->id))
        ->toBe(round(CustoFonte::de('crf_fgts') * 1.05, 2))
        ->not->toBe(CustoFonte::de('crf_fgts'));
});

test('🔴 custo + margem nunca fica abaixo do custo (D20, escada 2026-10)', function () {
    // `certidao_tjsc` custa R$ 0,66. Na mecânica ANTIGA (preço fixo por tier) o Escritório
    // (R$ 0,40) venderia abaixo do custo e o piso D20 precisava corrigir. Na escada 2026-10 o
    // preço é SEMPRE custo + margem (margem nunca negativa), então o piso nunca mais "morde" pra
    // quem tem `margem_avulsa` — o invariante continua verdadeiro, só que por CONSTRUÇÃO, não por
    // correção.
    $escritorio = usuarioNoPlano('escritorio');
    $essencial = usuarioNoPlano('essencial');

    expect(CustoFonte::de('certidao_tjsc'))->toBe(0.66)
        ->and(app(CatalogoFontesAvulsas::class)->precoDe('certidao_tjsc', [], $escritorio->id))->toBe(0.76) // 0,66 + 0,10
        ->and(app(CatalogoFontesAvulsas::class)->precoDe('certidao_tjsc', [], $essencial->id))->toBe(0.96); // 0,66 + 0,30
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
