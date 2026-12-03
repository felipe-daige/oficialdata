<?php

use App\Actions\Asaas\CriarDepositoAsaas;
use App\Actions\Asaas\ProcessarCobrancaAsaas;
use App\Actions\Asaas\ProcessarDepositoAsaas;
use App\Models\AccountSubscription;
use App\Models\MercadoPagoPayment;
use App\Models\User;
use App\Services\Asaas\PrefixoReferencia;
use App\Services\Asaas\ReferenciaAssinatura;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * OficialData e Ficha usam a MESMA conta do Asaas com bancos separados: cada webhook recebe as
 * cobranças das duas, e os ids repetem. A referência diz de quem é (docs/produtos/ficha-do-imovel.md).
 */

beforeEach(function () {
    Http::preventStrayRequests();
    Notification::fake();
    config(['services.asaas.recebimento_ambiente' => 'producao', 'services.asaas.api_key' => 'x']);
});

function papelDeposito(): MercadoPagoPayment
{
    $u = User::factory()->create(['credits' => 0]);

    return MercadoPagoPayment::create(['user_id' => $u->id, 'gateway' => 'asaas', 'tipo' => 'avulso', 'pacote' => 'custom', 'status' => 'pending',
        'valor' => 100, 'creditos' => 100, 'idempotency_key' => uniqid()]);
}

it('na OficialData as referências continuam como sempre foram', function () {
    expect(PrefixoReferencia::com('deposito:5'))->toBe('deposito:5')
        ->and(ReferenciaAssinatura::montar(3, 'essencial', 'mensal'))->toBe('user:3|plano:essencial|ciclo:mensal')
        ->and(ReferenciaAssinatura::ler('user:3|plano:essencial|ciclo:mensal')['user_id'])->toBe(3);
});

it('na Ficha toda referência leva o prefixo e se lê de volta', function () {
    config(['app.papel' => 'ficha']);
    expect(PrefixoReferencia::com('deposito:5'))->toBe('ficha:deposito:5')
        ->and($ref = ReferenciaAssinatura::montar(3, 'ficha_corretor', 'mensal'))->toBe('ficha:user:3|plano:ficha_corretor|ciclo:mensal')
        ->and(ReferenciaAssinatura::ler($ref))->toMatchArray(['user_id' => 3, 'plano' => 'ficha_corretor', 'ciclo' => 'mensal'])
        ->and(ReferenciaAssinatura::montarOferta(3, 'x'))->toStartWith('ficha:user:3|oferta:x');
});

it('o depósito de um lado nunca credita o pagamento do outro com o mesmo número', function (string $papel, string $prefixoDeles, string $prefixoMeu) {
    config(['app.papel' => $papel]);
    $p = papelDeposito();
    $cobranca = fn (string $prefixo) => ['id' => 'pay_'.uniqid(), 'status' => 'RECEIVED', 'billingType' => 'PIX', 'value' => 100, 'externalReference' => $prefixo.'deposito:'.$p->id];

    expect(app(ProcessarDepositoAsaas::class)->execute($cobranca($prefixoDeles)))->toBeNull()
        ->and(app(SaldoService::class)->getBalance($p->user->fresh()))->toEqual(0.0);
    app(ProcessarDepositoAsaas::class)->execute($cobranca($prefixoMeu));
    expect(app(SaldoService::class)->getBalance($p->user->fresh()))->toEqual(100.0);
})->with([['oficialdata', 'ficha:', ''], ['ficha', '', 'ficha:']]);

it('a assinatura de um lado não dá plano ao usuário do outro com o mesmo número', function (string $papel, string $prefixoDeles) {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    config(['app.papel' => $papel]);
    $u = User::factory()->create();
    Http::fake([
        '*/v3/payments/pay_s' => Http::response(['id' => 'pay_s', 'subscription' => 'sub_x', 'status' => 'RECEIVED', 'billingType' => 'PIX', 'value' => 149]),
        '*/v3/subscriptions/sub_x' => Http::response(['id' => 'sub_x', 'externalReference' => $prefixoDeles.'user:'.$u->id.'|plano:ficha_corretor|ciclo:mensal']),
    ]);

    expect(app(ProcessarCobrancaAsaas::class)->execute('pay_s'))->toBeNull()
        ->and(AccountSubscription::where('asaas_subscription_id', 'sub_x')->exists())->toBeFalse();
})->with([['oficialdata', 'ficha:'], ['ficha', '']]);

it('a cobrança criada na Ficha sai com o prefixo', function () {
    config(['app.papel' => 'ficha']);
    $u = User::factory()->create(['cpf' => '52998224725', 'origem_cadastro' => 'ficha']);
    Http::fake([
        '*/v3/customers?*' => Http::response(['data' => []]), '*/v3/customers' => Http::response(['id' => 'cus_f']),
        '*/v3/payments' => Http::response(['id' => 'pay_f', 'status' => 'PENDING', 'billingType' => 'PIX']),
        '*/v3/payments/pay_f/pixQrCode' => Http::response(['success' => true, 'encodedImage' => 'QkFT', 'payload' => '00020101PIX']),
    ]);

    $p = app(CriarDepositoAsaas::class)->execute($u, 150.0, null, 'pix');
    Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/v3/payments') && $r['externalReference'] === 'ficha:deposito:'.$p->id);
});

it('nenhuma cobrança é criada com referência escrita à mão', function () {
    $soltas = collect(Symfony\Component\Finder\Finder::create()->files()->in(app_path())->name('*.php'))
        ->filter(fn ($f) => preg_match("/'externalReference'\s*=>\s*'/", $f->getContents()) === 1)->map->getFilename()->values()->all();
    expect($soltas)->toBe([]);
});
