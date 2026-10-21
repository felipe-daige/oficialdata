<?php

use App\Jobs\ProcessarAutoTopUpJob;
use App\Mail\RecargaAutomaticaPausada;
use App\Models\MercadoPagoPayment;
use App\Models\RecargaAutomatica;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Notifications\RecargaAutomaticaConfirmadaNotification;
use App\Services\Admin\ComercialParametroService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Recarga automática por saldo no Asaas (2026-10-16). O Mercado Pago recusou cobrar o cartão salvo
 * sem CVV; no Asaas o cartão vem da 1ª recarga paga com cartão na fatura (`creditCardToken`, preso
 * ao customer) e as seguintes saem pelo token, sem CVV — medido no sandbox (smokes.md).
 *
 * Contrato: docs/provedores/asaas/recarga-automatica.md.
 */
const TOKEN_WEBHOOK_RECARGA = 'tok-webhook-recarga-0123456789abcdefghijk';

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'services.asaas.recebimento_ambiente' => 'producao',
        'services.asaas.api_key' => 'chave-prod',
        'services.asaas.webhook_token' => TOKEN_WEBHOOK_RECARGA,
        'services.mercadopago.access_token' => 'TEST-token',
        'services.mercadopago.base_url' => 'https://api.mercadopago.com',
        'services.mercadopago.auto_topup.habilitado' => true,
    ]);
    app(ComercialParametroService::class)->definir('minimum_deposit', 50, null);
});

function recargaAsaasUsuario(array $a = []): User
{
    return User::factory()->create(array_replace(['cpf' => '24971563792', 'credits' => 0], $a));
}

/** @return array<string, mixed> */
function recargaAsaasCobranca(array $sobre = []): array
{
    return array_replace([
        'object' => 'payment', 'id' => 'pay_at', 'subscription' => null, 'customer' => 'cus_1',
        'value' => 100.0, 'billingType' => 'CREDIT_CARD', 'status' => 'CONFIRMED',
        'dueDate' => '2026-10-17', 'deleted' => false, 'refunds' => null,
        'creditCard' => ['creditCardNumber' => '8829', 'creditCardBrand' => 'MASTERCARD', 'creditCardToken' => 'tok-1'],
        'invoiceUrl' => 'https://www.asaas.com/i/at',
    ], $sobre);
}

function recargaAsaasAtivacao(User $user, float $valor = 100.0, float $limite = 20.0): MercadoPagoPayment
{
    return MercadoPagoPayment::create([
        'user_id' => $user->id, 'gateway' => 'asaas', 'tipo' => 'recarga_ativacao', 'pacote' => 'custom',
        'status' => 'pending', 'valor' => $valor, 'creditos' => $valor, 'idempotency_key' => 'k-'.uniqid(),
        'mp_payment_id' => 'pay_at',
        'payload' => ['recarga' => ['valor' => $valor, 'creditos' => $valor, 'pacote' => 'custom', 'limite' => $limite]],
    ]);
}

function recargaAsaasLigada(User $user, array $a = []): RecargaAutomatica
{
    return RecargaAutomatica::create(array_replace([
        'user_id' => $user->id, 'gatilho' => 'saldo', 'gateway' => 'asaas', 'status' => 'ativa',
        'limite_creditos' => 20, 'pacote' => 'custom', 'creditos' => 100, 'valor' => 100,
        'asaas_customer_id' => 'cus_1', 'asaas_card_token' => 'tok-1',
        'cartao_bandeira' => 'Mastercard', 'cartao_final' => '8829',
    ], $a));
}

function recargaAsaasWebhook(string $evento, string $id)
{
    return postJson('/api/asaas/webhook', ['event' => $evento, 'payment' => ['id' => $id]], ['asaas-access-token' => TOKEN_WEBHOOK_RECARGA]);
}

it('ativar abre a 1ª recarga no cartão pela fatura e não liga nada antes do pagamento', function () {
    $user = recargaAsaasUsuario();
    Http::fake([
        '*/v3/customers?*' => Http::response(['data' => [['id' => 'cus_1']]]),
        '*/v3/payments' => Http::response(['id' => 'pay_at', 'status' => 'PENDING', 'billingType' => 'CREDIT_CARD', 'invoiceUrl' => 'https://www.asaas.com/i/at']),
    ]);

    $r = actingAs($user)->postJson(route('app.recarga.criar-saldo'), ['valor' => 100, 'limite_creditos' => 20])->assertOk();

    $p = MercadoPagoPayment::sole();
    expect($p->gateway)->toBe('asaas')->and($p->tipo)->toBe('recarga_ativacao')->and($p->status)->toBe('pending')
        ->and((float) $p->valor)->toBe(100.0)->and((float) $p->creditos)->toBe(100.0)
        ->and($p->mp_payment_id)->toBe('pay_at')
        ->and((float) data_get($p->payload, 'recarga.limite'))->toBe(20.0);
    $r->assertJsonPath('invoice_url', 'https://www.asaas.com/i/at')
        ->assertJsonPath('status_url', route('app.pagamento.asaas.status', ['pagamento' => $p->id]));
    expect(RecargaAutomatica::count())->toBe(0);

    Http::assertSent(fn (Request $req) => $req->method() === 'POST' && str_ends_with($req->url(), '/v3/payments')
        && $req['billingType'] === 'CREDIT_CARD' && (float) $req['value'] === 100.0 && $req['customer'] === 'cus_1'
        && $req['externalReference'] === 'deposito:'.$p->id && ! isset($req['creditCard']) && ! isset($req['creditCardToken']));
});

it('ativar recusa recarga menor que o limite antes de chamar o Asaas', function () {
    $user = recargaAsaasUsuario();

    actingAs($user)->postJson(route('app.recarga.criar-saldo'), ['valor' => 50, 'limite_creditos' => 80])
        ->assertStatus(422)->assertJsonPath('error', 'A recarga precisa ser maior que o limite de saldo.');

    expect(MercadoPagoPayment::count())->toBe(0);
});

it('ativar no Asaas recusa recarga abaixo do mínimo do cartão, inclusive para admin', function () {
    // Medido em produção (2026-10-20): `400 invalid_value` "O valor mínimo para cobranças via
    // Cartão de Crédito é R$ 5,00." — o piso de R$ 1 do admin não vale no cartão do Asaas.
    $admin = recargaAsaasUsuario(['is_admin' => true]);

    actingAs($admin)->postJson(route('app.recarga.criar-saldo'), ['valor' => 1, 'limite_creditos' => 43])
        ->assertStatus(422)->assertJsonPath('error', 'No cartão, a recarga mínima é '.\App\Support\Dinheiro::brl(5).'.');

    expect(MercadoPagoPayment::count())->toBe(0);
});

it('editar recarga do Asaas para baixo do mínimo do cartão é recusado', function () {
    $admin = recargaAsaasUsuario(['is_admin' => true]);
    recargaAsaasLigada($admin);

    actingAs($admin)->postJson(route('app.recarga.valores'), ['valor' => 2, 'limite_creditos' => 1])
        ->assertStatus(422)->assertJsonPath('error', 'No cartão, a recarga mínima é '.\App\Support\Dinheiro::brl(5).'.');

    expect((float) RecargaAutomatica::sole()->valor)->toBe(100.0);
});

it('recusa do Asaas ao abrir a 1ª recarga vira mensagem na tela e não deixa pagamento pendente', function () {
    $user = recargaAsaasUsuario();
    Http::fake([
        '*/v3/customers?*' => Http::response(['data' => [['id' => 'cus_1']]]),
        '*/v3/payments' => Http::response(['errors' => [['code' => 'invalid_value', 'description' => 'Recusado pelo Asaas.']]], 400),
    ]);

    actingAs($user)->postJson(route('app.recarga.criar-saldo'), ['valor' => 100, 'limite_creditos' => 20])
        ->assertStatus(422)->assertJsonPath('error', 'Recusado pelo Asaas.');

    expect(MercadoPagoPayment::sole()->status)->toBe('rejected');
});

it('ativar sem CPF/CNPJ no cadastro usa o informado e grava no usuário', function () {
    $user = recargaAsaasUsuario(['cpf' => null, 'cnpj' => null]);
    Http::fake([
        '*/v3/customers?*' => Http::response(['data' => []]),
        '*/v3/customers' => Http::response(['id' => 'cus_novo']),
        '*/v3/payments' => Http::response(['id' => 'pay_at', 'status' => 'PENDING', 'invoiceUrl' => 'https://www.asaas.com/i/at']),
    ]);

    actingAs($user)->postJson(route('app.recarga.criar-saldo'), ['valor' => 100, 'limite_creditos' => 20, 'documento' => '249.715.637-92'])
        ->assertOk();

    expect($user->fresh()->cpf)->toBe('24971563792');
});

it('1ª recarga paga no cartão credita o saldo e liga a recarga com o token do Asaas', function () {
    Notification::fake();
    $user = recargaAsaasUsuario();
    $p = recargaAsaasAtivacao($user);
    Http::fake(['*/v3/payments/pay_at' => Http::response(recargaAsaasCobranca(['externalReference' => 'deposito:'.$p->id]))]);

    recargaAsaasWebhook('PAYMENT_CONFIRMED', 'pay_at')->assertOk();
    recargaAsaasWebhook('PAYMENT_CONFIRMED', 'pay_at')->assertOk(); // re-entrega

    expect((float) $user->fresh()->credits)->toBe(100.0)
        ->and(SaldoTransacao::where('user_id', $user->id)->where('type', 'purchase')->count())->toBe(1)
        ->and($p->fresh()->status)->toBe('approved');

    $r = RecargaAutomatica::sole();
    expect($r->user_id)->toBe($user->id)->and($r->gatilho)->toBe('saldo')->and($r->gateway)->toBe('asaas')
        ->and($r->status)->toBe('ativa')->and($r->asaas_customer_id)->toBe('cus_1')->and($r->asaas_card_token)->toBe('tok-1')
        ->and($r->cartao_final)->toBe('8829')->and($r->cartao_bandeira)->toBe('Mastercard')
        ->and((float) $r->limite_creditos)->toBe(20.0)->and((float) $r->valor)->toBe(100.0)->and((float) $r->creditos)->toBe(100.0)
        ->and($r->cobranca_em_andamento)->toBeFalse();

    actingAs($user)->getJson(route('app.pagamento.asaas.status', ['pagamento' => $p->id]))
        ->assertOk()->assertJsonPath('saldo_liberado', true)->assertJsonPath('recarga.ativada', true);
});

it('ativação no Asaas substitui a recarga legada do Mercado Pago sem chamar o MP', function () {
    Notification::fake();
    $user = recargaAsaasUsuario();
    RecargaAutomatica::create([
        'user_id' => $user->id, 'gatilho' => 'saldo', 'status' => 'ativa', 'limite_creditos' => 199,
        'pacote' => 'custom', 'creditos' => 200, 'valor' => 200,
        'mp_customer_id' => 'CUS-1', 'mp_card_id' => 'CARD-1', 'cartao_bandeira' => 'Master', 'cartao_final' => '9686', 'cartao_validade' => '05/30',
    ]);
    $p = recargaAsaasAtivacao($user);
    Http::fake([
        '*/v3/payments/pay_at' => Http::response(recargaAsaasCobranca(['externalReference' => 'deposito:'.$p->id])),
    ]);

    recargaAsaasWebhook('PAYMENT_CONFIRMED', 'pay_at')->assertOk();

    $r = RecargaAutomatica::sole();
    expect($r->gateway)->toBe('asaas')->and($r->asaas_card_token)->toBe('tok-1')
        ->and($r->mp_card_id)->toBeNull()->and($r->mp_customer_id)->toBeNull()
        ->and($r->cartao_final)->toBe('8829')->and($r->cartao_validade)->toBeNull()
        ->and((float) $r->limite_creditos)->toBe(20.0);
    Http::assertNotSent(fn (Request $req) => str_contains($req->url(), 'mercadopago'));
});

it('1ª recarga paga sem cartão de crédito credita o saldo mas não liga a recarga', function () {
    Notification::fake();
    $user = recargaAsaasUsuario();
    $p = recargaAsaasAtivacao($user);
    Http::fake(['*/v3/payments/pay_at' => Http::response(recargaAsaasCobranca([
        'externalReference' => 'deposito:'.$p->id, 'billingType' => 'DEBIT_CARD', 'creditCard' => null,
    ]))]);

    recargaAsaasWebhook('PAYMENT_RECEIVED', 'pay_at')->assertOk();

    expect((float) $user->fresh()->credits)->toBe(100.0)->and(RecargaAutomatica::count())->toBe(0);
    actingAs($user)->getJson(route('app.pagamento.asaas.status', ['pagamento' => $p->id]))
        ->assertOk()->assertJsonPath('saldo_liberado', true)->assertJsonPath('recarga.ativada', false);
});

it('recarga ligada no Asaas cobra pelo token, sem CVV, e o saldo entra na hora', function () {
    Notification::fake();
    $user = recargaAsaasUsuario(['credits' => 5]);
    $r = recargaAsaasLigada($user);
    Http::fake([
        '*/v3/payments' => fn (Request $req) => Http::response(recargaAsaasCobranca([
            'id' => 'pay_r1', 'externalReference' => $req['externalReference'], 'invoiceUrl' => null,
        ])),
        '*/v3/payments/pay_r1' => fn () => Http::response(recargaAsaasCobranca([
            'id' => 'pay_r1', 'externalReference' => 'deposito:'.MercadoPagoPayment::sole()->id,
        ])),
    ]);

    (new ProcessarAutoTopUpJob($user->id))->handle();

    Http::assertSent(fn (Request $req) => $req->method() === 'POST' && str_ends_with($req->url(), '/v3/payments')
        && $req['billingType'] === 'CREDIT_CARD' && $req['creditCardToken'] === 'tok-1' && $req['customer'] === 'cus_1'
        && (float) $req['value'] === 100.0 && ! isset($req['creditCard']) && ! isset($req['creditCardHolderInfo']));

    $p = MercadoPagoPayment::sole();
    expect($p->gateway)->toBe('asaas')->and($p->tipo)->toBe('auto_topup')->and($p->status)->toBe('approved')
        ->and($p->mp_payment_id)->toBe('pay_r1')->and($p->payment_method)->toBe('credit_card')
        ->and((float) $user->fresh()->credits)->toBe(105.0);
    $r->refresh();
    expect($r->status)->toBe('ativa')->and($r->cobranca_em_andamento)->toBeFalse()->and($r->ultima_cobranca_em)->not->toBeNull();
    Notification::assertSentTo($user, RecargaAutomaticaConfirmadaNotification::class);

    recargaAsaasWebhook('PAYMENT_CONFIRMED', 'pay_r1')->assertOk(); // o webhook chega depois: não credita de novo
    expect((float) $user->fresh()->credits)->toBe(105.0);
    Notification::assertSentToTimes($user, RecargaAutomaticaConfirmadaNotification::class, 1);
});

it('cartão recusado pausa a recarga, solta a trava e avisa por e-mail', function () {
    Mail::fake();
    $user = recargaAsaasUsuario(['credits' => 5]);
    $r = recargaAsaasLigada($user);
    Http::fake(['*/v3/payments' => Http::response(['errors' => [['code' => 'invalid_creditCard', 'description' => 'Transação não autorizada.']]], 400)]);

    (new ProcessarAutoTopUpJob($user->id))->handle();

    $p = MercadoPagoPayment::sole();
    expect($p->status)->toBe('rejected')->and($p->mp_payment_id)->toBeNull()->and($p->status_detail)->toBe('Transação não autorizada.')
        ->and((float) $user->fresh()->credits)->toBe(5.0);
    $r->refresh();
    expect($r->status)->toBe('inadimplente')->and($r->cobranca_em_andamento)->toBeFalse();
    Mail::assertQueued(RecargaAutomaticaPausada::class);
});

it('falha de comunicação não prende a recarga, e a cobrança que chegou a passar credita pelo webhook', function () {
    Mail::fake();
    Notification::fake();
    $user = recargaAsaasUsuario(['credits' => 5]);
    $r = recargaAsaasLigada($user);
    Http::fake([
        '*/v3/payments' => fn () => throw new ConnectionException('Operation timed out'),
        '*/v3/payments/pay_tarde' => fn () => Http::response(recargaAsaasCobranca([
            'id' => 'pay_tarde', 'externalReference' => 'deposito:'.MercadoPagoPayment::sole()->id,
        ])),
    ]);

    (new ProcessarAutoTopUpJob($user->id))->handle();

    expect(MercadoPagoPayment::sole()->status)->toBe('rejected')->and($r->fresh()->status)->toBe('inadimplente')
        ->and($r->fresh()->cobranca_em_andamento)->toBeFalse();

    recargaAsaasWebhook('PAYMENT_CONFIRMED', 'pay_tarde')->assertOk();

    $p = MercadoPagoPayment::sole();
    expect($p->status)->toBe('approved')->and($p->mp_payment_id)->toBe('pay_tarde')
        ->and((float) $user->fresh()->credits)->toBe(105.0)->and($r->fresh()->status)->toBe('ativa');
});

it('cobrança em análise mantém a trava até o webhook decidir', function () {
    Notification::fake();
    $user = recargaAsaasUsuario(['credits' => 5]);
    $r = recargaAsaasLigada($user);
    $status = 'AWAITING_RISK_ANALYSIS';
    Http::fake([
        '*/v3/payments' => fn (Request $req) => Http::response(recargaAsaasCobranca([
            'id' => 'pay_r2', 'status' => 'AWAITING_RISK_ANALYSIS', 'externalReference' => $req['externalReference'],
        ])),
        '*/v3/payments/pay_r2' => function () use (&$status) {
            return Http::response(recargaAsaasCobranca([
                'id' => 'pay_r2', 'status' => $status, 'externalReference' => 'deposito:'.MercadoPagoPayment::sole()->id,
            ]));
        },
    ]);

    (new ProcessarAutoTopUpJob($user->id))->handle();

    expect(MercadoPagoPayment::sole()->status)->toBe('pending')->and($r->fresh()->cobranca_em_andamento)->toBeTrue()
        ->and((float) $user->fresh()->credits)->toBe(5.0);

    $status = 'CONFIRMED';
    recargaAsaasWebhook('PAYMENT_CONFIRMED', 'pay_r2')->assertOk();

    expect((float) $user->fresh()->credits)->toBe(105.0)->and($r->fresh()->cobranca_em_andamento)->toBeFalse()
        ->and($r->fresh()->status)->toBe('ativa');
});

it('desligar a recarga do Asaas esquece o token sem chamar o Mercado Pago', function () {
    $user = recargaAsaasUsuario(['credits' => 500]);
    $r = recargaAsaasLigada($user);
    Http::fake();

    actingAs($user)->postJson(route('app.recarga.cancelar'))->assertOk();

    $r->refresh();
    expect($r->status)->toBe('cancelada')->and($r->asaas_card_token)->toBeNull()->and($r->cartao_final)->toBeNull();
    Http::assertNothingSent();
});

it('trocar o cartão no Asaas abre nova 1ª recarga com os valores atuais, sem mexer na recarga até pagar', function () {
    $user = recargaAsaasUsuario(['credits' => 500]);
    $r = recargaAsaasLigada($user, ['status' => 'inadimplente', 'valor' => 120, 'creditos' => 120, 'limite_creditos' => 30]);
    Http::fake([
        '*/v3/customers?*' => Http::response(['data' => [['id' => 'cus_1']]]),
        '*/v3/payments' => Http::response(['id' => 'pay_troca', 'status' => 'PENDING', 'invoiceUrl' => 'https://www.asaas.com/i/troca']),
    ]);

    actingAs($user)->postJson(route('app.recarga.cartao.trocar'))->assertOk()->assertJsonPath('invoice_url', 'https://www.asaas.com/i/troca');

    $p = MercadoPagoPayment::sole();
    expect($p->tipo)->toBe('recarga_ativacao')->and((float) $p->valor)->toBe(120.0)
        ->and((float) data_get($p->payload, 'recarga.limite'))->toBe(30.0);
    expect($r->fresh()->status)->toBe('inadimplente')->and($r->fresh()->asaas_card_token)->toBe('tok-1');
});

it('conciliação aplica a 1ª recarga paga cujo webhook se perdeu', function () {
    Notification::fake();
    $user = recargaAsaasUsuario();
    $p = recargaAsaasAtivacao($user);
    Http::fake(['*/v3/payments/pay_at' => Http::response(recargaAsaasCobranca(['externalReference' => 'deposito:'.$p->id]))]);

    $this->artisan('asaas:conciliar-assinaturas', ['--sem-aviso' => true])->assertSuccessful();

    expect((float) $user->fresh()->credits)->toBe(100.0)->and(RecargaAutomatica::sole()->asaas_card_token)->toBe('tok-1');
});

it('ativar sem o parâmetro gateway_recarga já abre a fatura do Asaas', function () {
    // Só Asaas desde 2026-10-20: a chave `gateway_recarga` deixou de existir.
    $user = recargaAsaasUsuario();
    Http::fake([
        '*/v3/customers?*' => Http::response(['data' => [['id' => 'cus_1']]]),
        '*/v3/payments' => Http::response(['id' => 'pay_at', 'status' => 'PENDING', 'billingType' => 'CREDIT_CARD', 'invoiceUrl' => 'https://www.asaas.com/i/at']),
    ]);

    actingAs($user)->postJson(route('app.recarga.criar-saldo'), ['valor' => 100, 'limite_creditos' => 20])
        ->assertOk()->assertJsonPath('invoice_url', 'https://www.asaas.com/i/at');
});

it('job ignora recarga legada do Mercado Pago sem chamar HTTP', function () {
    $user = recargaAsaasUsuario(['credits' => 5]);
    $r = recargaAsaasLigada($user, [
        'gateway' => 'mercadopago', 'asaas_customer_id' => null, 'asaas_card_token' => null,
        'mp_customer_id' => 'mp-cus', 'mp_card_id' => 'mp-card',
    ]);
    Http::fake();

    (new ProcessarAutoTopUpJob($user->id))->handle();

    Http::assertNothingSent();
    $r->refresh();
    expect($r->status)->toBe('ativa')->and($r->cobranca_em_andamento)->toBeFalse()
        ->and(MercadoPagoPayment::count())->toBe(0);
});

it('desligar a recarga legada do Mercado Pago não chama gateway nenhum', function () {
    $user = recargaAsaasUsuario(['credits' => 500]);
    $r = recargaAsaasLigada($user, [
        'gateway' => 'mercadopago', 'asaas_customer_id' => null, 'asaas_card_token' => null,
        'mp_customer_id' => 'mp-cus', 'mp_card_id' => 'mp-card',
    ]);
    Http::fake();

    actingAs($user)->postJson(route('app.recarga.cancelar'))->assertOk();

    Http::assertNothingSent();
    $r->refresh();
    expect($r->status)->toBe('cancelada')->and($r->mp_card_id)->toBeNull()->and($r->cartao_final)->toBeNull();
});

it('a tela de saldo no Asaas avisa que a 1ª recarga é paga agora, no cartão', function () {
    $user = recargaAsaasUsuario(['cpf' => null, 'cnpj' => null]);

    $html = actingAs($user)->get('/app/saldo')->assertOk()->getContent();

    expect($html)->toContain('id="recarga-asaas-aviso"')
        ->toContain('recarga-saldo-documento')
        ->toContain('a 1ª recarga é paga agora');
});

it('o e-mail da recarga automática não diz Mercado Pago', function () {
    $user = recargaAsaasUsuario();
    $html = (string) (new RecargaAutomaticaConfirmadaNotification('custom', 200.0, 'pay_x'))->toMail($user)->render();

    expect($html)->not->toContain('Mercado Pago')->toContain('Cartão de crédito');
});

it('não existe mais chave para escolher gateway de recebimento ou de recarga', function () {
    // Só Asaas desde 2026-10-20: voltar ao Mercado Pago não é mais uma linha no banco.
    expect(fn () => app(ComercialParametroService::class)->definir('gateway_recebimento', 'mercadopago', null))->toThrow(InvalidArgumentException::class)
        ->and(fn () => app(ComercialParametroService::class)->definir('gateway_recarga', 'mercadopago', null))->toThrow(InvalidArgumentException::class)
        ->and(class_exists(\App\Support\Pagamentos\GatewayRecebimento::class))->toBeFalse();
});
