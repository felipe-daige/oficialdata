<?php

use App\Models\MercadoPagoPayment;
use App\Models\User;
use App\Services\Admin\ComercialParametroService;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/** Toda conta paga pelo depósito mínimo ou por assinatura (Felipe, 31/12/2026). */
beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'services.asaas.recebimento_ambiente' => 'producao',
        'services.asaas.api_key' => 'chave-prod',
    ]);
    app(ComercialParametroService::class)->definir('minimum_deposit', 100, null);
});

it('recusa abaixo do deposito minimo, mesmo na conta que nunca depositou e com a marca antiga', function () {
    $user = User::factory()->create(['cpf' => '24971563792']);

    foreach (['pix', 'cartao'] as $forma) {
        actingAs($user)->postJson('/app/pagamento/asaas', ['amount' => 99.99, 'forma' => $forma, 'primeira_consulta' => true])
            ->assertStatus(422)
            ->assertJsonPath('error', fn ($e) => str_contains($e, 'Valor mínimo de recarga') && str_contains($e, '100,00'));
    }

    expect(MercadoPagoPayment::count())->toBe(0);
    Http::assertNothingSent();
});

it('sem saldo, a cotacao mostra o preco e a recarga minima', function () {
    config()->set('advocacia.busca_processual.preco_unico', true);
    config()->set('advocacia.custo_medido_captcha', ['tjsp_esaj_primeiro_grau' => 0.06]);
    config()->set('advocacia.custo_maximo', []);
    config()->set('advocacia.custo_impostos_taxas_pct', 15);
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau']);
    config()->set('advocacia.fontes_em_manutencao', []);
    config()->set('consultas.fontes_pausadas', []);
    $user = usuarioNoPlano('free');
    App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta de teste']);
    $user = $user->fresh();
    $cotar = fn (User $u) => test()->actingAs($u)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['tjsp_esaj_primeiro_grau'], 'quantidade' => 1, 'tipos_pessoa' => ['PJ'],
    ])->assertOk();

    $r = $cotar($user);
    expect($r->json('saldo_suficiente'))->toBeFalse()
        ->and($r->json())->not->toHaveKey('pix_primeira_consulta_reais')
        // A tela mostra o preço e quanto falta mesmo sem saldo (Luan, 08/12/2026): precisa da
        // recarga mínima e de saber se quem cota é quem recarrega.
        ->and($r->json('recarga_minima_reais'))->toEqual(app(App\Services\PricingCatalogService::class)->getMinimumDeposit())
        ->and($r->json('pode_recarregar'))->toBeTrue();
});
