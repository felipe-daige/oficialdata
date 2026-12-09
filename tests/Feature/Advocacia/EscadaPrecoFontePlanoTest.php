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
 * `CatalogoFontesAvulsas::precoDe()`. Para o resto, `margem_avulsa` decide: desconto percentual
 * sobre o Gratuito (Essencial −20% · Pro −35% · Escritório −50%, piso no custo, desde 2026-10-05)
 * ou custo + 5% (Comercial, `pct`).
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
 *
 * 🔴 Cota diária (08/12/2026): o desconto percentual por plano SAIU da consulta. Fonte fora da cota
 * diária (revenda, captcha caro, fonte de terceiro) sai pelo preço do Gratuito em todo plano, nunca
 * abaixo do custo; o desconto do plano ficou só nos relatórios. Os datasets abaixo registram isso.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    (new SubscriptionPlanSeeder)->run();
});

dataset('escada de preco por fonte', [
    // `crf_fgts` é certidão de revenda: o Gratuito paga R$ 4,90 (categoria, 2026-10-06). Até
    // 08/12/2026 os planos levavam 15/30/50/80% de desconto (4,17 / 3,43 / 2,45 / 0,98); com a cota
    // diária, revenda sai pelo preço do Gratuito em todo plano.
    'Gratuito' => ['free', 4.90],
    'Essencial' => ['essencial', 4.90],
    'Pro' => ['profissional', 4.90],
    'Escritório' => ['escritorio', 4.90],
    'Comercial' => ['corporativo', 4.90],
]);

test('fonte de revenda sai pelo preço do Gratuito em todo plano', function (string $codigo, float $esperado) {
    $user = usuarioNoPlano($codigo);

    expect(app(CatalogoFontesAvulsas::class)->precoDe('crf_fgts', [], $user->id))->toBe($esperado);
})->with('escada de preco por fonte');

test('🔴 Comercial paga a revenda pelo preço do Gratuito, sem os 80% de antes (08/12/2026)', function () {
    $user = usuarioNoPlano('corporativo');
    $c = app(CatalogoFontesAvulsas::class);

    expect($c->precoDe('crf_fgts', [], $user->id))->toBe(4.90)
        // Protestos com datas (Sollos, custo R$ 1,80): era R$ 2,16 (80% com piso no custo).
        ->and($c->precoDe('protestos', [], $user->id))->toBe(9.90);
});

test('fontes da Sollos (revenda) saem pelo preço do Gratuito em todo plano', function () {
    $c = app(CatalogoFontesAvulsas::class);

    expect($c->precoDe('protestos'))->toBe(9.90)
        ->and($c->precoDe('protestos', [], usuarioNoPlano('essencial')->id))->toBe(9.90)
        ->and($c->precoDe('protestos', [], usuarioNoPlano('profissional')->id))->toBe(9.90)
        ->and($c->precoDe('protestos', [], usuarioNoPlano('escritorio')->id))->toBe(9.90)
        ->and($c->precificar(['protestos'], usuarioNoPlano('escritorio')->id)['total'])->toBe(9.90);
});

test('🔴 fonte cara sai da cota e paga o preço do Gratuito, acima do custo (D20)', function () {
    // Com custo hipotético de R$ 3,00 a certidão passa do teto da cota e vira consulta à parte:
    // R$ 4,90 do Gratuito em todo plano, acima do custo. Até 08/12/2026 o Escritório pagava o piso
    // de custo + 20% (R$ 3,60) e o Essencial R$ 4,17.
    config()->set('advocacia.custo_provedor.certidao_tjsc', 3.00);
    $escritorio = usuarioNoPlano('escritorio');
    $essencial = usuarioNoPlano('essencial');

    expect(CustoFonte::de('certidao_tjsc'))->toBe(3.0)
        ->and(app(CatalogoFontesAvulsas::class)->precoDe('certidao_tjsc', [], $escritorio->id))->toBe(4.90)
        ->and(app(CatalogoFontesAvulsas::class)->precoDe('certidao_tjsc', [], $essencial->id))->toBe(4.90);
});

dataset('pje tjba por plano', [
    // Categoria processos: R$ 3,90 no Gratuito. Captcha caro (até 40, R$ 1,60) deixa a fonte fora da
    // cota diária, então todo plano paga o preço do Gratuito (08/12/2026; antes 3,32/2,73/1,95/1,92).
    'Gratuito' => ['free', 3.90],
    'Essencial' => ['essencial', 3.90],
    'Pro' => ['profissional', 3.90],
    'Escritório' => ['escritorio', 3.90],
    'Comercial' => ['corporativo', 3.90],
]);

test('PJe TJBA sai pela categoria processos e a cobrança não desconta de novo', function (string $codigo, float $esperado) {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjba_pje_primeiro_grau']);
    $user = usuarioNoPlano($codigo);
    $catalogo = app(CatalogoFontesAvulsas::class);

    expect($catalogo->precoDe('tjba_pje_primeiro_grau', [], $user->id))->toBe($esperado)
        ->and($catalogo->precificar(['tjba_pje_primeiro_grau'], $user->id)['total'])->toBe($esperado);
})->with('pje tjba por plano');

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

    // Sem custo, sem piso de custo: o preço do Gratuito (certidão), nunca zero.
    expect(app(CatalogoFontesAvulsas::class)->precoDe('crf_fgts', [], $user->id))->toBe(4.90);
});

test('🔴 em toda fonte e plano pago a cobrança é o preço da vitrine (sem desconto duplo)', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);
    $divergentes = [];
    foreach (['essencial', 'profissional', 'escritorio', 'corporativo'] as $codigo) {
        $user = usuarioNoPlano($codigo);
        foreach (array_unique(array_merge(array_keys((array) config('advocacia.precos', [])), array_keys((array) config('advocacia.custo_provedor', [])))) as $chave) {
            $fonte = $catalogo->fonteDe($chave);
            if ($fonte === null || $fonte instanceof \App\Services\Consultas\Contracts\FontePrecoDinamico) {
                continue;
            }
            $conferidas = ($conferidas ?? 0) + 1;
            $vitrine = $catalogo->precoDe($chave, [], $user->id);
            $cobrado = $catalogo->precificar([$chave], $user->id)['total'];
            if (abs($vitrine - $cobrado) > 0.001) {
                $divergentes[] = "{$codigo}:{$chave} vitrine={$vitrine} cobrado={$cobrado}";
            }
        }
    }

    expect($conferidas)->toBeGreaterThan(100)->and($divergentes)->toBe([]);
});

test('Gratuito paga o preço da categoria; preço próprio maior e fonte grátis são preservados', function () {
    $c = app(CatalogoFontesAvulsas::class);

    expect($c->categoriaDePreco('crf_fgts'))->toBe('certidoes')
        ->and($c->categoriaDePreco('tjsp_esaj_primeiro_grau'))->toBe('processos')
        ->and($c->categoriaDePreco('investigativa_cpf'))->toBe('investigacao')
        ->and($c->precoDe('crf_fgts'))->toBe(4.90)
        ->and($c->precoDe('tjsp_esaj_primeiro_grau'))->toBe(3.90)
        ->and($c->precoDe('protestos'))->toBe(9.90)
        ->and($c->precoDe('cadastro'))->toBe(0.0)
        ->and($c->precoDe('crf_fgts', [], usuarioNoPlano('free')->id))->toBe(4.90);
});
