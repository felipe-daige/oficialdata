<?php

use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use Database\Seeders\SubscriptionPlanSeeder;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Protestos nacionais com datas (Sollos, custo R$ 1,80) a R$ 9,90 no Gratuito desde 2026-10-08
 * (mercado R$ 11,90–29,90). A escada FIXA por tier (`precos_por_plano`, 2026-08-27) foi trocada
 * pela regra única do catálogo: desconto percentual 20 / 40 / 60 / 80% sobre o Gratuito, com piso
 * de custo + 20% (`advocacia.margem_minima_pct`) — o que mantém o tier mais caro acima do custo.
 *
 * ⚠️ `codigo` não é o nome exibido: `profissional` é o Pro, `corporativo` é o Comercial.
 */
function assinarProtestos(string $codigo): User
{
    (new SubscriptionPlanSeeder)->run();
    $user = User::factory()->create();
    AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => SubscriptionPlan::where('codigo', $codigo)->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    return $user;
}

// Escada de desconto vigente (`planos.escada.*.desconto`, decisão de 14/10/2026): 15/30/50/80.
// Antes era 20/40/60/80, e é daí que vinham os números antigos deste dataset.
dataset('protestos por plano', [
    'Essencial −15%' => ['essencial', 8.42],
    'Pro −30%' => ['profissional', 6.93],
    'Escritório −50%' => ['escritorio', 4.95],
    // 80% daria R$ 1,98, abaixo do piso de custo + 20% (R$ 2,16).
    'Comercial para no piso' => ['corporativo', 2.16],
]);

test('protestos: cada plano paga o desconto dele, nunca abaixo de custo + 20%', function (string $codigo, float $esperado) {
    $user = assinarProtestos($codigo);

    expect(app(CatalogoFontesAvulsas::class)->precoDe('protestos', [], $user->id))->toBe($esperado);
})->with('protestos por plano');

test('protestos: sem comprador conhecido a vitrine mostra o preço CHEIO, nunca o de um plano', function () {
    expect(app(CatalogoFontesAvulsas::class)->precoDe('protestos'))->toBe(9.90);
});

/**
 * 🔴 REGRESSÃO do defeito de 2026-08-27: vitrine e cobrança em caminhos diferentes somavam dois
 * descontos. O preço do plano já É o benefício da assinatura — descontar de novo conta duas vezes.
 */
test('protestos: o preço do plano é final — cobrança e vitrine mostram o mesmo número', function (string $codigo, float $esperado) {
    $user = assinarProtestos($codigo);
    $catalogo = app(CatalogoFontesAvulsas::class);
    $preco = $catalogo->precificar(['protestos'], $user->id);

    expect($preco['precos']['protestos'])->toBe($esperado)
        ->and($preco['total'])->toBe($esperado);

    $card = collect($catalogo->grupos('PJ', $user->id)['passivo']['fontes'])->firstWhere('chave', 'protestos');
    expect($card['preco'])->toBe($esperado)
        ->and($card['preco_cheio'])->toBe(9.90);
})->with('protestos por plano');
