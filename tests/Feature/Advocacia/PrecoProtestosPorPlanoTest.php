<?php

use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use Database\Seeders\SubscriptionPlanSeeder;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Escada de preço por tier (`advocacia.precos_por_plano`), decidida em 2026-08-27 sobre um custo de
 * tabela de R$ 3,50 e reescalada em 2026-10-07 com a troca para a Sollos (custo R$ 1,80, cheio R$ 4,90). `protestos` está em `preco_plano_excecoes` para escapar do piso de R$ 0,40 do
 * `preco_avulsa_infosimples` — sem esta escada, escaparia junto do benefício de assinatura.
 *
 * 🔴 O mapa é chaveado pelo `codigo` do plano, e ele DIVERGE do nome exibido: `enterprise` é o
 * "Corporativo", `corporativo` é o "Escritório", `escritorio` é o "Equipe". Estes casos amarram a
 * correspondência — trocar dois códigos no config faria o tier mais caro pagar mais que o barato.
 */
test('protestos: cada tier paga o seu, e quem não está na escada paga o cheio', function (string $codigo, float $esperado) {
    (new SubscriptionPlanSeeder)->run();

    $user = User::factory()->create();
    AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => SubscriptionPlan::where('codigo', $codigo)->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    expect(app(CatalogoFontesAvulsas::class)->precoDe('protestos', [], $user->id))
        ->toBe($esperado);
})->with([
    // 🔴 R$ 4,00 é o DEGRAU da escada, não o custo — e a volta ao degrau é decisão de 2026-09-14
    // (D7/D21): "ao custo" alcança a InfoSimples, não a Direct Data. Ela tem custo próprio e mais
    // alto, com escada DEDICADA desenhada sobre ele; capturá-la no repasse vendia por menos do que
    // a escada cobraria (R$ 4,50 → R$ 3,50 no Escritório, −R$ 1,00 de margem). O piso no custo
    // (também 2026-09-14) garante que nenhum degrau caia abaixo dos R$ 3,50 que ela custa.
    'Corporativo (código enterprise) paga o DEGRAU dele' => ['enterprise', 3.00],
    'Escritório (código corporativo)' => ['corporativo', 3.50],
    'Equipe (código escritorio)' => ['escritorio', 4.00],
    'Pro paga o cheio' => ['profissional', 4.90],
    'Essencial paga o cheio' => ['essencial', 4.90],
]);

test('protestos: sem comprador conhecido a vitrine mostra o preço CHEIO, nunca o do tier mais barato', function () {
    // A vitrine pública e a estimativa do admin chamam sem `$userId`. Cair no melhor preço ali
    // anunciaria R$ 4,00 para quem vai pagar R$ 5,90.
    expect(app(CatalogoFontesAvulsas::class)->precoDe('protestos'))->toBe(4.90);
});

/**
 * 🔴 REGRESSÃO do defeito achado em produção em 2026-08-27, minutos depois do go-live.
 *
 * A escada por tier é UM mecanismo; o `desconto_pct` do plano é OUTRO. Enquanto a escada não
 * desligou o percentual, os dois se somaram: a vitrine anunciava R$ 4,43 (5,90 × 0,75, o desconto
 * do Corporativo sobre o preço CHEIO, porque o card nem consultava a escada) e a cobrança teria
 * praticado R$ 3,00 (4,00 × 0,75) — abaixo do piso decidido, sobre um repasse de R$ 3,50. Ou seja:
 * a tela mentia o preço E a margem virava prejuízo.
 *
 * O preço do tier JÁ É o benefício da assinatura. Descontar de novo conta duas vezes.
 */
test('protestos: a escada é o preço final — desconto do plano não incide por cima', function (string $codigo, float $esperado) {
    (new SubscriptionPlanSeeder)->run();

    $user = User::factory()->create();
    AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => SubscriptionPlan::where('codigo', $codigo)->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    $catalogo = app(CatalogoFontesAvulsas::class);
    $preco = $catalogo->precificar(['protestos'], $user->id);

    // O que a COBRANÇA pratica.
    expect($preco['precos']['protestos'])->toBe($esperado)
        ->and($preco['total'])->toBe($esperado);

    // …e o que a VITRINE anuncia, que tem de ser o mesmo número. Eram caminhos diferentes, e foi
    // por isso que um ficou certo e o outro errado.
    $card = collect($catalogo->grupos('PJ', $user->id)['passivo']['fontes'])->firstWhere('chave', 'protestos');
    expect($card['preco'])->toBe($esperado)
        ->and($card['preco_cheio'])->toBe(4.90);
})->with([
    // Corporativo tem desconto_pct de 25% — é o tier onde a soma indevida aparecia. Desde
    // 2026-09-14 (D7/D21) a Direct Data fica fora do preço ao custo e volta ao degrau dela
    // (R$ 4,00, acima do custo de R$ 3,50). O que a linha guarda é o mesmo de sempre: 25% sobre
    // esse número seria R$ 3,00, abaixo do custo, e nem a cobrança nem a vitrine podem chegar lá.
    'Corporativo paga o degrau, não degrau menos 25%' => ['enterprise', 3.00],
    'Escritório' => ['corporativo', 3.50],
    'Equipe' => ['escritorio', 4.00],
    // Tier fora da escada paga o CHEIO, sem percentual: foi a decisão ("R$ 5,90 para os demais").
    'Pro paga cheio, sem percentual' => ['profissional', 4.90],
]);
