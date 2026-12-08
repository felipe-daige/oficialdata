<?php

use App\Models\MercadoPagoPayment;
use App\Models\User;
use App\Services\Admin\ComercialParametroService;
use App\Services\PricingCatalogService;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Pix da primeira consulta (20/11/2026): a conta que nunca depositou paga no Pix o valor da
 * consulta (piso R$ 5); da segunda em diante volta o depósito mínimo normal.
 */
beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'services.asaas.recebimento_ambiente' => 'producao',
        'services.asaas.api_key' => 'chave-prod',
    ]);
    app(ComercialParametroService::class)->definir('minimum_deposit', 100, null);
});

function fakeAsaasPixPrimeira(): void
{
    Http::fake([
        '*/v3/customers?*' => Http::response(['data' => []]),
        '*/v3/customers' => Http::response(['id' => 'cus_novo']),
        '*/v3/payments' => Http::response(['id' => 'pay_pc', 'status' => 'PENDING', 'billingType' => 'PIX', 'invoiceUrl' => 'https://www.asaas.com/i/pc']),
        '*/v3/payments/pay_pc/pixQrCode' => Http::response(['success' => true, 'encodedImage' => 'QkFTRTY0', 'payload' => '00020101PIX']),
    ]);
}

it('calcula o Pix pelo que falta, com piso de R$ 5, so para quem nunca depositou', function () {
    $svc = app(PricingCatalogService::class);
    $user = User::factory()->create();

    expect($svc->valorPixPrimeiraConsulta($user, 2.99, 0))->toBe(5.0)
        ->and($svc->valorPixPrimeiraConsulta($user, 39.93, 0))->toBe(39.93)
        ->and($svc->valorPixPrimeiraConsulta($user, 12.0, 10.0))->toBe(5.0)
        ->and($svc->valorPixPrimeiraConsulta($user, 2.0, 3.0))->toBeNull()
        // Acima do depósito normal não há o que facilitar.
        ->and($svc->valorPixPrimeiraConsulta($user, 150.0, 0))->toBeNull();

    app(SaldoService::class)->add($user, 100, 'purchase', 'Depósito anterior');

    expect($svc->valorPixPrimeiraConsulta($user->fresh(), 2.99, 0))->toBeNull();
});

it('aceita o Pix de R$ 5 da primeira consulta e cobra PIX', function () {
    fakeAsaasPixPrimeira();
    $user = User::factory()->create(['cpf' => '24971563792']);

    actingAs($user)->postJson('/app/pagamento/asaas', ['amount' => 5, 'forma' => 'pix', 'primeira_consulta' => true])
        ->assertOk()
        ->assertJsonPath('point_of_interaction.transaction_data.qr_code', '00020101PIX');

    expect((float) MercadoPagoPayment::sole()->valor)->toBe(5.0);
    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/v3/payments') && $req['billingType'] === 'PIX' && (float) $req['value'] === 5.0);
});

it('recusa valor baixo sem a marca, no cartao ou depois do primeiro deposito', function () {
    fakeAsaasPixPrimeira();
    $user = User::factory()->create(['cpf' => '24971563792']);

    actingAs($user)->postJson('/app/pagamento/asaas', ['amount' => 5, 'forma' => 'pix'])->assertStatus(422);
    actingAs($user)->postJson('/app/pagamento/asaas', ['amount' => 5, 'forma' => 'cartao', 'primeira_consulta' => true])->assertStatus(422);
    actingAs($user)->postJson('/app/pagamento/asaas', ['amount' => 4.99, 'forma' => 'pix', 'primeira_consulta' => true])->assertStatus(422);

    app(SaldoService::class)->add($user, 100, 'purchase', 'Depósito anterior');

    actingAs($user->fresh())->postJson('/app/pagamento/asaas', ['amount' => 5, 'forma' => 'pix', 'primeira_consulta' => true])
        ->assertStatus(422)
        ->assertJsonPath('error', fn ($e) => str_contains($e, 'Valor mínimo de recarga') && str_contains($e, '100,00'));

    expect(MercadoPagoPayment::count())->toBe(0);
});

it('a cotacao da consulta oferece o Pix da primeira consulta e some depois do deposito', function () {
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
        ->and($r->json('pix_primeira_consulta_reais'))->toEqual(5.0)
        // A tela mostra o preço e quanto falta mesmo sem saldo (Luan, 08/12/2026): precisa da
        // recarga mínima e de saber se quem cota é quem recarrega.
        ->and($r->json('recarga_minima_reais'))->toEqual(app(\App\Services\PricingCatalogService::class)->getMinimumDeposit())
        ->and($r->json('pode_recarregar'))->toBeTrue();

    app(SaldoService::class)->add($user, 0.5, 'purchase', 'Depósito anterior');

    expect($cotar($user->fresh())->json('pix_primeira_consulta_reais'))->toBeNull();
});
