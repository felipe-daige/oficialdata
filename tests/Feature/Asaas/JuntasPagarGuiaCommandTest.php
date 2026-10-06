<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * `juntas:pagar-guia` — o pagamento conduzido à mão do 1º pedido de junta. Sem `--confirmar` nada
 * sai da conta; com ele, valem as travas do `PagadorGuiaPix`.
 */
beforeEach(function () {
    Cache::flush();
    Http::preventStrayRequests();
    config([
        'services.asaas.ambiente' => 'sandbox',
        'services.asaas.api_key' => 'chave-prod',
        'services.asaas.api_key_sandbox' => 'chave-sandbox',
        'services.asaas.recebedores_guia' => ['18715615000160'],
    ]);
});

$fakeAsaas = function (float $valorQr = 16.74, string $statusPay = 'DONE') {
    Http::fake([
        '*/v3/finance/balance' => Http::response(['balance' => 50.0]),
        '*/v3/pix/qrCodes/decode' => Http::response([
            'value' => $valorQr, 'totalValue' => $valorQr, 'canBePaidWithDifferentValue' => false,
            'receiver' => ['name' => 'ESTADO DO ESPIRITO SANTO', 'cpfCnpj' => '18715615000160'],
        ]),
        '*/v3/pix/qrCodes/pay' => Http::response(['id' => 'tx-9', 'status' => $statusPay, 'value' => $valorQr]),
    ]);
};

it('sem --confirmar so simula: decodifica e NAO paga', function () use ($fakeAsaas) {
    $fakeAsaas();

    $this->artisan('juntas:pagar-guia', ['pix' => '000201PIX', 'valor' => '16.74'])
        ->expectsOutputToContain('Simulação')
        ->assertExitCode(0);

    Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/pay'));
});

it('com --confirmar paga pelo PagadorGuiaPix e reporta DONE', function () use ($fakeAsaas) {
    $fakeAsaas();

    $this->artisan('juntas:pagar-guia', ['pix' => '000201PIX', 'valor' => '16,74', '--confirmar' => true])
        ->expectsOutputToContain('DONE')
        ->assertExitCode(0);

    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v3/pix/qrCodes/pay') && (float) $r['value'] === 16.74);
    expect(Cache::get('asaas:guia:autorizada:tx-9'))->toMatchArray(['valor' => 16.74]);
});

it('com --confirmar NAO paga se o valor do QR diverge', function () use ($fakeAsaas) {
    $fakeAsaas(91.56);

    $this->artisan('juntas:pagar-guia', ['pix' => '000201PIX', 'valor' => '16.74', '--confirmar' => true])
        ->expectsOutputToContain('Recusado antes de pagar')
        ->assertExitCode(1);

    Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/pay'));
});

it('--producao usa a chave da conta real so neste processo', function () use ($fakeAsaas) {
    $fakeAsaas();

    $this->artisan('juntas:pagar-guia', ['pix' => '000201PIX', 'valor' => '16.74', '--producao' => true])
        ->expectsOutputToContain('producao')
        ->assertExitCode(0);

    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/decode') && $r->header('access_token')[0] === 'chave-prod');
});
