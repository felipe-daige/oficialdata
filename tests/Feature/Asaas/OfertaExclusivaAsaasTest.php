<?php

use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\postJson;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Oferta exclusiva (preço negociado) pelo Asaas — 2026-10-15, 1ª = Brasil Salomão.
 *
 * Substitui o `preapproval_plan` próprio do Mercado Pago: o admin abre a assinatura no Asaas com o
 * valor do perfil de `config/ofertas.php` e manda a fatura ao cliente. O pedido (`oferta:{chave}`)
 * viaja no `externalReference`, e a 1ª cobrança paga assina o `personalizado` com as condições do
 * perfil, preservando exceções por fonte já negociadas e encerrando o prazo do piloto.
 */
const TOKEN_WEBHOOK_OFERTA = 'tok-webhook-oferta-0123456789abcdefghijkl';

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'services.asaas.recebimento_ambiente' => 'producao',
        'services.asaas.api_key' => 'chave-prod',
        'services.asaas.webhook_token' => TOKEN_WEBHOOK_OFERTA,
    ]);
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    (new Database\Seeders\PlanoPersonalizadoSeeder)->run();
});

function contaParceiroAsaas(): User
{
    $dona = User::factory()->create(['cnpj' => '44230464000160', 'empresa' => 'Brasil Salomão']);
    AccountSubscription::create([
        'user_id' => $dona->id,
        'subscription_plan_id' => SubscriptionPlan::where('codigo', 'personalizado')->value('id'),
        'status' => 'ativa', 'ciclo' => 'mensal', 'iniciada_em' => now()->subDays(10),
        'acordo_personalizado' => [
            'modo_consultas' => 'custo', 'termina_em' => now()->addDay()->toIso8601String(),
            'fontes' => ['cenprot_protestos' => ['modo' => 'fixo', 'valor' => 2.12]],
        ],
    ]);

    return $dona;
}

function fakeCobrancaOferta(User $dona, float $valor): void
{
    Http::fake([
        '*/v3/payments/pay_of' => Http::response([
            'id' => 'pay_of', 'subscription' => 'sub_of', 'status' => 'RECEIVED', 'billingType' => 'PIX',
            'value' => $valor, 'dueDate' => '2026-10-22', 'deleted' => false,
        ]),
        '*/v3/subscriptions/sub_of' => Http::response([
            'id' => 'sub_of', 'externalReference' => "user:{$dona->id}|oferta:parceiro_brasil_salomao|ciclo:mensal",
        ]),
    ]);
}

it('a 1ª fatura paga assina o Parceiro com as condições do perfil, sem prazo e com as exceções de antes', function () {
    $dona = contaParceiroAsaas();
    fakeCobrancaOferta($dona, 509.0);

    postJson('/api/asaas/webhook', ['event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_of']], ['asaas-access-token' => TOKEN_WEBHOOK_OFERTA])->assertOk();

    $sub = AccountSubscription::where('user_id', $dona->id)->sole();
    $acordo = $sub->acordo_personalizado;
    expect($sub->plan->codigo)->toBe('personalizado')
        ->and($sub->status)->toBe('ativa')
        ->and($sub->asaas_subscription_id)->toBe('sub_of')
        // Parceiro = Comercial da cota diária com 15% de desconto (09/12/2026).
        ->and($acordo['beneficios']['consultas_inclusas_dia'])->toBe(175)
        ->and($acordo['mensalidade_centavos'])->toBe(50900)
        ->and($acordo['termina_em'])->toBeNull()
        ->and($acordo['modo_consultas'])->toBe('normal')
        ->and($acordo['fontes']['cenprot_protestos']['valor'])->toBe(2.12)
        ->and($acordo['cobranca'])->toBe('asaas')
        ->and($sub->renova_em->toDateString())->toBe('2026-11-22');
});

it('valor pago diferente da mensalidade do perfil não assina a oferta', function () {
    $dona = contaParceiroAsaas();
    fakeCobrancaOferta($dona, 99.0);

    postJson('/api/asaas/webhook', ['event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_of']], ['asaas-access-token' => TOKEN_WEBHOOK_OFERTA])->assertOk();

    $sub = AccountSubscription::where('user_id', $dona->id)->sole();
    expect($sub->asaas_subscription_id)->toBeNull()
        ->and($sub->acordo_personalizado['termina_em'])->not->toBeNull();
});

it('asaas:oferta-exclusiva só simula sem --aplicar e, com ele, abre a assinatura no valor do perfil', function () {
    Carbon::setTestNow(Carbon::parse('2026-10-15 18:00:00'));
    $dona = contaParceiroAsaas();

    $this->artisan('asaas:oferta-exclusiva', ['user' => $dona->id, 'oferta' => 'parceiro_brasil_salomao'])
        ->expectsOutputToContain('R$ 509,00')
        ->assertSuccessful();
    Http::assertNothingSent();

    Http::fake([
        '*/v3/customers?*' => Http::response(['data' => []]),
        '*/v3/customers' => Http::response(['id' => 'cus_bs']),
        '*/v3/subscriptions' => Http::response(['id' => 'sub_bs']),
        '*/v3/subscriptions/sub_bs/payments*' => Http::response(['data' => [['id' => 'pay_bs', 'invoiceUrl' => 'https://www.asaas.com/i/bs']]]),
    ]);

    $this->artisan('asaas:oferta-exclusiva', ['user' => $dona->id, 'oferta' => 'parceiro_brasil_salomao', '--aplicar' => true])
        ->expectsOutputToContain('https://www.asaas.com/i/bs')
        ->assertSuccessful();

    Http::assertSent(fn ($req) => $req->method() === 'POST' && str_ends_with($req->url(), '/v3/customers')
        && $req['cpfCnpj'] === '44230464000160' && $req['name'] === 'Brasil Salomão');
    Http::assertSent(fn ($req) => $req->method() === 'POST' && str_ends_with($req->url(), '/v3/subscriptions')
        && (float) $req['value'] === 509.0 && $req['cycle'] === 'MONTHLY' && $req['billingType'] === 'UNDEFINED'
        && $req['nextDueDate'] === '2026-10-22'
        && $req['externalReference'] === "user:{$dona->id}|oferta:parceiro_brasil_salomao|ciclo:mensal");
    // Nada muda na conta até o pagamento.
    expect(AccountSubscription::where('user_id', $dona->id)->value('asaas_subscription_id'))->toBeNull();
});

it('recusa oferta que não existe em config/ofertas.php', function () {
    $dona = contaParceiroAsaas();

    $this->artisan('asaas:oferta-exclusiva', ['user' => $dona->id, 'oferta' => 'nao_existe', '--aplicar' => true])->assertFailed();
    Http::assertNothingSent();
});
