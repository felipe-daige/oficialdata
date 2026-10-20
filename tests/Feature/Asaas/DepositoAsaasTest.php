<?php

use App\Models\MercadoPagoPayment;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Notifications\CompraConfirmadaNotification;
use App\Notifications\CompraEstornadaAdmin;
use App\Services\Admin\ComercialParametroService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Depósito avulso de saldo pelo Asaas (fase 2 da migração, 2026-10-15).
 *
 * Uma cobrança `UNDEFINED`: o QR Pix aparece na nossa tela e a mesma cobrança abre a página do
 * Asaas para boleto ou cartão. O saldo entra UMA vez, quando a cobrança é relida paga na API; estorno
 * e chargeback tiram o saldo, como no Mercado Pago.
 */
const TOKEN_WEBHOOK_DEPOSITO = 'tok-webhook-deposito-0123456789abcdefghij';

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'services.asaas.recebimento_ambiente' => 'producao',
        'services.asaas.api_key' => 'chave-prod',
        'services.asaas.webhook_token' => TOKEN_WEBHOOK_DEPOSITO,
    ]);
    app(ComercialParametroService::class)->definir('gateway_recebimento', 'asaas', null);
    app(ComercialParametroService::class)->definir('minimum_deposit', 50, null);
});

/** @return array<string, mixed> */
function cobrancaDeposito(MercadoPagoPayment $p, array $sobre = []): array
{
    return array_replace([
        'object' => 'payment', 'id' => 'pay_dep', 'subscription' => null, 'customer' => 'cus_1',
        'value' => (float) $p->valor, 'billingType' => 'PIX', 'status' => 'RECEIVED',
        'dueDate' => '2026-10-16', 'deleted' => false, 'refunds' => null,
        'externalReference' => 'deposito:'.$p->id, 'invoiceUrl' => 'https://www.asaas.com/i/dep',
    ], $sobre);
}

function depositoPendente(User $user, float $valor = 100.0): MercadoPagoPayment
{
    return MercadoPagoPayment::create([
        'user_id' => $user->id, 'gateway' => 'asaas', 'tipo' => 'avulso', 'pacote' => 'custom',
        'status' => 'pending', 'valor' => $valor, 'creditos' => $valor, 'idempotency_key' => 'k-'.uniqid(),
        'mp_payment_id' => 'pay_dep',
    ]);
}

function webhookDeposito(string $evento, string $id = 'pay_dep')
{
    return postJson('/api/asaas/webhook', ['event' => $evento, 'payment' => ['id' => $id]], ['asaas-access-token' => TOKEN_WEBHOOK_DEPOSITO]);
}

it('gera a cobrança UNDEFINED com QR Pix e página do Asaas, valor validado no backend', function () {
    $user = User::factory()->create(['cpf' => null, 'cnpj' => null]);
    Http::fake([
        '*/v3/customers?*' => Http::response(['data' => []]),
        '*/v3/customers' => Http::response(['id' => 'cus_novo']),
        '*/v3/payments' => Http::response(['id' => 'pay_novo', 'status' => 'PENDING', 'billingType' => 'UNDEFINED', 'invoiceUrl' => 'https://www.asaas.com/i/novo']),
        '*/v3/payments/pay_novo/pixQrCode' => Http::response(['success' => true, 'encodedImage' => 'QkFTRTY0', 'payload' => '00020101PIX', 'expirationDate' => '2027-10-16 23:59:59']),
    ]);

    $r = actingAs($user)->postJson('/app/pagamento/asaas', ['amount' => 100, 'documento' => '249.715.637-92'])->assertOk();

    $p = MercadoPagoPayment::sole();
    expect($p->gateway)->toBe('asaas')->and($p->tipo)->toBe('avulso')->and($p->status)->toBe('pending')
        ->and((float) $p->valor)->toBe(100.0)->and((float) $p->creditos)->toBe(100.0)
        ->and($p->mp_payment_id)->toBe('pay_novo')->and($p->credited_at)->toBeNull();
    $r->assertJsonPath('point_of_interaction.transaction_data.qr_code', '00020101PIX')
        ->assertJsonPath('point_of_interaction.transaction_data.qr_code_base64', 'QkFTRTY0')
        ->assertJsonPath('invoice_url', 'https://www.asaas.com/i/novo')
        ->assertJsonPath('status_url', route('app.pagamento.asaas.status', ['pagamento' => $p->id]));
    Http::assertSent(fn ($req) => $req->method() === 'POST' && str_ends_with($req->url(), '/v3/payments')
        && $req['billingType'] === 'UNDEFINED' && (float) $req['value'] === 100.0 && $req['customer'] === 'cus_novo'
        && $req['externalReference'] === 'deposito:'.$p->id);
});

it('forma pix gera cobrança PIX com o QR na tela', function () {
    $user = User::factory()->create(['cpf' => '24971563792']);
    Http::fake([
        '*/v3/customers?*' => Http::response(['data' => [['id' => 'cus_1']]]),
        '*/v3/payments' => Http::response(['id' => 'pay_pix', 'status' => 'PENDING', 'billingType' => 'PIX', 'invoiceUrl' => 'https://www.asaas.com/i/pix']),
        '*/v3/payments/pay_pix/pixQrCode' => Http::response(['success' => true, 'encodedImage' => 'QkFTRTY0', 'payload' => '00020101PIX']),
    ]);

    actingAs($user)->postJson('/app/pagamento/asaas', ['amount' => 100, 'forma' => 'pix'])->assertOk()
        ->assertJsonPath('point_of_interaction.transaction_data.qr_code', '00020101PIX');

    Http::assertSent(fn ($req) => $req->method() === 'POST' && str_ends_with($req->url(), '/v3/payments') && $req['billingType'] === 'PIX');
});

it('forma cartao gera cobrança CREDIT_CARD sem pedir QR Pix e devolve a página do cartão', function () {
    $user = User::factory()->create(['cpf' => '24971563792']);
    Http::fake([
        '*/v3/customers?*' => Http::response(['data' => [['id' => 'cus_1']]]),
        '*/v3/payments' => Http::response(['id' => 'pay_cc', 'status' => 'PENDING', 'billingType' => 'CREDIT_CARD', 'invoiceUrl' => 'https://www.asaas.com/i/cc']),
    ]);

    actingAs($user)->postJson('/app/pagamento/asaas', ['amount' => 100, 'forma' => 'cartao'])->assertOk()
        ->assertJsonPath('invoice_url', 'https://www.asaas.com/i/cc')
        ->assertJsonPath('point_of_interaction.transaction_data.qr_code', null);

    Http::assertSent(fn ($req) => $req->method() === 'POST' && str_ends_with($req->url(), '/v3/payments') && $req['billingType'] === 'CREDIT_CARD');
    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'pixQrCode'));
});

it('forma boleto gera cobrança BOLETO com a linha digitável e o PDF, sem QR Pix', function () {
    $user = User::factory()->create(['cpf' => '24971563792']);
    // Formato medido no sandbox em 2026-10-16.
    Http::fake([
        '*/v3/customers?*' => Http::response(['data' => [['id' => 'cus_1']]]),
        '*/v3/payments' => Http::response(['id' => 'pay_bol', 'status' => 'PENDING', 'billingType' => 'BOLETO',
            'invoiceUrl' => 'https://www.asaas.com/i/bol', 'bankSlipUrl' => 'https://www.asaas.com/b/pdf/bol']),
        '*/v3/payments/pay_bol/identificationField' => Http::response(['identificationField' => '46191110000000000000013607210013616020000005000',
            'nossoNumero' => '13607210', 'barCode' => '46196160200000050001110000000000001360721001']),
    ]);

    actingAs($user)->postJson('/app/pagamento/asaas', ['amount' => 100, 'forma' => 'boleto'])->assertOk()
        ->assertJsonPath('boleto.linha_digitavel', '46191110000000000000013607210013616020000005000')
        ->assertJsonPath('boleto.pdf_url', 'https://www.asaas.com/b/pdf/bol')
        ->assertJsonPath('point_of_interaction.transaction_data.qr_code', null);

    Http::assertSent(fn ($req) => $req->method() === 'POST' && str_ends_with($req->url(), '/v3/payments') && $req['billingType'] === 'BOLETO');
    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'pixQrCode'));
});

it('boleto sem a linha digitável ainda entrega o PDF', function () {
    $user = User::factory()->create(['cpf' => '24971563792']);
    Http::fake([
        '*/v3/customers?*' => Http::response(['data' => [['id' => 'cus_1']]]),
        '*/v3/payments' => Http::response(['id' => 'pay_bol', 'status' => 'PENDING', 'billingType' => 'BOLETO',
            'invoiceUrl' => 'https://www.asaas.com/i/bol', 'bankSlipUrl' => 'https://www.asaas.com/b/pdf/bol']),
        '*/v3/payments/pay_bol/identificationField' => Http::response(['errors' => [['code' => 'x']]], 400),
    ]);

    actingAs($user)->postJson('/app/pagamento/asaas', ['amount' => 100, 'forma' => 'boleto'])->assertOk()
        ->assertJsonPath('boleto.linha_digitavel', null)
        ->assertJsonPath('boleto.pdf_url', 'https://www.asaas.com/b/pdf/bol');
});

it('recusa forma de pagamento desconhecida sem chamar o Asaas', function () {
    $user = User::factory()->create(['cpf' => '24971563792']);
    // Fakes completos: sem a validação a cobrança sairia — o 422 não pode vir de request barrada.
    Http::fake([
        '*/v3/customers?*' => Http::response(['data' => [['id' => 'cus_1']]]),
        '*/v3/payments' => Http::response(['id' => 'pay_x', 'status' => 'PENDING', 'invoiceUrl' => 'https://www.asaas.com/i/x']),
        '*/v3/payments/pay_x/pixQrCode' => Http::response(['success' => true, 'encodedImage' => 'QkFTRTY0', 'payload' => '00020101PIX']),
    ]);

    actingAs($user)->postJson('/app/pagamento/asaas', ['amount' => 100, 'forma' => 'cheque'])->assertStatus(422);

    expect(MercadoPagoPayment::count())->toBe(0);
    Http::assertNothingSent();
});

it('recusa depósito abaixo do mínimo sem chamar o Asaas', function () {
    $user = User::factory()->create(['cpf' => '24971563792']);

    actingAs($user)->postJson('/app/pagamento/asaas', ['amount' => 49.99])->assertStatus(422);

    expect(MercadoPagoPayment::count())->toBe(0);
    Http::assertNothingSent();
});

it('cobrança paga credita o saldo uma vez só e manda o recibo uma vez', function () {
    Notification::fake();
    $user = User::factory()->create();
    $p = depositoPendente($user);
    Http::fake(['*/v3/payments/pay_dep' => Http::response(cobrancaDeposito($p))]);

    webhookDeposito('PAYMENT_RECEIVED')->assertOk();
    webhookDeposito('PAYMENT_RECEIVED')->assertOk();

    $p->refresh();
    expect($p->status)->toBe('approved')->and($p->credited_at)->not->toBeNull()->and($p->payment_method)->toBe('pix')
        ->and(SaldoTransacao::where('user_id', $user->id)->where('type', 'purchase')->sum('amount'))->toEqual(100.0)
        ->and(SaldoTransacao::where('user_id', $user->id)->count())->toBe(1)
        ->and((float) $user->fresh()->credits)->toBe(100.0);
    Notification::assertSentToTimes($user, CompraConfirmadaNotification::class, 1);
});

it('acha o depósito pelo externalReference mesmo sem o id da cobrança gravado', function () {
    $user = User::factory()->create();
    $p = depositoPendente($user);
    $p->update(['mp_payment_id' => null]);
    Http::fake(['*/v3/payments/pay_dep' => Http::response(cobrancaDeposito($p, ['billingType' => 'CREDIT_CARD', 'status' => 'CONFIRMED']))]);

    webhookDeposito('PAYMENT_CONFIRMED')->assertOk();

    expect($p->fresh()->mp_payment_id)->toBe('pay_dep')
        ->and($p->fresh()->payment_method)->toBe('credit_card')
        ->and((float) $user->fresh()->credits)->toBe(100.0);
});

it('estorno tira o saldo creditado, avisa os admins e não tira duas vezes', function () {
    Notification::fake();
    $admin = User::factory()->create(['is_admin' => true]);
    $user = User::factory()->create();
    $p = depositoPendente($user);
    Http::fake(['*/v3/payments/pay_dep' => Http::sequence()
        ->push(cobrancaDeposito($p))
        ->push(cobrancaDeposito($p, ['status' => 'REFUNDED']))
        ->push(cobrancaDeposito($p, ['status' => 'REFUNDED']))]);

    webhookDeposito('PAYMENT_RECEIVED')->assertOk();
    webhookDeposito('PAYMENT_REFUNDED')->assertOk();
    webhookDeposito('PAYMENT_REFUNDED')->assertOk();

    expect($p->fresh()->status)->toBe('refunded')
        ->and(SaldoTransacao::where('user_id', $user->id)->where('type', 'purchase_refund')->sum('amount'))->toEqual(-100.0)
        ->and((float) $user->fresh()->credits)->toBe(0.0);
    Notification::assertSentToTimes($admin, CompraEstornadaAdmin::class, 1);
});

it('cobrança avulsa que não é depósito nosso é ignorada', function () {
    Http::fake(['*/v3/payments/pay_outra' => Http::response(['id' => 'pay_outra', 'subscription' => null, 'status' => 'RECEIVED', 'value' => 10, 'externalReference' => 'oficialdata-user-1-qualquer'])]);

    webhookDeposito('PAYMENT_RECEIVED', 'pay_outra')->assertOk();

    expect(MercadoPagoPayment::count())->toBe(0);
});

it('o status do depósito Asaas mostra o comprovante depois do crédito', function () {
    $user = User::factory()->create();
    $p = depositoPendente($user);
    Http::fake(['*/v3/payments/pay_dep' => Http::response(cobrancaDeposito($p))]);
    webhookDeposito('PAYMENT_RECEIVED')->assertOk();

    actingAs($user)->getJson(route('app.pagamento.asaas.status', ['pagamento' => $p->id]))->assertOk()
        ->assertJsonPath('saldo_liberado', true)
        ->assertJsonPath('comprovante.forma', 'Pix')
        ->assertJsonPath('comprovante.referencia', 'pay_dep');

    // Conta alheia não lê.
    actingAs(User::factory()->create())->getJson(route('app.pagamento.asaas.status', ['pagamento' => $p->id]))->assertNotFound();
});

it('o checkout de saldo é só Asaas, mesmo sem o parâmetro de gateway', function () {
    // Mercado Pago removido em 2026-10-20: não existe mais chave para voltar a ele.
    app(ComercialParametroService::class)->resetar('gateway_recebimento');
    $user = User::factory()->create(['cpf' => null, 'cnpj' => null]);

    $html = actingAs($user)->get('/app/checkout/custom?amount=100')->assertOk()->getContent();
    expect($html)->toContain('id="ck-asaas-gerar"')
        ->toContain('id="ck-asaas-documento"')
        ->toContain('Asaas')
        ->not->toContain('sdk.mercadopago.com')
        ->not->toContain('Mercado Pago')
        ->not->toContain('paymentBrick_container');
});

it('rota de pagamento do Mercado Pago não existe mais', function () {
    $user = User::factory()->create(['cpf' => '24971563792']);
    Http::fake();

    $status = actingAs($user)->postJson('/app/pagamento/mercado-pago', ['pacote' => 'custom', 'amount' => 100])->status();

    expect($status)->toBeIn([404, 405]);
    Http::assertNothingSent();
});

it('a assinatura também segue o gateway do painel, sem depender do config', function () {
    config(['services.asaas.assinatura' => false]);
    $user = User::factory()->create(['cpf' => '24971563792']);

    expect(actingAs($user)->get('/app/planos')->getContent())->toContain('id="assinatura-asaas-gerar"');

    app(ComercialParametroService::class)->definir('gateway_recebimento', 'mercadopago', null);
    expect(actingAs($user)->get('/app/planos')->getContent())->toContain('id="assinatura-brick"');
});

it('a conciliação diária também credita depósito pago cujo webhook se perdeu', function () {
    $user = User::factory()->create();
    $p = depositoPendente($user);
    Http::fake(['*/v3/payments/pay_dep' => Http::response(cobrancaDeposito($p))]);

    $this->artisan('asaas:conciliar-assinaturas')->assertSuccessful();

    expect($p->fresh()->status)->toBe('approved')
        ->and((float) $user->fresh()->credits)->toBe(100.0);

    // Depósito antigo demais (abandonado) não é mais consultado.
    $velho = MercadoPagoPayment::create([
        'user_id' => $user->id, 'gateway' => 'asaas', 'tipo' => 'avulso', 'pacote' => 'custom', 'status' => 'pending',
        'valor' => 50, 'creditos' => 50, 'idempotency_key' => 'k-velho', 'mp_payment_id' => 'pay_velho',
    ]);
    $velho->forceFill(['created_at' => now()->subDays(20)])->save();
    $this->artisan('asaas:conciliar-assinaturas')->assertSuccessful();
    Http::assertNotSent(fn ($req) => str_ends_with($req->url(), '/v3/payments/pay_velho'));
});
