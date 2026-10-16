<?php

use App\Actions\MercadoPago\SalvarCartaoVault;
use App\Models\RecargaAutomatica;
use App\Models\User;
use App\Services\PricingCatalogService;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn () => Http::preventStrayRequests());

beforeEach(fn () => config([
    'services.mercadopago.access_token' => 'TEST-token',
    'services.mercadopago.base_url' => 'https://api.mercadopago.com',
    'services.mercadopago.public_key' => 'TEST-PK',
    'services.mercadopago.preapproval_teto_centavos' => 400000,
    'services.mercadopago.auto_topup.habilitado' => true,
]));

/** Resposta do MP ao salvar cartão no vault, com os campos que a tela mostra. */
function cartaoMpSalvo(string $id, string $final = '1234', string $bandeira = 'visa'): array
{
    return [
        'id' => $id,
        'last_four_digits' => $final,
        'expiration_month' => 8,
        'expiration_year' => 2029,
        'payment_method' => ['id' => $bandeira, 'name' => ucfirst($bandeira)],
    ];
}

function recargaSaldoComCartao(User $user, string $status = 'ativa'): RecargaAutomatica
{
    return RecargaAutomatica::create([
        'user_id' => $user->id, 'gatilho' => 'saldo', 'limite_creditos' => 199,
        'pacote' => 'custom', 'creditos' => 200, 'valor' => 200, 'status' => $status,
        'mp_customer_id' => 'CUS-1', 'mp_card_id' => 'CARD-VELHO',
        'cartao_bandeira' => 'Visa', 'cartao_final' => '1234', 'cartao_validade' => '08/29',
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

it('admin configura a recarga com qualquer valor, sem mínimo, teto ou regra do limite', function () {
    Http::fake([
        'api.mercadopago.com/v1/customers/search*' => Http::response(['results' => [['id' => 'CUS-1']]], 200),
        'api.mercadopago.com/v1/customers/CUS-1/cards' => Http::response(cartaoMpSalvo('CARD-1'), 201),
    ]);
    $admin = User::factory()->create(['is_admin' => true]);

    $r = (new SalvarCartaoVault)->execute($admin, 'tok', 1.00, 90.00);
    expect($r->valor)->toEqual('1.00');
    expect($r->limite_creditos)->toBe(90.0);

    $r = (new SalvarCartaoVault)->execute($admin, 'tok', 5000.00, 10.00);
    expect($r->valor)->toEqual('5000.00');
});

it('cliente continua barrado pela regra do limite', function () {
    Http::fake();
    $cliente = User::factory()->create();

    expect(fn () => (new SalvarCartaoVault)->execute($cliente, 'tok', 200.00, 200.00))
        ->toThrow(RuntimeException::class);
    Http::assertNothingSent();
});

it('guarda bandeira, final e validade do cartão salvo', function () {
    Http::fake([
        'api.mercadopago.com/v1/customers/search*' => Http::response(['results' => [['id' => 'CUS-1']]], 200),
        'api.mercadopago.com/v1/customers/CUS-1/cards' => Http::response(cartaoMpSalvo('CARD-1', '4321', 'master'), 201),
    ]);
    $user = User::factory()->create();

    $r = (new SalvarCartaoVault)->execute($user, 'tok', 200.00, 50.00);

    expect($r->cartao_final)->toBe('4321');
    expect($r->cartao_bandeira)->toBe('Master');
    expect($r->cartao_validade)->toBe('08/29');
});

it('trocar cartão salva o novo, remove o antigo do MP e reativa a recarga pausada', function () {
    Http::fake([
        'api.mercadopago.com/v1/customers/CUS-1/cards' => Http::response(cartaoMpSalvo('CARD-NOVO', '9999', 'master'), 201),
        'api.mercadopago.com/v1/customers/CUS-1/cards/CARD-VELHO' => Http::response([], 200),
    ]);
    $user = User::factory()->create(['credits' => 1000]); // acima do limite: trocar não dispara recarga
    recargaSaldoComCartao($user, 'inadimplente');
    actingAs($user);

    postJson(route('app.recarga.cartao.trocar'), ['token' => 'tok-novo'])->assertOk();

    $r = RecargaAutomatica::first();
    expect($r->mp_card_id)->toBe('CARD-NOVO');
    expect($r->cartao_final)->toBe('9999');
    expect($r->status)->toBe('ativa');
    Http::assertSent(fn ($req) => $req->method() === 'DELETE'
        && $req->url() === 'https://api.mercadopago.com/v1/customers/CUS-1/cards/CARD-VELHO');
});

it('trocar cartão sem recarga por saldo devolve 422 e não chama o MP', function () {
    Http::fake();
    $user = User::factory()->create();
    actingAs($user);

    postJson(route('app.recarga.cartao.trocar'), ['token' => 'tok'])->assertStatus(422);
    Http::assertNothingSent();
});

it('cancelar a recarga por saldo remove o cartão do MP e apaga os dados dele', function () {
    Http::fake(['api.mercadopago.com/v1/customers/CUS-1/cards/CARD-VELHO' => Http::response([], 200)]);
    $user = User::factory()->create();
    recargaSaldoComCartao($user);
    actingAs($user);

    postJson(route('app.recarga.cancelar'))->assertOk();

    $r = RecargaAutomatica::first();
    expect($r->status)->toBe('cancelada');
    expect($r->mp_card_id)->toBeNull();
    expect($r->cartao_final)->toBeNull();
    Http::assertSent(fn ($req) => $req->method() === 'DELETE');
});

it('a tela mostra só a recarga automática por saldo, sem a mensal', function () {
    $user = User::factory()->create();
    actingAs($user);

    $html = get('/app/saldo')->assertOk()->getContent();

    expect($html)->toContain('recarga-saldo-limite');
    expect($html)->not->toContain('Valor por mês');
    expect($html)->not->toContain('Auto top-up');
});

it('a tela mostra o cartão registrado ao lado da recarga ativa', function () {
    $user = User::factory()->create();
    recargaSaldoComCartao($user);
    actingAs($user);

    $html = get('/app/saldo')->assertOk()->getContent();

    expect($html)->toContain('Visa •••• 1234');
    expect($html)->toContain('vence 08/29');
    expect($html)->toContain('recarga-trocar-cartao');
});

it('editar muda limite e valor da recarga sem tocar no cartão nem no MP', function () {
    Http::fake();
    $user = User::factory()->create(['credits' => 1000]); // saldo acima do limite: editar não dispara recarga
    recargaSaldoComCartao($user);
    actingAs($user);

    postJson(route('app.recarga.valores'), ['valor' => 300, 'limite_creditos' => 100])->assertOk();

    $r = RecargaAutomatica::first();
    expect($r->limite_creditos)->toBe(100.0);
    expect($r->creditos)->toBe(300.0);
    expect($r->valor)->toEqual('300.00');
    expect($r->mp_card_id)->toBe('CARD-VELHO');
    Http::assertNothingSent();
});

it('editar aplica a regra do limite e o mínimo para cliente, e libera o admin', function () {
    $cliente = User::factory()->create();
    recargaSaldoComCartao($cliente);
    actingAs($cliente);
    postJson(route('app.recarga.valores'), ['valor' => 200, 'limite_creditos' => 200])->assertStatus(422);
    postJson(route('app.recarga.valores'), ['valor' => 5, 'limite_creditos' => 1])->assertStatus(422);

    $admin = User::factory()->create(['is_admin' => true]);
    recargaSaldoComCartao($admin);
    actingAs($admin);
    postJson(route('app.recarga.valores'), ['valor' => 2, 'limite_creditos' => 91])->assertOk();
    expect(RecargaAutomatica::where('user_id', $admin->id)->first()->creditos)->toBe(2.0);
});

it('editar sem recarga ligada devolve 422', function () {
    actingAs(User::factory()->create());

    postJson(route('app.recarga.valores'), ['valor' => 300, 'limite_creditos' => 100])->assertStatus(422);
});

it('a recarga ativa mostra o botão de editar valores', function () {
    $user = User::factory()->create();
    recargaSaldoComCartao($user);
    actingAs($user);

    expect(get('/app/saldo')->assertOk()->getContent())->toContain('recarga-editar');
});

it('editar o limite para acima do saldo atual já dispara a recarga', function () {
    Illuminate\Support\Facades\Bus::fake([App\Jobs\ProcessarAutoTopUpJob::class]);
    $user = User::factory()->create(['credits' => 150]);
    recargaSaldoComCartao($user)->update(['limite_creditos' => 100]);
    actingAs($user);

    postJson(route('app.recarga.valores'), ['valor' => 300, 'limite_creditos' => 120])->assertOk();
    Illuminate\Support\Facades\Bus::assertNotDispatched(App\Jobs\ProcessarAutoTopUpJob::class);

    postJson(route('app.recarga.valores'), ['valor' => 300, 'limite_creditos' => 200])->assertOk();
    Illuminate\Support\Facades\Bus::assertDispatched(App\Jobs\ProcessarAutoTopUpJob::class);
});

it('ativar com o saldo já abaixo do limite dispara a recarga na hora', function () {
    Illuminate\Support\Facades\Bus::fake([App\Jobs\ProcessarAutoTopUpJob::class]);
    Http::fake([
        'api.mercadopago.com/v1/customers/search*' => Http::response(['results' => [['id' => 'CUS-1']]], 200),
        'api.mercadopago.com/v1/customers/CUS-1/cards' => Http::response(cartaoMpSalvo('CARD-1'), 201),
    ]);
    $user = User::factory()->create(['credits' => 20]);
    actingAs($user);

    postJson(route('app.recarga.criar-saldo'), ['valor' => 200, 'limite_creditos' => 50, 'token' => 'tok'])->assertOk();

    Illuminate\Support\Facades\Bus::assertDispatched(App\Jobs\ProcessarAutoTopUpJob::class);
});

it('recusa imediata do MP pausa a recarga, solta a trava e avisa — não fica presa em andamento', function () {
    Illuminate\Support\Facades\Mail::fake();
    Http::fake([
        'api.mercadopago.com/v1/card_tokens' => Http::response(['id' => 'TOK-SALVO'], 201),
        'api.mercadopago.com/v1/payments' => Http::response(['message' => 'security_code_id can\'t be null', 'status' => 400, 'cause' => [['code' => 4033, 'description' => 'security_code_id can\'t be null']]], 400),
    ]);
    $user = User::factory()->create(['credits' => 10]);
    recargaSaldoComCartao($user)->update(['limite_creditos' => 50]);

    (new App\Jobs\ProcessarAutoTopUpJob($user->id))->handle();

    $r = RecargaAutomatica::first();
    expect($r->cobranca_em_andamento)->toBeFalse();
    expect($r->status)->toBe('inadimplente');
    expect(App\Models\MercadoPagoPayment::first()->status)->toBe('rejected');
    Illuminate\Support\Facades\Mail::assertQueued(App\Mail\RecargaAutomaticaPausada::class);
});
