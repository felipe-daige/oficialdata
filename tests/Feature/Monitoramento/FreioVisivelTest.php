<?php

use App\Models\AccountMember;
use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(fn () => Cache::flush());

function freioVisivelAssinar(User $user, float $mensalidade, string $status, ?float $limite = null): AccountSubscription
{
    $plano = SubscriptionPlan::create([
        'codigo' => 'fv_'.uniqid(),
        'nome' => 'Plano FV',
        'preco_mensal_centavos' => (int) round($mensalidade * 100),
        'preco_anual_centavos' => 0,
        'creditos_inclusos' => 0,
        'faixa_slug' => 'free',
        'is_active' => true,
        'ordem' => 98,
    ]);

    return AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => $plano->id,
        'status' => $status,
        'ciclo' => 'mensal',
        'limite_consumo_automatico' => $limite,
    ]);
}

function freioVisivelMembro(User $dono): User
{
    $membro = User::factory()->create();
    AccountMember::create([
        'account_id' => app(AccountService::class)->ensureForOwner($dono)->account_id,
        'user_id' => $membro->id,
        'papel' => AccountMember::PAPEL_OPERADOR,
        'permissoes' => array_fill_keys(AccountMember::MODULOS, true),
        'entrou_em' => now(),
    ]);

    return $membro->fresh();
}

it('conta sem assinatura ativa nao tem teto, e o painel diz isso em vez de mostrar um numero', function () {
    // Sem assinatura não há mensalidade de onde derivar nem campo para gravar: o painel anuncia a
    // condição em vez de exibir um teto que o cliente não escolheu e não pode mudar.
    $user = User::factory()->create();

    $html = actingAs($user)->get(route('app.monitoramento.painel'))->assertOk()->getContent();
    $html = str_replace("\u{A0}", ' ', $html);

    expect(app(EntitlementService::class)->consumptionCap($user))->toBe(0.0)
        ->and($html)->toContain('Disponível com uma assinatura de monitoramento')
        ->and($html)->not->toContain('id="teto-efetivo-valor"')
        ->and($html)->not->toContain('id="input-limite-consumo"');
});

it('setter recusa com mensagem honesta quando a conta nao tem assinatura ativa', function () {
    $user = User::factory()->create();

    actingAs($user)->postJson(route('app.monitoramento.limite-consumo'), ['limite' => 1000])
        ->assertStatus(409)
        ->assertJsonPath('success', false);

    expect(app(EntitlementService::class)->consumptionCap($user))->toBe(0.0);
});

it('assinatura cancelada: painel nao oferece o campo e o setter nao finge gravar', function () {
    $user = User::factory()->create();
    $cancelada = freioVisivelAssinar($user, 109.00, AccountSubscription::STATUS_CANCELADA);

    $html = actingAs($user)->get(route('app.monitoramento.painel'))->assertOk()->getContent();
    $html = str_replace("\u{A0}", ' ', $html);
    expect($html)->not->toContain('id="input-limite-consumo"')
        ->and($html)->not->toContain('id="teto-efetivo-valor"');

    actingAs($user)->postJson(route('app.monitoramento.limite-consumo'), ['limite' => 1000])
        ->assertStatus(409);

    expect($cancelada->fresh()->limite_consumo_automatico)->toBeNull()
        ->and(app(EntitlementService::class)->consumptionCap($user))->toBe(0.0);
});

it('membro VE o teto da conta mas nao o altera: 403 e o limite gravado nao muda', function () {
    $dono = User::factory()->create();
    $assinatura = freioVisivelAssinar($dono, 109.00, AccountSubscription::STATUS_ATIVA, limite: 400);
    $membro = freioVisivelMembro($dono);

    actingAs($membro)->postJson(route('app.monitoramento.limite-consumo'), ['limite' => 5000])
        ->assertForbidden();

    expect($assinatura->fresh()->limite_consumo_automatico)->toEqual(400)
        ->and($membro->subscription()->count())->toBe(0)
        ->and(app(EntitlementService::class)->consumptionCap($membro->fresh()))->toBe(400.00);

    $html = actingAs($membro->fresh())->get(route('app.monitoramento.painel'))->assertOk()->getContent();
    $html = str_replace("\u{A0}", ' ', $html);
    expect($html)->toContain('id="teto-efetivo-valor">R$ 400,00')
        ->and($html)->not->toContain('id="input-limite-consumo"')
        ->and($html)->toContain('Só o dono da conta pode alterar');
});

it('dono grava na assinatura ativa e o membro passa a ver o novo teto', function () {
    $dono = User::factory()->create();
    $assinatura = freioVisivelAssinar($dono, 109.00, AccountSubscription::STATUS_ATIVA);
    $membro = freioVisivelMembro($dono);

    actingAs($dono)->postJson(route('app.monitoramento.limite-consumo'), ['limite' => 500])
        ->assertOk()->assertJsonPath('cap_efetivo', 500);

    expect($assinatura->fresh()->limite_consumo_automatico)->toEqual(500)
        ->and(app(EntitlementService::class)->consumptionCap($membro->fresh()))->toBe(500.00);
});

it('dono com assinatura ativa: setter, getter e painel concordam', function () {
    $user = User::factory()->create();
    $assinatura = freioVisivelAssinar($user, 109.00, AccountSubscription::STATUS_ATIVA);

    actingAs($user)->postJson(route('app.monitoramento.limite-consumo'), ['limite' => 900])->assertOk();

    expect($assinatura->fresh()->limite_consumo_automatico)->toEqual(900)
        ->and(app(EntitlementService::class)->consumptionCap($user->fresh()))->toBe(900.00);
});

it('o padrao exibido e o que o campo em branco realmente aplica (3x a mensalidade), nao o saldo incluso', function () {
    $user = User::factory()->create();
    $assinatura = freioVisivelAssinar($user, 109.00, AccountSubscription::STATUS_ATIVA, limite: null);

    $html = actingAs($user)->get(route('app.monitoramento.painel'))->assertOk()->getContent();
    $html = str_replace("\u{A0}", ' ', $html);

    expect(app(EntitlementService::class)->tetoPadraoDoFreio($user))->toBe(327.00)
        ->and($html)->toContain('id="teto-efetivo-valor">R$ 327,00')
        ->and($html)->not->toContain('em saldo incluso')
        ->and($html)->toContain('três vezes a mensalidade');

    // O "padrão" mostrado no cartão é o mesmo número do teto efetivo com o campo nulo.
    expect($html)->toMatch('/Padrão do plano<\/p>\s*<p[^>]*>\s*R\$ 327,00/');

    // E o padrão ignora um teto explícito: não vira o próprio valor gravado.
    $assinatura->update(['limite_consumo_automatico' => 900]);
    expect(app(EntitlementService::class)->tetoPadraoDoFreio($user->fresh()))->toBe(327.00);
});
