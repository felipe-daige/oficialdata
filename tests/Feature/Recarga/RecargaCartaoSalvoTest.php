<?php

use App\Jobs\ProcessarAutoTopUpJob;
use App\Models\CartaoSalvo;
use App\Models\MercadoPagoPayment;
use App\Models\RecargaAutomatica;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/** Recarga automática com o cartão salvo único (docs/provedores/asaas/cartao-salvo.md). */
beforeEach(function () {
    Http::preventStrayRequests();
    config(['services.asaas.recebimento_ambiente' => 'producao', 'services.asaas.api_key' => 'chave-prod']);
    app(App\Services\Admin\ComercialParametroService::class)->definir('minimum_deposit', 50, null);
});

function cartaoDaRecarga(User $user): CartaoSalvo
{
    return CartaoSalvo::create([
        'user_id' => $user->id, 'gateway' => 'asaas', 'asaas_customer_id' => 'cus_1', 'asaas_card_token' => 'tok-1',
        'bandeira' => 'Mastercard', 'final' => '9686', 'status' => 'ativo', 'origem' => 'deposito', 'ativado_em' => now(),
    ]);
}

it('com cartão ativo, ativar liga na hora sem criar cobrança', function () {
    Bus::fake([ProcessarAutoTopUpJob::class]);
    Http::fake();
    $user = User::factory()->create(['cpf' => '24971563792', 'credits' => 10]);
    $cartao = cartaoDaRecarga($user);

    actingAs($user)->postJson(route('app.recarga.criar-saldo'), ['valor' => 100, 'limite_creditos' => 20])
        ->assertOk()->assertJsonPath('status', 'ativa');

    $r = RecargaAutomatica::sole();
    expect($r->status)->toBe('ativa')->and($r->gateway)->toBe('asaas')->and($r->gatilho)->toBe('saldo')
        ->and($r->cartao_salvo_id)->toBe($cartao->id)->and($r->asaas_card_token)->toBe('tok-1')
        ->and($r->cartao_final)->toBe('9686')->and((float) $r->valor)->toBe(100.0)->and($r->limite_creditos)->toBe(20.0)
        ->and(MercadoPagoPayment::count())->toBe(0);
    Http::assertNothingSent();
    // Saldo (10) já abaixo do limite (20): a recarga dispara na hora.
    Bus::assertDispatched(ProcessarAutoTopUpJob::class);
});

it('com cartão ativo, a regra de valores continua valendo', function () {
    Http::fake();
    $user = User::factory()->create(['cpf' => '24971563792']);
    cartaoDaRecarga($user);

    actingAs($user)->postJson(route('app.recarga.criar-saldo'), ['valor' => 50, 'limite_creditos' => 80])
        ->assertStatus(422)->assertJsonPath('error', 'A recarga precisa ser maior que o limite de saldo.');

    expect(RecargaAutomatica::count())->toBe(0);
    Http::assertNothingSent();
});

it('sem cartão ativo, ativar segue abrindo a 1ª recarga na fatura', function () {
    $user = User::factory()->create(['cpf' => '24971563792']);
    Http::fake([
        '*/v3/customers?*' => Http::response(['data' => [['id' => 'cus_1']]]),
        '*/v3/payments' => Http::response(['id' => 'pay_at', 'status' => 'PENDING', 'billingType' => 'CREDIT_CARD', 'invoiceUrl' => 'https://www.asaas.com/i/at']),
    ]);

    actingAs($user)->postJson(route('app.recarga.criar-saldo'), ['valor' => 100, 'limite_creditos' => 20])
        ->assertOk()->assertJsonPath('invoice_url', 'https://www.asaas.com/i/at');

    expect(RecargaAutomatica::count())->toBe(0);
});

it('a tela oferece ligar com o cartão salvo e o desligar não remove o cartão', function () {
    $user = User::factory()->create(['cpf' => '24971563792']);
    $cartao = cartaoDaRecarga($user);
    actingAs($user);

    $html = get('/app/saldo')->assertOk()->getContent();
    expect($html)->toContain('Mastercard •••• 9686')
        ->not->toContain('A 1ª recarga é paga agora');

    RecargaAutomatica::create([
        'user_id' => $user->id, 'gatilho' => 'saldo', 'gateway' => 'asaas', 'status' => 'ativa', 'limite_creditos' => 20,
        'pacote' => 'custom', 'creditos' => 100, 'valor' => 100, 'cartao_salvo_id' => $cartao->id,
        'asaas_customer_id' => 'cus_1', 'asaas_card_token' => 'tok-1', 'cartao_bandeira' => 'Mastercard', 'cartao_final' => '9686',
    ]);
    $html = get('/app/saldo')->assertOk()->getContent();
    expect($html)->not->toContain('Desligar e remover cartão')->toContain('id="recarga-cancelar"');
});

it('o botão Ativar sabe se vai abrir a página do Asaas (sem cartão) ou ligar direto (com cartão)', function () {
    $user = User::factory()->create(['cpf' => '24971563792']);
    actingAs($user);

    $html = get('/app/saldo')->getContent();
    expect($html)->toMatch('/id="recarga-saldo-ativar"[^>]*data-abre-asaas="1"/')
        // Abaixo do mínimo o aviso aparece no próprio campo (mínimo do cliente = depósito mínimo).
        ->toMatch('/id="recarga-saldo-ativar"[^>]*data-minimo="50"/')
        ->toContain('id="recarga-saldo-erro-minimo"');

    cartaoDaRecarga($user);
    expect(get('/app/saldo')->getContent())->toMatch('/id="recarga-saldo-ativar"[^>]*data-abre-asaas="0"/');
});
