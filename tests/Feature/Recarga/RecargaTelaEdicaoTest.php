<?php

use App\Jobs\ProcessarAutoTopUpJob;
use App\Models\RecargaAutomatica;
use App\Models\User;
use App\Services\PricingCatalogService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Tela de `/app/saldo` e edição da regra da recarga automática ligada no Asaas. Ativar, trocar,
 * cobrar e desligar vivem em `tests/Feature/Asaas/RecargaAutomaticaAsaasTest.php`.
 */
beforeEach(fn () => Http::preventStrayRequests());

function recargaTelaAsaas(User $user, string $status = 'ativa'): RecargaAutomatica
{
    return RecargaAutomatica::create([
        'user_id' => $user->id, 'gatilho' => 'saldo', 'gateway' => 'asaas', 'limite_creditos' => 199,
        'pacote' => 'custom', 'creditos' => 200, 'valor' => 200, 'status' => $status,
        'asaas_customer_id' => 'cus_1', 'asaas_card_token' => 'tok-1',
        'cartao_bandeira' => 'Mastercard', 'cartao_final' => '9686',
    ]);
}

it('admin deposita qualquer valor; cliente continua barrado pelo mínimo', function () {
    $catalogo = app(PricingCatalogService::class);
    $admin = User::factory()->create(['is_admin' => true]);
    $cliente = User::factory()->create();

    expect($catalogo->resolveCheckoutSelection('custom', 5, $admin)['preco'])->toBe(5.0);
    expect($catalogo->resolveCheckoutSelection('custom', 5, $cliente))->toBeNull();
    expect($catalogo->resolveCheckoutSelection('custom', 5))->toBeNull();
});

it('a tela mostra o opt-in da recarga por saldo sem SDK nem Brick do Mercado Pago', function () {
    actingAs(User::factory()->create());

    $html = get('/app/saldo')->assertOk()->getContent();

    expect($html)->toContain('Ativar recarga automática')
        ->toContain('recarga-saldo-limite')
        ->toContain('/app/recarga-automatica/saldo')
        ->toContain('recarga-asaas-aviso')
        ->not->toContain('sdk.mercadopago.com')
        ->not->toContain('recarga-brick')
        ->not->toContain('Valor por mês');
});

it('a tela mostra o cartão registrado ao lado da recarga ativa', function () {
    $user = User::factory()->create();
    recargaTelaAsaas($user);
    actingAs($user);

    $html = get('/app/saldo')->assertOk()->getContent();

    expect($html)->toContain('Mastercard •••• 9686')->toContain('data-meios-abrir="selecionar"')->toContain('data-meios-abrir="adicionar"')->toContain('recarga-editar');
});

it('mostra banner de pausada quando a recarga está inadimplente', function () {
    $user = User::factory()->create();
    recargaTelaAsaas($user, 'inadimplente');
    actingAs($user);

    expect(get('/app/saldo')->assertOk()->getContent())->toContain('Recarga pausada');
});

it('editar muda limite e valor da recarga sem tocar no cartão nem chamar gateway', function () {
    Http::fake();
    $user = User::factory()->create(['credits' => 1000]); // saldo acima do limite: editar não dispara recarga
    recargaTelaAsaas($user);
    actingAs($user);

    postJson(route('app.recarga.valores'), ['valor' => 300, 'limite_creditos' => 100])->assertOk();

    $r = RecargaAutomatica::first();
    expect($r->limite_creditos)->toBe(100.0)->and($r->creditos)->toBe(300.0)->and($r->asaas_card_token)->toBe('tok-1');
    Http::assertNothingSent();
});

it('editar aplica a regra do limite e o mínimo para cliente, e libera o admin acima do piso do cartão', function () {
    $cliente = User::factory()->create();
    recargaTelaAsaas($cliente);
    actingAs($cliente);
    postJson(route('app.recarga.valores'), ['valor' => 200, 'limite_creditos' => 200])->assertStatus(422);
    postJson(route('app.recarga.valores'), ['valor' => 5, 'limite_creditos' => 1])->assertStatus(422);

    $admin = User::factory()->create(['is_admin' => true]);
    recargaTelaAsaas($admin);
    actingAs($admin);
    postJson(route('app.recarga.valores'), ['valor' => 5, 'limite_creditos' => 91])->assertOk();
    expect(RecargaAutomatica::where('user_id', $admin->id)->first()->creditos)->toBe(5.0);
});

it('editar sem recarga ligada devolve 422', function () {
    actingAs(User::factory()->create());

    postJson(route('app.recarga.valores'), ['valor' => 300, 'limite_creditos' => 100])->assertStatus(422);
});

it('editar o limite para acima do saldo atual já dispara a recarga', function () {
    Bus::fake([ProcessarAutoTopUpJob::class]);
    $user = User::factory()->create(['credits' => 150]);
    recargaTelaAsaas($user)->update(['limite_creditos' => 100]);
    actingAs($user);

    postJson(route('app.recarga.valores'), ['valor' => 300, 'limite_creditos' => 120])->assertOk();
    Bus::assertNotDispatched(ProcessarAutoTopUpJob::class);

    postJson(route('app.recarga.valores'), ['valor' => 300, 'limite_creditos' => 200])->assertOk();
    Bus::assertDispatched(ProcessarAutoTopUpJob::class);
});

it('ativar sem limite é recusado antes de chamar o Asaas', function () {
    actingAs(User::factory()->create(['cpf' => '24971563792']));

    postJson(route('app.recarga.criar-saldo'), ['valor' => 100])->assertStatus(422)->assertJsonValidationErrors('limite_creditos');
});
