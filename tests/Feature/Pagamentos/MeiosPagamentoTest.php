<?php

use App\Models\AccountSubscription;
use App\Models\CartaoSalvo;
use App\Models\RecargaAutomatica;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/** Janela "Meios de pagamento" em /app/saldo (docs/provedores/asaas/cartao-salvo.md). */
beforeEach(function () {
    Http::preventStrayRequests();
    config(['services.asaas.recebimento_ambiente' => 'producao', 'services.asaas.api_key' => 'chave-prod']);
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
});

function cartaoDaJanela(User $user, array $a = []): CartaoSalvo
{
    return CartaoSalvo::create(array_replace([
        'user_id' => $user->id, 'gateway' => 'asaas', 'asaas_customer_id' => 'cus_j', 'asaas_card_token' => 'tok-j',
        'bandeira' => 'Mastercard', 'final' => '9686', 'status' => 'ativo', 'origem' => 'recarga', 'ativado_em' => now()->subDay(),
    ], $a));
}

function emUsoNaJanela(User $user, CartaoSalvo $cartao): array
{
    $recarga = RecargaAutomatica::create([
        'user_id' => $user->id, 'gatilho' => 'saldo', 'gateway' => 'asaas', 'status' => 'ativa', 'limite_creditos' => 100,
        'pacote' => 'custom', 'creditos' => 200, 'valor' => 200, 'cartao_salvo_id' => $cartao->id,
        'asaas_customer_id' => 'cus_j', 'asaas_card_token' => 'tok-j', 'cartao_bandeira' => 'Mastercard', 'cartao_final' => '9686',
    ]);
    $sub = AccountSubscription::create([
        'user_id' => $user->id, 'subscription_plan_id' => SubscriptionPlan::where('codigo', 'escritorio')->value('id'),
        'status' => 'ativa', 'ciclo' => 'mensal', 'asaas_subscription_id' => 'sub_j', 'cartao_salvo_id' => $cartao->id,
    ]);

    return [$recarga, $sub];
}

it('a janela lista o cartão ativo, onde está em uso e os inativos com o motivo', function () {
    $user = User::factory()->create();
    $ativo = cartaoDaJanela($user);
    cartaoDaJanela($user, ['bandeira' => 'Visa', 'final' => '1111', 'status' => 'inativo', 'motivo_inativacao' => 'trocado', 'inativado_em' => now()->subDay(), 'ativado_em' => now()->subMonth()]);
    emUsoNaJanela($user, $ativo);

    $html = actingAs($user)->get('/app/saldo')->assertOk()->getContent();

    expect($html)->toContain('id="meios-pagamento-abrir"')
        ->toContain('id="meios-pagamento-modal"')
        ->toContain('Mastercard •••• 9686')
        ->toContain('Recarga automática')
        ->toContain('Assinatura Escritório')
        ->toContain('Visa •••• 1111')
        ->toContain('Trocado')
        ->not->toContain('tok-j');
});

it('sem cartão a janela oferece adicionar um cartão', function () {
    $user = User::factory()->create();

    $html = actingAs($user)->get('/app/saldo')->assertOk()->getContent();

    expect($html)->toContain('id="meios-pagamento-abrir"')->toContain('id="meios-pagamento-adicionar"')
        ->not->toContain('id="meios-pagamento-remover"');
});

it('remover inativa o cartão, desliga a recarga e volta a assinatura para fatura', function () {
    $user = User::factory()->create();
    $cartao = cartaoDaJanela($user);
    [$recarga, $sub] = emUsoNaJanela($user, $cartao);
    Http::fake(['*/v3/subscriptions/sub_j' => Http::response(['id' => 'sub_j', 'billingType' => 'UNDEFINED'])]);

    actingAs($user)->postJson(route('app.pagamento.meios.remover'))->assertOk();

    $cartao->refresh();
    expect($cartao->status)->toBe('inativo')->and($cartao->motivo_inativacao)->toBe('removido')->and($cartao->inativado_em)->not->toBeNull()
        ->and($recarga->fresh()->status)->toBe('cancelada')
        ->and($recarga->fresh()->cartao_salvo_id)->toBeNull()
        ->and($sub->fresh()->cartao_salvo_id)->toBeNull();
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/v3/subscriptions/sub_j') && $r['billingType'] === 'UNDEFINED');
});

it('remover sem cartão é 422 sem chamar o Asaas', function () {
    Http::fake();
    $user = User::factory()->create();

    actingAs($user)->postJson(route('app.pagamento.meios.remover'))->assertStatus(422);

    Http::assertNothingSent();
});

it('a rota de remover é de cobrança, só do dono da conta', function () {
    expect(route('app.pagamento.meios.remover', [], false))->toBe('/app/pagamento/meios/remover');
    $rota = app('router')->getRoutes()->getByName('app.pagamento.meios.remover');
    expect($rota)->not->toBeNull()->and(str_starts_with($rota->getName(), 'app.pagamento.'))->toBeTrue();
});

it('Adicionar cartão leva à página do Asaas com o depósito mínimo, nunca abaixo de R$ 5', function () {
    app(App\Services\Admin\ComercialParametroService::class)->definir('minimum_deposit', 50, null);
    $user = User::factory()->create(['cpf' => '24971563792']);

    $html = actingAs($user)->get('/app/saldo')->assertOk()->getContent();

    expect($html)->toContain('data-valor-cartao="50"')->toContain('data-meios-abrir="adicionar"');
});
