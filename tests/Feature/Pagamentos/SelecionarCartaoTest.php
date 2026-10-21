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

/**
 * "Selecionar cartão" (2026-10-21): volta a usar um cartão já salvo antes (trocado), sem pagar de
 * novo — vira o ativo, e recarga e assinatura passam para ele. Removido não volta.
 */
beforeEach(function () {
    Http::preventStrayRequests();
    config(['services.asaas.recebimento_ambiente' => 'producao', 'services.asaas.api_key' => 'chave-prod']);
});

function cartaoSelecao(User $user, array $a = []): CartaoSalvo
{
    return CartaoSalvo::create(array_replace([
        'user_id' => $user->id, 'gateway' => 'asaas', 'asaas_customer_id' => 'cus_s', 'asaas_card_token' => 'tok-ativo',
        'bandeira' => 'Visa', 'final' => '1111', 'status' => 'ativo', 'origem' => 'deposito', 'ativado_em' => now(),
    ], $a));
}

function recargaSelecao(User $user, CartaoSalvo $cartao): RecargaAutomatica
{
    return RecargaAutomatica::create([
        'user_id' => $user->id, 'gatilho' => 'saldo', 'gateway' => 'asaas', 'status' => 'ativa', 'limite_creditos' => 100,
        'pacote' => 'custom', 'creditos' => 200, 'valor' => 200, 'cartao_salvo_id' => $cartao->id,
        'asaas_customer_id' => 'cus_s', 'asaas_card_token' => $cartao->asaas_card_token, 'cartao_bandeira' => $cartao->bandeira, 'cartao_final' => $cartao->final,
    ]);
}

it('selecionar um cartão trocado o torna o ativo e leva a recarga e a assinatura junto', function () {
    $user = User::factory()->create();
    $atual = cartaoSelecao($user);
    $antigo = cartaoSelecao($user, ['asaas_card_token' => 'tok-antigo', 'bandeira' => 'Mastercard', 'final' => '9686', 'status' => 'inativo', 'motivo_inativacao' => 'trocado', 'inativado_em' => now()->subDay(), 'ativado_em' => now()->subMonth()]);
    $recarga = recargaSelecao($user, $atual);
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $sub = AccountSubscription::create([
        'user_id' => $user->id, 'subscription_plan_id' => SubscriptionPlan::where('codigo', 'essencial')->value('id'),
        'status' => 'ativa', 'ciclo' => 'mensal', 'asaas_subscription_id' => 'sub_s', 'cartao_salvo_id' => $atual->id,
    ]);
    Http::fake(['*/v3/subscriptions/sub_s/creditCard' => Http::response(['id' => 'sub_s'])]);

    actingAs($user)->postJson(route('app.pagamento.meios.selecionar', $antigo))->assertOk();

    expect($antigo->fresh()->status)->toBe('ativo')->and($antigo->fresh()->inativado_em)->toBeNull()->and($antigo->fresh()->motivo_inativacao)->toBeNull()
        ->and($atual->fresh()->status)->toBe('inativo')->and($atual->fresh()->motivo_inativacao)->toBe('trocado')
        ->and($recarga->fresh()->cartao_salvo_id)->toBe($antigo->id)->and($recarga->fresh()->asaas_card_token)->toBe('tok-antigo')
        ->and($sub->fresh()->cartao_salvo_id)->toBe($antigo->id);
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/v3/subscriptions/sub_s/creditCard') && $r['creditCardToken'] === 'tok-antigo');
});

it('não seleciona cartão removido nem de outra pessoa', function () {
    Http::fake();
    $user = User::factory()->create();
    cartaoSelecao($user);
    $removido = cartaoSelecao($user, ['asaas_card_token' => 'tok-r', 'final' => '2222', 'status' => 'inativo', 'motivo_inativacao' => 'removido', 'inativado_em' => now()]);
    $outro = cartaoSelecao(User::factory()->create(), ['asaas_card_token' => 'tok-o', 'final' => '3333']);

    actingAs($user)->postJson(route('app.pagamento.meios.selecionar', $removido))->assertStatus(422);
    actingAs($user)->postJson(route('app.pagamento.meios.selecionar', $outro))->assertNotFound();

    Http::assertNothingSent();
    expect($removido->fresh()->status)->toBe('inativo');
});

it('o bloco da recarga tem Selecionar cartão e Adicionar cartão à mão', function () {
    $user = User::factory()->create();
    $atual = cartaoSelecao($user);
    cartaoSelecao($user, ['asaas_card_token' => 'tok-antigo', 'final' => '9686', 'status' => 'inativo', 'motivo_inativacao' => 'trocado', 'inativado_em' => now()]);
    cartaoSelecao($user, ['asaas_card_token' => 'tok-r', 'final' => '2222', 'status' => 'inativo', 'motivo_inativacao' => 'removido', 'inativado_em' => now()]);
    actingAs($user);

    // Sem recarga ligada: o formulário já mostra os dois botões.
    $html = $this->get('/app/saldo')->assertOk()->getContent();
    expect($html)->toContain('data-meios-abrir="selecionar"')->toContain('data-meios-abrir="adicionar"');

    // Ligada: o cartão da recarga com os dois botões, e a janela oferece voltar ao trocado, não ao removido.
    recargaSelecao($user, $atual);
    $html = $this->get('/app/saldo')->assertOk()->getContent();
    expect($html)->toContain('data-meios-abrir="selecionar"')->toContain('data-meios-abrir="adicionar"')
        ->toContain('data-meios-selecionar')
        ->and(substr_count($html, 'data-meios-selecionar='))->toBe(1);
});

it('sem cartão salvo e com a recarga desligada, os dois botões aparecem também', function () {
    $user = User::factory()->create();

    $html = actingAs($user)->get('/app/saldo')->assertOk()->getContent();

    expect($html)->toContain('data-meios-abrir="selecionar"')->toContain('data-meios-abrir="adicionar"');
});

it('no formulário da recarga, Adicionar cartão cobra o valor digitado na recarga', function () {
    $user = User::factory()->create();

    $html = actingAs($user)->get('/app/saldo')->assertOk()->getContent();

    expect($html)->toMatch('/data-meios-abrir="adicionar"[^>]*data-valor-campo="recarga-saldo-valor"/');
});
