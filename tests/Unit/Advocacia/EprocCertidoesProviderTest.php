<?php

use App\Services\Consultas\Providers\EprocCertidoesProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Log;

/**
 * Branch `pedido` do `EprocCertidoesProvider` — protocolo direto via `RpaClient::protocolarEproc`.
 *
 * 🔴 **Nenhum envio real aconteceu até 2026-09-22** — o contrato de resposta de sucesso/erro do
 * `POST /processaCertidao` não foi medido. Por isso mesmo com `estado=SUCESSO` do RPA (a chamada
 * funcionou, o POST chegou e voltou), o provider devolve `fatal`: pode já ter protocolado de
 * verdade, e reenviar arriscaria duplicar um ato jurídico. Ver
 * `docs/verticais/advocacia/certidoes-govbr-eproc.md` §3.4.
 */
beforeEach(function () {
    config()->set('consultas.providers.eproc_certidoes.portais.tjsp', 'https://certidoes.tjsp.jus.br');
});

it('slug desconhecido e tribunal sem portal são fatal, sem chamar RPA', function () {
    $mock = Mockery::mock(RpaClient::class);
    $mock->shouldNotReceive('protocolarEproc');
    $this->app->instance(RpaClient::class, $mock);

    $provider = new EprocCertidoesProvider;
    expect($provider->consultar('eproc-certidoes/tjsp/inexistente', [])->status)->toBe('fatal');
    expect($provider->consultar('eproc-certidoes/tjms/pedido', [])->status)->toBe('fatal');
});

it('RPA inalcançável vira retry, nunca fatal — pode não ter chegado a enviar nada', function () {
    $mock = Mockery::mock(RpaClient::class);
    $mock->shouldReceive('protocolarEproc')->once()->andThrow(new \Illuminate\Http\Client\ConnectionException('recusou'));
    $this->app->instance(RpaClient::class, $mock);

    $r = (new EprocCertidoesProvider)->consultar('eproc-certidoes/tjsp/pedido', ['nome' => 'Fulano']);

    expect($r->status)->toBe('retry')->and($r->billable)->toBeFalse();
});

it('sessão expirada (nada foi enviado) vira retry — recuperavel true', function () {
    $mock = Mockery::mock(RpaClient::class);
    $mock->shouldReceive('protocolarEproc')->once()->andReturn([
        'estado' => 'FALHA', 'codigo' => 'SESSAO_EXPIRADA',
        'mensagem' => 'sem sessão viva; refaça o login humano via VNC antes de protocolar',
        'recuperavel' => true,
    ]);
    $this->app->instance(RpaClient::class, $mock);

    $r = (new EprocCertidoesProvider)->consultar('eproc-certidoes/tjsp/pedido', ['nome' => 'Fulano']);

    expect($r->status)->toBe('retry');
});

it('falha marcada não-recuperável (recuperavel=false) vira fatal, não retenta às cegas', function () {
    Log::spy();
    $mock = Mockery::mock(RpaClient::class);
    $mock->shouldReceive('protocolarEproc')->once()->andReturn([
        'estado' => 'FALHA', 'codigo' => 'SESSAO_EXPIRADA',
        'mensagem' => 'sessão caiu durante o envio; ESTADO DO PEDIDO É DESCONHECIDO, confira manualmente antes de repetir',
        'recuperavel' => false,
    ]);
    $this->app->instance(RpaClient::class, $mock);

    $r = (new EprocCertidoesProvider)->consultar('eproc-certidoes/tjsp/pedido', ['nome' => 'Fulano']);

    expect($r->status)->toBe('fatal')->and($r->mensagem)->toContain('ESTADO DO PEDIDO É DESCONHECIDO');
    Log::shouldHaveReceived('warning')->once();
});

it('🔴 RPA responde SUCESSO mas o provider NUNCA inventa veredito — fatal até o contrato ser medido', function () {
    Log::spy();
    $mock = Mockery::mock(RpaClient::class);
    $mock->shouldReceive('protocolarEproc')->once()->andReturn([
        'estado' => 'SUCESSO', 'tribunal' => 'tjsp',
        // 🔴 `respostaOrigem`, nunca `http` — ver docblock de `pedido()`.
        'respostaOrigem' => ['status' => 302, 'location' => '/pedidoCertidao'],
        'amostraResposta' => 'Pedido registrado, protocolo 999999',
    ]);
    $this->app->instance(RpaClient::class, $mock);

    $r = (new EprocCertidoesProvider)->consultar('eproc-certidoes/tjsp/pedido', ['nome' => 'Fulano']);

    // Nunca 'sucesso': o POST provavelmente chegou no tribunal, e classificar errado aqui
    // arrisca reenviar (duplicar ato jurídico) OU perder um protocolo de verdade sem avisar.
    expect($r->status)->toBe('fatal')->and($r->billable)->toBeFalse();
    Log::shouldHaveReceived('info')->once();
});

it('repassa tribunal e campos crus pro RpaClient, sem reformatar', function () {
    $mock = Mockery::mock(RpaClient::class);
    $mock->shouldReceive('protocolarEproc')
        ->once()
        ->with('tjsp', ['nome' => 'Fulano', 'cnpj' => '63112970000107', 'modelo' => ['1']])
        ->andReturn(['estado' => 'SUCESSO', 'respostaOrigem' => ['status' => 200], 'amostraResposta' => '']);
    $this->app->instance(RpaClient::class, $mock);

    (new EprocCertidoesProvider)->consultar('eproc-certidoes/tjsp/pedido', [
        'nome' => 'Fulano', 'cnpj' => '63112970000107', 'modelo' => ['1'],
    ]);
});
