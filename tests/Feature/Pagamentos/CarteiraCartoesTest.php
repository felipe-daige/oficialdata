<?php

use App\Actions\Asaas\ProcessarCobrancaAsaas;
use App\Models\AccountSubscription;
use App\Models\CartaoSalvo;
use App\Models\MercadoPagoPayment;
use App\Models\RecargaAutomatica;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Pagamentos\CarteiraCartoes;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Cartão salvo único (docs/provedores/asaas/cartao-salvo.md): qualquer pagamento no cartão do Asaas
 * registra o cartão ativo do usuário, e a troca leva recarga e assinatura junto.
 */
beforeEach(function () {
    Http::preventStrayRequests();
    Notification::fake();
    config([
        'services.asaas.recebimento_ambiente' => 'producao',
        'services.asaas.api_key' => 'chave-prod',
    ]);
});

/** @return array<string, mixed> */
function cobrancaCarteira(array $sobre = []): array
{
    return array_replace([
        'object' => 'payment', 'id' => 'pay_cart', 'subscription' => null, 'customer' => 'cus_cart',
        'value' => 100.0, 'billingType' => 'CREDIT_CARD', 'status' => 'CONFIRMED', 'deleted' => false,
        'dueDate' => '2026-10-21', 'refunds' => null,
        'creditCard' => ['creditCardNumber' => '9686', 'creditCardBrand' => 'MASTERCARD', 'creditCardToken' => 'tok-a'],
    ], $sobre);
}

function depositoCarteira(User $user, string $id = 'pay_cart', string $tipo = 'avulso'): MercadoPagoPayment
{
    return MercadoPagoPayment::create([
        'user_id' => $user->id, 'gateway' => 'asaas', 'tipo' => $tipo, 'pacote' => 'custom',
        'status' => 'pending', 'valor' => 100, 'creditos' => 100, 'mp_payment_id' => $id,
        'idempotency_key' => 'k-'.uniqid(),
        'payload' => $tipo === 'recarga_ativacao' ? ['recarga' => ['valor' => 100, 'creditos' => 100, 'pacote' => 'custom', 'limite' => 20]] : [],
    ]);
}

function pagarCarteira(string $id, array $cobranca): void
{
    Http::fake(['*/v3/payments/'.$id => Http::response($cobranca)]);
    app(ProcessarCobrancaAsaas::class)->execute($id);
}

it('registra o cartão de um depósito pago no cartão', function () {
    $user = User::factory()->create();
    depositoCarteira($user);

    pagarCarteira('pay_cart', cobrancaCarteira());

    $cartao = app(CarteiraCartoes::class)->ativo($user);
    expect($cartao)->not->toBeNull()
        ->and($cartao->asaas_card_token)->toBe('tok-a')
        ->and($cartao->asaas_customer_id)->toBe('cus_cart')
        ->and($cartao->origem)->toBe('deposito')
        ->and($cartao->rotulo())->toBe('Mastercard •••• 9686');
});

it('mesmo token não duplica nem inativa', function () {
    $user = User::factory()->create();
    depositoCarteira($user, 'pay_1');
    depositoCarteira($user, 'pay_2');

    pagarCarteira('pay_1', cobrancaCarteira(['id' => 'pay_1']));
    pagarCarteira('pay_2', cobrancaCarteira(['id' => 'pay_2']));

    expect(CartaoSalvo::where('user_id', $user->id)->count())->toBe(1)
        ->and(CartaoSalvo::sole()->status)->toBe('ativo');
});

it('token novo inativa o anterior como trocado e aponta a recarga', function () {
    $user = User::factory()->create();
    $recarga = RecargaAutomatica::create([
        'user_id' => $user->id, 'gatilho' => 'saldo', 'gateway' => 'asaas', 'status' => 'ativa', 'limite_creditos' => 20,
        'pacote' => 'custom', 'creditos' => 100, 'valor' => 100, 'asaas_customer_id' => 'cus_cart', 'asaas_card_token' => 'tok-a',
    ]);
    depositoCarteira($user, 'pay_1');
    depositoCarteira($user, 'pay_2');
    pagarCarteira('pay_1', cobrancaCarteira(['id' => 'pay_1']));

    pagarCarteira('pay_2', cobrancaCarteira(['id' => 'pay_2', 'creditCard' => ['creditCardNumber' => '1111', 'creditCardBrand' => 'VISA', 'creditCardToken' => 'tok-b']]));

    $antigo = CartaoSalvo::where('final', '9686')->sole();
    $novo = app(CarteiraCartoes::class)->ativo($user);
    expect($antigo->status)->toBe('inativo')->and($antigo->motivo_inativacao)->toBe('trocado')->and($antigo->inativado_em)->not->toBeNull()
        ->and($novo->final)->toBe('1111')
        ->and($recarga->fresh()->cartao_salvo_id)->toBe($novo->id)
        ->and($recarga->fresh()->asaas_card_token)->toBe('tok-b')
        ->and($recarga->fresh()->cartao_final)->toBe('1111');
});

it('pagamento por Pix ou boleto não registra cartão', function () {
    $user = User::factory()->create();
    depositoCarteira($user);

    pagarCarteira('pay_cart', cobrancaCarteira(['billingType' => 'PIX', 'creditCard' => null, 'status' => 'RECEIVED']));

    expect(CartaoSalvo::count())->toBe(0);
});

it('mensalidade da assinatura paga no cartão registra o cartão e marca a assinatura', function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $user = User::factory()->create();
    $sub = AccountSubscription::create([
        'user_id' => $user->id, 'subscription_plan_id' => SubscriptionPlan::where('codigo', 'essencial')->value('id'),
        'status' => 'ativa', 'ciclo' => 'mensal', 'iniciada_em' => now()->subMonth(), 'renova_em' => '2026-11-18', 'asaas_subscription_id' => 'sub_1',
    ]);

    pagarCarteira('pay_sub', cobrancaCarteira(['id' => 'pay_sub', 'subscription' => 'sub_1', 'value' => 49.0, 'dueDate' => '2026-11-18']));

    $cartao = app(CarteiraCartoes::class)->ativo($user);
    expect($cartao->origem)->toBe('assinatura')
        ->and($sub->fresh()->cartao_salvo_id)->toBe($cartao->id);
});

it('troca de cartão leva a assinatura no cartão para o novo', function () {
    $user = User::factory()->create();
    $carteira = app(CarteiraCartoes::class);
    $antigo = CartaoSalvo::create([
        'user_id' => $user->id, 'gateway' => 'asaas', 'asaas_customer_id' => 'cus_cart', 'asaas_card_token' => 'tok-a',
        'bandeira' => 'Mastercard', 'final' => '9686', 'status' => 'ativo', 'origem' => 'assinatura', 'ativado_em' => now(),
    ]);
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $sub = AccountSubscription::create([
        'user_id' => $user->id, 'subscription_plan_id' => SubscriptionPlan::where('codigo', 'essencial')->value('id'),
        'status' => 'ativa', 'ciclo' => 'mensal', 'asaas_subscription_id' => 'sub_1', 'cartao_salvo_id' => $antigo->id,
    ]);
    depositoCarteira($user, 'pay_2');
    Http::fake([
        '*/v3/payments/pay_2' => Http::response(cobrancaCarteira(['id' => 'pay_2', 'creditCard' => ['creditCardNumber' => '1111', 'creditCardBrand' => 'VISA', 'creditCardToken' => 'tok-b']])),
        '*/v3/subscriptions/sub_1/creditCard' => Http::response(['id' => 'sub_1', 'billingType' => 'CREDIT_CARD']),
    ]);

    app(ProcessarCobrancaAsaas::class)->execute('pay_2');

    $novo = $carteira->ativo($user);
    expect($sub->fresh()->cartao_salvo_id)->toBe($novo->id);
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/v3/subscriptions/sub_1/creditCard')
        && $r['creditCardToken'] === 'tok-b' && filled($r['remoteIp']));
});

it('falha no PUT da assinatura mantém o cartão novo ativo', function () {
    $user = User::factory()->create();
    $antigo = CartaoSalvo::create([
        'user_id' => $user->id, 'gateway' => 'asaas', 'asaas_customer_id' => 'cus_cart', 'asaas_card_token' => 'tok-a',
        'bandeira' => 'Mastercard', 'final' => '9686', 'status' => 'ativo', 'origem' => 'assinatura', 'ativado_em' => now(),
    ]);
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $sub = AccountSubscription::create([
        'user_id' => $user->id, 'subscription_plan_id' => SubscriptionPlan::where('codigo', 'essencial')->value('id'),
        'status' => 'ativa', 'ciclo' => 'mensal', 'asaas_subscription_id' => 'sub_1', 'cartao_salvo_id' => $antigo->id,
    ]);
    depositoCarteira($user, 'pay_2');
    Http::fake([
        '*/v3/payments/pay_2' => Http::response(cobrancaCarteira(['id' => 'pay_2', 'creditCard' => ['creditCardNumber' => '1111', 'creditCardBrand' => 'VISA', 'creditCardToken' => 'tok-b']])),
        '*/v3/subscriptions/sub_1/creditCard' => Http::response(['errors' => [['description' => 'falhou']]], 400),
    ]);

    app(ProcessarCobrancaAsaas::class)->execute('pay_2');

    expect(app(CarteiraCartoes::class)->ativo($user)->final)->toBe('1111')
        ->and($sub->fresh()->cartao_salvo_id)->toBe($antigo->id);
});

it('token nunca aparece no toArray nem no JSON do cartão', function () {
    $user = User::factory()->create();
    $c = CartaoSalvo::create([
        'user_id' => $user->id, 'gateway' => 'asaas', 'asaas_customer_id' => 'cus_cart', 'asaas_card_token' => 'tok-segredo',
        'bandeira' => 'Mastercard', 'final' => '9686', 'status' => 'ativo', 'origem' => 'deposito', 'ativado_em' => now(),
    ]);

    expect(json_encode($c->toArray()))->not->toContain('tok-segredo')
        ->and(Illuminate\Support\Facades\DB::table('cartoes_salvos')->value('asaas_card_token'))->not->toBe('tok-segredo');
});
