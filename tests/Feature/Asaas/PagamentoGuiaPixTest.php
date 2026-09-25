<?php

use App\Services\Asaas\GuiaRecusada;
use App\Services\Asaas\PagadorGuiaPix;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Pagamento da guia estadual (DUA-ES / DAE-MG) pelo QR Pix, via Asaas.
 *
 * 🔴 Dinheiro sai da NOSSA conta e a junta não devolve pagamento feito errado. Por isso o QR é
 * decodificado antes e só é pago se valor e recebedor baterem com o que o robô espera — e o webhook
 * de validação da Asaas só aprova o que este serviço autorizou.
 */
beforeEach(function () {
    Cache::flush();
    Http::preventStrayRequests();
    config([
        'services.asaas.ambiente' => 'sandbox',
        'services.asaas.api_key_sandbox' => 'chave-teste',
        'services.asaas.recebedores_guia' => ['18715615000160'],
        'services.asaas.token_validacao' => 'tok-validacao',
    ]);
});

$decodificado = fn (float $valor = 91.56, string $cnpj = '18715615000160') => [
    'payload' => 'PIX-PAYLOAD', 'type' => 'DYNAMIC', 'value' => $valor, 'totalValue' => $valor,
    'canBePaidWithDifferentValue' => false,
    'receiver' => ['name' => 'ESTADO DE MINAS GERAIS', 'cpfCnpj' => $cnpj],
];

it('paga o QR quando valor e recebedor batem, e autoriza a transacao para o webhook', function () use ($decodificado) {
    Http::fake([
        '*/v3/pix/qrCodes/decode' => Http::response($decodificado()),
        '*/v3/pix/qrCodes/pay' => Http::response(['id' => 'tx-1', 'status' => 'AWAITING_REQUEST', 'value' => 91.56]),
    ]);

    $tx = app(PagadorGuiaPix::class)->pagar('PIX-PAYLOAD', 91.56, 'guia jucemg lote 1');

    expect($tx['id'])->toBe('tx-1');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v3/pix/qrCodes/pay')
        && $r['qrCode']['payload'] === 'PIX-PAYLOAD' && (float) $r['value'] === 91.56
        && $r->header('access_token')[0] === 'chave-teste');
    expect(Cache::get('asaas:guia:autorizada:tx-1'))->toMatchArray(['valor' => 91.56]);
});

it('NAO paga se o valor da guia diverge do esperado', function () use ($decodificado) {
    Http::fake(['*/v3/pix/qrCodes/decode' => Http::response($decodificado(95.00))]);

    expect(fn () => app(PagadorGuiaPix::class)->pagar('PIX-PAYLOAD', 91.56, 'x'))
        ->toThrow(GuiaRecusada::class, 'valor');
    Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/pay'));
});

it('NAO paga se o recebedor nao esta na lista de orgaos', function () use ($decodificado) {
    Http::fake(['*/v3/pix/qrCodes/decode' => Http::response($decodificado(91.56, '11222333000181'))]);

    expect(fn () => app(PagadorGuiaPix::class)->pagar('PIX-PAYLOAD', 91.56, 'x'))
        ->toThrow(GuiaRecusada::class, 'recebedor');
    Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/pay'));
});

it('NAO paga QR que aceita valor livre (nao e guia)', function () use ($decodificado) {
    Http::fake(['*/v3/pix/qrCodes/decode' => Http::response([...$decodificado(), 'canBePaidWithDifferentValue' => true])]);

    expect(fn () => app(PagadorGuiaPix::class)->pagar('PIX-PAYLOAD', 91.56, 'x'))->toThrow(GuiaRecusada::class);
});

it('sem chave configurada, recusa antes de chamar a Asaas', function () {
    config(['services.asaas.api_key_sandbox' => '']);
    expect(fn () => app(PagadorGuiaPix::class)->pagar('PIX-PAYLOAD', 91.56, 'x'))->toThrow(GuiaRecusada::class, 'chave');
    Http::assertNothingSent();
});

// ---------------------------------------------------------------- webhook de validação de saque

$validar = fn (array $corpo, string $token = 'tok-validacao') => test()
    ->withHeader('asaas-access-token', $token)
    ->postJson('/api/asaas/validacao-saque', $corpo);

it('aprova so o PIX_QR_CODE que o robo autorizou, com o mesmo valor', function () use ($validar) {
    Cache::put('asaas:guia:autorizada:tx-1', ['valor' => 91.56, 'referencia' => 'x'], 3600);

    $validar(['type' => 'PIX_QR_CODE', 'pixQrCode' => ['id' => 'tx-1', 'value' => 91.56]])
        ->assertOk()->assertExactJson(['status' => 'APPROVED']);

    // Mesmo id com valor diferente: recusa.
    $validar(['type' => 'PIX_QR_CODE', 'pixQrCode' => ['id' => 'tx-1', 'value' => 9156]])
        ->assertOk()->assertJson(['status' => 'REFUSED']);
});

it('recusa pagamento que ninguem autorizou, e todo outro tipo de saque', function () use ($validar) {
    $validar(['type' => 'PIX_QR_CODE', 'pixQrCode' => ['id' => 'tx-desconhecida', 'value' => 10]])->assertJson(['status' => 'REFUSED']);
    $validar(['type' => 'TRANSFER', 'transfer' => ['id' => 'x', 'value' => 10]])->assertJson(['status' => 'REFUSED']);
    $validar(['type' => 'BILL', 'bill' => ['id' => 'x', 'value' => 10]])->assertJson(['status' => 'REFUSED']);
});

it('recusa sem o token do header — e com token vazio no config', function () use ($validar) {
    Cache::put('asaas:guia:autorizada:tx-1', ['valor' => 91.56, 'referencia' => 'x'], 3600);
    $validar(['type' => 'PIX_QR_CODE', 'pixQrCode' => ['id' => 'tx-1', 'value' => 91.56]], 'errado')->assertStatus(401);

    config(['services.asaas.token_validacao' => '']);
    $validar(['type' => 'PIX_QR_CODE', 'pixQrCode' => ['id' => 'tx-1', 'value' => 91.56]], '')->assertStatus(401);
});

it('aceita o token do sandbox e o de producao, cada painel com o seu', function () use ($validar) {
    config(['services.asaas.token_validacao' => 'tok-prod', 'services.asaas.token_validacao_sandbox' => 'tok-sandbox']);
    Cache::put('asaas:guia:autorizada:tx-1', ['valor' => 91.56, 'referencia' => 'x'], 3600);
    $corpo = ['type' => 'PIX_QR_CODE', 'pixQrCode' => ['id' => 'tx-1', 'value' => 91.56]];

    $validar($corpo, 'tok-prod')->assertJson(['status' => 'APPROVED']);
    $validar($corpo, 'tok-sandbox')->assertJson(['status' => 'APPROVED']);
    $validar($corpo, 'tok-validacao')->assertStatus(401);
});
