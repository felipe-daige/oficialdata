<?php

use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Planos\ComparativoEconomia;
use Database\Seeders\SubscriptionPlanSeeder;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    (new SubscriptionPlanSeeder)->run();
});

function loteComparativo(User $user, array $fontes, int $alvos): void
{
    ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => $alvos,
        'creditos_cobrados' => 0, 'fontes_selecionadas' => $fontes, 'tab_id' => 'teste']);
}

it('reprecifica o uso real pelo Gratuito e por plano, com cota e desconto', function () {
    cndFederalPelaRevenda();
    $user = User::factory()->create();
    // 120 certidões (cnd_federal, R$ 4,90 no Gratuito). Com as cotas do repasse de 2026-10-08,
    // 60 já não bastavam para um plano sair mais barato que o Gratuito.
    loteComparativo($user, ['cnd_federal'], 120);

    $r = app(ComparativoEconomia::class)->paraUsuario($user);
    $planos = collect($r['planos'])->keyBy('codigo');

    expect($r['consultas'])->toBe(120)
        ->and($r['gasto_gratuito'])->toBe(588.0)
        // Essencial: a mensalidade dele + o que passa da cota, a R$ 4,41 (−10%).
        ->and($planos['essencial']['mensalidade'])->toBe(App\Models\SubscriptionPlan::where('codigo', 'essencial')->value('preco_mensal_centavos') / 100.0)
        ->and($planos['essencial']['total'])->toBeGreaterThan($planos['essencial']['mensalidade'])
        ->and($r['melhor'])->not->toBeNull()
        ->and($r['melhor']['economia'])->toBe(round(588.0 - $r['melhor']['total'], 2))
        ->and($r['melhor']['total'])->toBe(collect($r['planos'])->min('total'));
});

it('estima o preço do Investigação 50 com 50 localizações por dia', function () {
    $user = User::factory()->create();
    loteComparativo($user, ['investigativa_cpf'], 1501);

    $comparativo = app(ComparativoEconomia::class)->paraUsuario($user);
    $plano = collect($comparativo['planos'])->firstWhere('codigo', 'investigacao_ilimitado');

    expect($plano)->toMatchArray(['nome' => 'Investigação 50', 'mensalidade' => 199.0, 'consultas' => 5.97, 'total' => 204.97]);
});

it('não recomenda plano quando o Gratuito sai mais barato', function () {
    $user = User::factory()->create();
    loteComparativo($user, ['cnd_federal'], 2);

    expect(app(ComparativoEconomia::class)->paraUsuario($user)['melhor'])->toBeNull();
});

it('sem consulta no período não há comparativo', function () {
    expect(app(ComparativoEconomia::class)->paraUsuario(User::factory()->create()))->toBeNull();
});

it('a prévia é só de admin', function () {
    $cliente = User::factory()->create(['is_admin' => false]);
    loteComparativo($cliente, ['cnd_federal'], 120);

    $this->actingAs($cliente)->get('/app/admin/comparativo-planos')->assertStatus(403);

    $admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin)->get(route('app.admin.ofertas', ['gaveta' => 'comparativo', 'user' => $cliente->id]))
        ->assertOk()->assertSee('O cartão é o que o cliente veria.')->assertSee('Economia de');
});
