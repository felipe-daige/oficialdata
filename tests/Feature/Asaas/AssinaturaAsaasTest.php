<?php

use App\Actions\Asaas\CriarAssinaturaAsaas;
use App\Models\AccountSubscription;
use App\Models\MercadoPagoPayment;
use App\Models\SaldoTransacao;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Assinatura recorrente pelo Asaas (2026-10-15).
 *
 * O cliente escolhe boleto, Pix ou cartão na fatura do Asaas (`billingType: UNDEFINED`); pago no
 * cartão, o Asaas guarda o cartão e cobra sozinho nos meses seguintes (medido no sandbox). Nada
 * muda na conta no checkout: o plano só troca quando a 1ª cobrança é paga, lida de volta na API.
 */
const TOKEN_WEBHOOK_ASAAS = 'tok-webhook-asaas-0123456789abcdefghij';

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'services.asaas.recebimento_ambiente' => 'producao',
        'services.asaas.api_key' => 'chave-prod',
        'services.asaas.webhook_token' => TOKEN_WEBHOOK_ASAAS,
    ]);
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    SubscriptionPlan::where('codigo', 'essencial')->update(['creditos_inclusos' => 35.00]);
});

function planoAsaas(string $codigo = 'essencial'): SubscriptionPlan
{
    return SubscriptionPlan::where('codigo', $codigo)->firstOrFail();
}

function referenciaAsaas(User $user, string $codigo = 'essencial', string $ciclo = 'mensal'): string
{
    return "user:{$user->id}|plano:{$codigo}|ciclo:{$ciclo}";
}

/** @return array<string, mixed> */
function cobrancaAsaas(array $sobre = []): array
{
    return array_replace([
        'object' => 'payment', 'id' => 'pay_1', 'subscription' => 'sub_1', 'customer' => 'cus_1',
        'value' => 49.0, 'netValue' => 47.54, 'billingType' => 'PIX', 'status' => 'RECEIVED',
        'dueDate' => '2026-10-18', 'paymentDate' => '2026-10-15', 'deleted' => false,
        'externalReference' => null, 'invoiceUrl' => 'https://www.asaas.com/i/1',
    ], $sobre);
}

function webhookAsaas(array $corpo, ?string $token = TOKEN_WEBHOOK_ASAAS)
{
    return postJson('/api/asaas/webhook', $corpo, $token === null ? [] : ['asaas-access-token' => $token]);
}

// ── Checkout ─────────────────────────────────────────────────────────────────────────────────

it('cria cliente e assinatura UNDEFINED com valor do catálogo e devolve a fatura', function () {
    Carbon::setTestNow(Carbon::parse('2026-10-15 15:00:00'));
    $user = User::factory()->create(['cpf' => null, 'cnpj' => null]);
    Http::fake([
        '*/v3/customers?*' => Http::response(['data' => [], 'totalCount' => 0]),
        '*/v3/customers' => Http::response(['id' => 'cus_novo']),
        '*/v3/subscriptions' => Http::response(['id' => 'sub_novo', 'status' => 'ACTIVE']),
        '*/v3/subscriptions/sub_novo/payments*' => Http::response(['data' => [cobrancaAsaas(['id' => 'pay_novo', 'status' => 'PENDING', 'invoiceUrl' => 'https://www.asaas.com/i/novo'])]]),
    ]);

    $r = app(CriarAssinaturaAsaas::class)->execute($user, 'essencial', 'mensal', '249.715.637-92');

    expect($r['invoice_url'])->toBe('https://www.asaas.com/i/novo')
        ->and($user->fresh()->cpf)->toBe('24971563792');
    Http::assertSent(fn ($req) => $req->method() === 'POST' && str_ends_with($req->url(), '/v3/customers')
        && $req['cpfCnpj'] === '24971563792' && $req['email'] === $user->email
        && $req->header('access_token')[0] === 'chave-prod' && str_starts_with($req->url(), 'https://api.asaas.com'));
    Http::assertSent(fn ($req) => $req->method() === 'POST' && str_ends_with($req->url(), '/v3/subscriptions')
        && $req['customer'] === 'cus_novo' && $req['billingType'] === 'UNDEFINED'
        && (float) $req['value'] === planoAsaas()->precoCentavos('mensal') / 100.0
        && $req['cycle'] === 'MONTHLY' && $req['nextDueDate'] === '2026-10-18'
        && $req['externalReference'] === referenciaAsaas($user));
    // Nada muda na conta antes do pagamento.
    expect(AccountSubscription::where('user_id', $user->id)->exists())->toBeFalse();
});

it('assinar pela tela abre a fatura do Asaas com o nome e o código do plano', function (string $codigo, string $nome, float $valor) {
    // Só Asaas desde 2026-10-20: nem o config legado nem o parâmetro do painel decidem mais.
    $user = User::factory()->create(['cpf' => '24971563792']);
    Http::fake([
        '*/v3/customers?*' => Http::response(['data' => [['id' => 'cus_1']]]),
        '*/v3/subscriptions' => Http::response(['id' => 'sub_novo', 'status' => 'ACTIVE']),
        '*/v3/subscriptions/sub_novo/payments*' => Http::response(['data' => [cobrancaAsaas(['id' => 'pay_novo', 'status' => 'PENDING', 'invoiceUrl' => 'https://www.asaas.com/i/novo'])]]),
    ]);

    actingAs($user)->postJson(route('app.assinatura.criar'), ['plano' => $codigo, 'ciclo' => 'mensal'])
        ->assertOk()->assertJsonPath('invoice_url', 'https://www.asaas.com/i/novo');
    Http::assertSent(fn ($req) => $req->method() === 'POST' && str_ends_with($req->url(), '/v3/subscriptions')
        && $req['description'] === "OficialData {$nome} (mensal)"
        && (float) $req['value'] === $valor
        && $req['externalReference'] === referenciaAsaas($user, $codigo));
})->with([['essencial', 'Essencial', 49.0], ['investigacao_ilimitado', 'Investigação 50', 199.0]]);

it('planos não carregam o SDK nem o Brick do Mercado Pago, e o anual caro sai pelo site', function () {
    $user = User::factory()->create(['cpf' => '24971563792']);

    $html = actingAs($user)->get('/app/planos')->assertOk()->getContent();

    expect($html)->toContain('id="assinatura-asaas-gerar"')
        ->not->toContain('sdk.mercadopago.com')
        ->not->toContain('assinatura-brick')
        ->not->toContain('__MP_TETO_CENTAVOS')
        ->not->toContain('Anual pelo');
});

it('reusa o cliente do Asaas achado pelo documento e cobra o anual como YEARLY sem teto', function () {
    $user = User::factory()->create(['cnpj' => '27363709000108']);
    Http::fake([
        '*/v3/customers?*' => Http::response(['data' => [['id' => 'cus_existente']], 'totalCount' => 1]),
        '*/v3/subscriptions' => Http::response(['id' => 'sub_ano']),
        '*/v3/subscriptions/sub_ano/payments*' => Http::response(['data' => [cobrancaAsaas(['subscription' => 'sub_ano'])]]),
    ]);

    app(CriarAssinaturaAsaas::class)->execute($user, 'corporativo', 'anual', null);

    Http::assertNotSent(fn ($req) => $req->method() === 'POST' && str_ends_with($req->url(), '/v3/customers'));
    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/v3/subscriptions') && $req['customer'] === 'cus_existente'
        && $req['cycle'] === 'YEARLY' && (float) $req['value'] === planoAsaas('corporativo')->precoCentavos('anual') / 100.0);
});

it('recusa plano não assinável e documento ausente ou inválido', function () {
    $user = User::factory()->create(['cpf' => null, 'cnpj' => null]);
    $criar = app(CriarAssinaturaAsaas::class);

    expect(fn () => $criar->execute($user, 'free', 'mensal', '24971563792'))->toThrow(RuntimeException::class, 'Plano não assinável')
        ->and(fn () => $criar->execute($user, 'essencial', 'mensal', null))->toThrow(RuntimeException::class, 'CPF ou CNPJ')
        ->and(fn () => $criar->execute($user, 'essencial', 'mensal', '11111111111'))->toThrow(RuntimeException::class, 'CPF ou CNPJ');
    Http::assertNothingSent();
});

it('POST /app/assinatura usa o Asaas quando a chave está ligada e devolve a fatura', function () {
    $user = User::factory()->create(['cpf' => '24971563792']);
    Http::fake([
        '*/v3/customers?*' => Http::response(['data' => [['id' => 'cus_1']]]),
        '*/v3/subscriptions' => Http::response(['id' => 'sub_1']),
        '*/v3/subscriptions/sub_1/payments*' => Http::response(['data' => [cobrancaAsaas(['status' => 'PENDING'])]]),
    ]);

    actingAs($user)->postJson('/app/assinatura', ['plano' => 'essencial', 'ciclo' => 'mensal'])
        ->assertOk()->assertJsonPath('invoice_url', 'https://www.asaas.com/i/1');
});

// ── Webhook ──────────────────────────────────────────────────────────────────────────────────

it('recusa webhook sem o token certo', function () {
    webhookAsaas(['event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_1']], null)->assertUnauthorized();
    webhookAsaas(['event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_1']], 'errado')->assertUnauthorized();
    config(['services.asaas.webhook_token' => '']);
    webhookAsaas(['event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_1']], '')->assertUnauthorized();
    Http::assertNothingSent();
});

it('1ª cobrança paga assina a conta, concede o 1º mês como compra e é idempotente', function () {
    $user = User::factory()->create();
    Http::fake([
        '*/v3/payments/pay_1' => Http::response(cobrancaAsaas()),
        '*/v3/subscriptions/sub_1' => Http::response(['id' => 'sub_1', 'externalReference' => referenciaAsaas($user), 'status' => 'ACTIVE']),
    ]);

    Illuminate\Support\Facades\Notification::fake();

    // O corpo do webhook é só o gatilho: valor e status vêm da API.
    $corpo = ['event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_1', 'status' => 'FORJADO', 'value' => 1]];
    webhookAsaas($corpo)->assertOk();
    webhookAsaas($corpo)->assertOk();

    Illuminate\Support\Facades\Notification::assertSentToTimes($user, App\Notifications\AssinaturaRenovadaNotification::class, 1);

    $sub = AccountSubscription::where('user_id', $user->id)->firstOrFail();
    expect($sub->status)->toBe('ativa')
        ->and($sub->asaas_subscription_id)->toBe('sub_1')
        ->and($sub->plan->codigo)->toBe('essencial')
        ->and($sub->ciclo)->toBe('mensal')
        ->and($sub->renova_em->toDateString())->toBe('2026-11-18')
        ->and(SaldoTransacao::where('user_id', $user->id)->where('type', 'purchase')->sum('amount'))->toEqual(35.0)
        // O 2º webhook da mesma cobrança não concede nada, de tipo nenhum.
        ->and(SaldoTransacao::where('user_id', $user->id)->count())->toBe(1);

    $pagamento = MercadoPagoPayment::where('mp_payment_id', 'pay_1')->sole();
    expect($pagamento->gateway)->toBe('asaas')
        ->and($pagamento->status)->toBe('approved')
        ->and($pagamento->status_detail)->toBe('RECEIVED')
        ->and($pagamento->payment_method)->toBe('pix')
        ->and((float) $pagamento->valor)->toBe(49.0)
        ->and($pagamento->tipo)->toBe('subscription')
        ->and($pagamento->account_subscription_id)->toBe($sub->id);
});

it('preserva a primeira fatura e a renovação do Integrador pelo valor contratado', function (string $ciclo, string $cycle, float $valor) {
    $user = User::factory()->create();
    Http::fake([
        '*/v3/subscriptions/sub_1' => Http::response([
            'externalReference' => referenciaAsaas($user, 'integrador', $ciclo),
            'value' => $valor, 'cycle' => $cycle,
        ]),
        '*/v3/payments/pay_1' => Http::response(cobrancaAsaas(['value' => $valor])),
        '*/v3/payments/pay_2' => Http::response(cobrancaAsaas(['id' => 'pay_2', 'value' => $valor])),
    ]);

    foreach (['pay_1', 'pay_2'] as $id) {
        webhookAsaas(['event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => $id]])->assertOk();
        expect((float) MercadoPagoPayment::where('mp_payment_id', $id)->sole()->valor)->toBe($valor);
    }

    expect($user->subscription()->sole()->plan->codigo)->toBe('integrador');
})->with([['mensal', 'MONTHLY', 97.0], ['anual', 'YEARLY', 1164.0]]);

it('não assina quando o valor pago diverge do preço do plano', function () {
    $user = User::factory()->create();
    Http::fake([
        '*/v3/payments/pay_1' => Http::response(cobrancaAsaas(['value' => 10.0])),
        '*/v3/subscriptions/sub_1' => Http::response(['id' => 'sub_1', 'externalReference' => referenciaAsaas($user)]),
    ]);

    webhookAsaas(['event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_1']])->assertOk();

    expect(AccountSubscription::where('user_id', $user->id)->exists())->toBeFalse()
        ->and(SaldoTransacao::where('user_id', $user->id)->exists())->toBeFalse();
});

it('renovação paga mantém ativa e avança renova_em pelo vencimento, sem conceder saldo', function () {
    $user = User::factory()->create();
    $sub = AccountSubscription::create([
        'user_id' => $user->id, 'subscription_plan_id' => planoAsaas()->id, 'status' => 'inadimplente',
        'ciclo' => 'mensal', 'iniciada_em' => now()->subMonth(), 'renova_em' => '2026-11-18', 'asaas_subscription_id' => 'sub_1',
    ]);
    Http::fake(['*/v3/payments/pay_2' => Http::response(cobrancaAsaas(['id' => 'pay_2', 'dueDate' => '2026-11-18', 'billingType' => 'CREDIT_CARD', 'status' => 'CONFIRMED']))]);

    webhookAsaas(['event' => 'PAYMENT_CONFIRMED', 'payment' => ['id' => 'pay_2']])->assertOk();

    expect($sub->fresh()->status)->toBe('ativa')
        ->and($sub->fresh()->renova_em->toDateString())->toBe('2026-12-18')
        ->and(SaldoTransacao::where('user_id', $user->id)->exists())->toBeFalse()
        ->and(MercadoPagoPayment::where('mp_payment_id', 'pay_2')->value('payment_method'))->toBe('credit_card');
});

it('cobrança vencida deixa a assinatura inadimplente', function () {
    $user = User::factory()->create();
    $sub = AccountSubscription::create([
        'user_id' => $user->id, 'subscription_plan_id' => planoAsaas()->id, 'status' => 'ativa',
        'ciclo' => 'mensal', 'asaas_subscription_id' => 'sub_1',
    ]);
    Http::fake(['*/v3/payments/pay_3' => Http::response(cobrancaAsaas(['id' => 'pay_3', 'status' => 'OVERDUE', 'billingType' => 'BOLETO']))]);

    webhookAsaas(['event' => 'PAYMENT_OVERDUE', 'payment' => ['id' => 'pay_3']])->assertOk();

    expect($sub->fresh()->status)->toBe('inadimplente')
        ->and(MercadoPagoPayment::where('mp_payment_id', 'pay_3')->value('status'))->toBe('overdue');
});

it('1ª cobrança vencida de checkout abandonado remove a assinatura no Asaas', function () {
    $user = User::factory()->create();
    Http::fake([
        '*/v3/payments/pay_1' => Http::response(cobrancaAsaas(['status' => 'OVERDUE'])),
        '*/v3/subscriptions/sub_1' => Http::sequence()
            ->push(['id' => 'sub_1', 'externalReference' => referenciaAsaas($user)])
            ->push(['deleted' => true, 'id' => 'sub_1']),
    ]);

    webhookAsaas(['event' => 'PAYMENT_OVERDUE', 'payment' => ['id' => 'pay_1']])->assertOk();

    Http::assertSent(fn ($req) => $req->method() === 'DELETE' && str_ends_with($req->url(), '/v3/subscriptions/sub_1'));
    expect(AccountSubscription::where('user_id', $user->id)->exists())->toBeFalse();
});

it('troca de plano só acontece no pagamento, com proration, e remove a assinatura antiga', function () {
    Carbon::setTestNow(Carbon::parse('2026-10-15 00:00:00'));
    SubscriptionPlan::where('codigo', 'profissional')->update(['creditos_inclusos' => 60.00]);
    $user = User::factory()->create();
    $sub = AccountSubscription::create([
        'user_id' => $user->id, 'subscription_plan_id' => planoAsaas('essencial')->id, 'status' => 'ativa',
        'ciclo' => 'mensal', 'iniciada_em' => '2026-10-01', 'ultimo_grant_em' => '2026-10-01', 'proximo_grant_em' => '2026-10-31',
        'asaas_subscription_id' => 'sub_velha',
    ]);
    $valor = planoAsaas('profissional')->precoCentavos('mensal') / 100;
    Http::fake([
        '*/v3/payments/pay_9' => Http::response(cobrancaAsaas(['id' => 'pay_9', 'subscription' => 'sub_nova', 'value' => $valor])),
        '*/v3/subscriptions/sub_nova' => Http::response(['id' => 'sub_nova', 'externalReference' => referenciaAsaas($user, 'profissional')]),
        '*/v3/subscriptions/sub_velha' => Http::response(['deleted' => true]),
    ]);

    webhookAsaas(['event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_9']])->assertOk();

    $sub->refresh();
    expect($sub->plan->codigo)->toBe('profissional')
        ->and($sub->status)->toBe('ativa')
        ->and($sub->asaas_subscription_id)->toBe('sub_nova')
        ->and($sub->proration_pendente)->toBeNull()
        // 16 dos 30 dias do ciclo restavam: R$ 60 × 16/30, pela proration (nunca o mês cheio).
        ->and(SaldoTransacao::where('user_id', $user->id)->where('type', 'subscription_proration')->sum('amount'))->toEqual(32.0)
        ->and(SaldoTransacao::where('user_id', $user->id)->where('type', 'purchase')->exists())->toBeFalse();
    Http::assertSent(fn ($req) => $req->method() === 'DELETE' && str_ends_with($req->url(), '/v3/subscriptions/sub_velha'));
});

it('assinatura removida no Asaas cancela a conta vinculada', function () {
    $user = User::factory()->create();
    $sub = AccountSubscription::create([
        'user_id' => $user->id, 'subscription_plan_id' => planoAsaas()->id, 'status' => 'ativa',
        'ciclo' => 'mensal', 'asaas_subscription_id' => 'sub_1',
    ]);

    webhookAsaas(['event' => 'SUBSCRIPTION_DELETED', 'subscription' => ['id' => 'sub_1']])->assertOk();

    expect($sub->fresh()->status)->toBe('cancelada');
});

it('evento sem assinatura (cobrança avulsa) é ignorado com 200', function () {
    Http::fake(['*/v3/payments/pay_avulso' => Http::response(cobrancaAsaas(['id' => 'pay_avulso', 'subscription' => null]))]);

    webhookAsaas(['event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_avulso']])->assertOk();

    expect(MercadoPagoPayment::count())->toBe(0);
});

// ── Cancelamento e conciliação ───────────────────────────────────────────────────────────────

it('cancelar pela tela remove a assinatura no Asaas', function () {
    $user = User::factory()->create();
    $sub = AccountSubscription::create([
        'user_id' => $user->id, 'subscription_plan_id' => planoAsaas()->id, 'status' => 'ativa',
        'ciclo' => 'mensal', 'asaas_subscription_id' => 'sub_1',
    ]);
    Http::fake(['*/v3/subscriptions/sub_1' => Http::response(['deleted' => true, 'id' => 'sub_1'])]);

    actingAs($user)->postJson('/app/assinatura/cancelar')->assertOk();

    expect($sub->fresh()->status)->toBe('cancelada');
    Http::assertSent(fn ($req) => $req->method() === 'DELETE' && str_ends_with($req->url(), '/v3/subscriptions/sub_1'));
});

it('conciliação processa as cobranças das assinaturas vinculadas', function () {
    $user = User::factory()->create();
    $sub = AccountSubscription::create([
        'user_id' => $user->id, 'subscription_plan_id' => planoAsaas('escritorio')->id, 'status' => 'ativa',
        'ciclo' => 'mensal', 'asaas_subscription_id' => 'sub_jose',
    ]);
    $cobranca = cobrancaAsaas(['id' => 'pay_jose', 'subscription' => 'sub_jose', 'value' => 297.0, 'dueDate' => '2026-10-15']);
    Http::fake([
        '*/v3/subscriptions/sub_jose/payments*' => Http::response(['data' => [$cobranca], 'hasMore' => false]),
        '*/v3/payments/pay_jose' => Http::response($cobranca),
    ]);

    Illuminate\Support\Facades\Notification::fake();
    $this->artisan('asaas:conciliar-assinaturas', ['--sem-aviso' => true])->assertSuccessful();
    Illuminate\Support\Facades\Notification::assertNothingSent();

    expect(MercadoPagoPayment::where('mp_payment_id', 'pay_jose')->value('status'))->toBe('approved')
        ->and($sub->fresh()->renova_em->toDateString())->toBe('2026-11-15');
});

// ── Tela ─────────────────────────────────────────────────────────────────────────────────────

it('a tela de planos abre a fatura do Asaas e pede o documento que falta', function () {
    $semDoc = User::factory()->create(['cpf' => null, 'cnpj' => null]);

    $html = actingAs($semDoc)->get('/app/planos')->assertOk()->getContent();
    expect($html)->toContain('id="assinatura-documento"')
        ->toContain('Pix, boleto ou cartão')
        ->toContain('id="assinatura-asaas-gerar"')
        ->not->toContain('id="assinatura-brick"')
        ->not->toContain('sdk.mercadopago.com');

    $comDoc = User::factory()->create(['cpf' => '24971563792']);
    expect(actingAs($comDoc)->get('/app/planos')->getContent())->not->toContain('id="assinatura-documento"');
});

it('sem token no .env, o webhook aceita o token derivado da APP_KEY', function () {
    config(['services.asaas.webhook_token' => null]);
    $derivado = App\Services\Asaas\TokenWebhook::valor();

    expect(strlen($derivado))->toBeGreaterThanOrEqual(32);
    webhookAsaas(['event' => 'ACCOUNT_STATUS_UPDATED'], $derivado)->assertOk()->assertJsonPath('status', 'ignorado');
    webhookAsaas(['event' => 'ACCOUNT_STATUS_UPDATED'], 'od_errado')->assertUnauthorized();
});
