<?php

use App\Services\Consultas\Providers\EprocCertidoesProvider;
use App\Services\Consultas\Providers\EsajProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Protocolo direto via `RpaClient::protocolarEproc` e conferência pública por HTTP.
 *
 * 🟢 **Contrato de sucesso medido no envio real #7 (2026-09-29, pedido 2678909):** `200` com a
 * página "O seu pedido foi cadastrado com sucesso" e o `Número do Pedido` — fixture
 * `tjsp-protocolo-sucesso.html`, a página real com o titular do gov.br redigido. Só essa forma vira
 * `sucesso`; qualquer outra resposta do POST continua `fatal`, porque o pedido pode ter nascido e
 * reenviar duplicaria ato jurídico. Ver `docs/verticais/advocacia/certidoes-govbr-eproc.md` §4.2.3.
 */
beforeEach(function () {
    config()->set('consultas.providers.eproc_certidoes.portais.tjsp', 'https://certidoes.tjsp.jus.br');
    config()->set('consultas.providers.eproc_certidoes.portais.tjms', 'https://certidoes.tjms.jus.br');
    config()->set('consultas.providers.eproc_certidoes.pausa_ms', 0);
    config()->set('consultas.providers.eproc_certidoes.protocolo_direto', true);
});

it('slug desconhecido e tribunal sem portal são fatal, sem chamar RPA', function () {
    $mock = Mockery::mock(RpaClient::class);
    $mock->shouldNotReceive('protocolarEproc');
    $this->app->instance(RpaClient::class, $mock);

    $provider = new EprocCertidoesProvider;
    expect($provider->consultar('eproc-certidoes/tjsp/inexistente', [])->status)->toBe('fatal');
    expect($provider->consultar('eproc-certidoes/tjsc/pedido', [])->status)->toBe('fatal');
});

it('com o protocolo desligado nada chega ao RPA, mesmo com portal configurado', function () {
    config()->set('consultas.providers.eproc_certidoes.protocolo_direto', false);
    $mock = Mockery::mock(RpaClient::class);
    $mock->shouldNotReceive('protocolarEproc');
    $this->app->instance(RpaClient::class, $mock);

    $r = (new EprocCertidoesProvider)->consultar('eproc-certidoes/tjms/pedido', ['nome' => 'Fulano']);

    expect($r->status)->toBe('fatal')->and($r->billable)->toBeFalse();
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

    \App\Services\Rpa\SessaoEprocGovbr::registrarViva('tjsp', now()->addMinutes(40)->toIso8601String());

    $r = (new EprocCertidoesProvider)->consultar('eproc-certidoes/tjsp/pedido', ['nome' => 'Fulano']);

    // E a sessão fica marcada caída: no retry, `efetiva()` devolve o protocolo à revenda.
    expect($r->status)->toBe('retry')
        ->and(\App\Services\Rpa\SessaoEprocGovbr::viva('tjsp'))->toBeFalse();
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

function eprocProtocoloRpaDevolve(int $status, string $amostra): void
{
    $mock = Mockery::mock(RpaClient::class);
    $mock->shouldReceive('protocolarEproc')->once()->andReturn([
        'estado' => 'SUCESSO', 'tribunal' => 'tjsp',
        // 🔴 `respostaOrigem`, nunca `http` — ver docblock de `pedido()`.
        'respostaOrigem' => ['status' => $status, 'location' => null],
        'amostraResposta' => $amostra,
    ]);
    app()->instance(RpaClient::class, $mock);
}

it('🟢 a página real de pedido cadastrado vira sucesso com o número do pedido', function () {
    eprocProtocoloRpaDevolve(200, file_get_contents(base_path('tests/Fixtures/EprocCertidoes/tjsp-protocolo-sucesso.html')));

    $r = (new EprocCertidoesProvider)->consultar('eproc-certidoes/tjsp/pedido', [
        'nome' => 'F. D. D. SERVICOS LTDA', 'email' => 'certidoes-ab12cd34@oficialdata.com.br',
    ]);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['numero_pedido'])->toBe('2678909')
        // O endereço do pedido volta junto: é por ele que o ingestor reconhece a cópia do TJSP.
        ->and($r->raw['data'][0]['email_envio'])->toBe('certidoes-ab12cd34@oficialdata.com.br')
        ->and($r->raw['data'][0]['tipo_certidao'])->toBe('Comarcas e Turmas Recursais (Primeiro Grau) - Cível')
        ->and($r->billable)->toBeFalse()
        ->and($r->origemRespondeu)->toBeTrue();
});

it('🔴 resposta sem a frase de pedido cadastrado NUNCA vira sucesso — fatal, sem reenviar', function () {
    Log::spy();
    eprocProtocoloRpaDevolve(302, 'Pedido registrado, protocolo 999999');

    $r = (new EprocCertidoesProvider)->consultar('eproc-certidoes/tjsp/pedido', ['nome' => 'Fulano']);

    // O POST chegou no tribunal; classificar errado aqui arrisca reenviar (duplicar ato jurídico)
    // OU perder um protocolo de verdade sem avisar.
    expect($r->status)->toBe('fatal')
        ->and($r->mensagem)->toContain('confira manualmente')
        ->and($r->billable)->toBeFalse();
    Log::shouldHaveReceived('error')->once();
});

it('🔴 o 500 do próprio TJSP é fatal ambíguo — os envios #5/#6', function () {
    eprocProtocoloRpaDevolve(500, '<title>500 | Server Error</title><div>Server Error</div>');

    $r = (new EprocCertidoesProvider)->consultar('eproc-certidoes/tjsp/pedido', ['nome' => 'Fulano']);

    expect($r->status)->toBe('fatal')->and($r->mensagem)->toContain('confira manualmente');
});

it('🔴 página de sucesso SEM número de pedido é fatal — nunca sucesso sem correlação', function () {
    eprocProtocoloRpaDevolve(200, '<div>O seu pedido foi cadastrado com sucesso.</div>');

    $r = (new EprocCertidoesProvider)->consultar('eproc-certidoes/tjsp/pedido', ['nome' => 'Fulano']);

    expect($r->status)->toBe('fatal')->and($r->mensagem)->toContain('confira manualmente');
});

it('erro de validação do formulário é fatal e diz o que a origem recusou — nada foi protocolado', function () {
    // Forma dos envios #1–#3 (2026-09-22): o formulário volta com `alert-danger` listando os campos.
    eprocProtocoloRpaDevolve(200, '<div class="alert alert-danger"><ul><li>O cnpj informado não contém uma raiz de CNPJ válida.</li></ul></div>');

    $r = (new EprocCertidoesProvider)->consultar('eproc-certidoes/tjsp/pedido', ['nome' => 'Fulano']);

    expect($r->status)->toBe('fatal')
        ->and($r->mensagem)->toContain('O cnpj informado não contém uma raiz de CNPJ válida.')
        ->and($r->mensagem)->not->toContain('confira manualmente');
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

it('usa o agente do eproc só no TJSP e mantém o Chrome do TJMS no formulário e no download', function () {
    Http::fake(['*' => Http::response('<html>Em processamento</html>')]);
    $provider = new EprocCertidoesProvider;
    $chrome = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36';

    foreach (['tjsp', 'tjms'] as $tribunal) {
        $provider->consultar("eproc-certidoes/{$tribunal}/obter", [
            'numero_pedido' => '1234567', 'cpf' => '12345678901',
        ]);
    }

    expect(Http::recorded()->map(fn ($par) => [
        explode('?', $par[0]->url())[0], $par[0]->header('User-Agent'),
    ])->all())->toBe([
        ['https://certidoes.tjsp.jus.br/download', [EsajProvider::AGENTE_EPROC]],
        ['https://certidoes.tjsp.jus.br/certidao/download', [EsajProvider::AGENTE_EPROC]],
        ['https://certidoes.tjms.jus.br/download', [$chrome]],
        ['https://certidoes.tjms.jus.br/certidao/download', [$chrome]],
    ]);
});

it('falha de conexão no download dá retry e avisa só tribunal, caminho e classe da falha', function () {
    Log::spy();
    Http::fake(function (Request $request) {
        if (str_contains($request->url(), '/certidao/download?')) {
            throw new ConnectionException('cURL error 52: '.$request->url().' Cookie: sessao=privada');
        }

        return Http::response('Formulário');
    });

    $r = (new EprocCertidoesProvider)->consultar('eproc-certidoes/tjsp/obter', [
        'numero_pedido' => '7654321', 'cpf' => '12345678901',
    ]);

    expect($r->status)->toBe('retry')
        ->and($r->billable)->toBeFalse()
        ->and($r->origemRespondeu)->toBeFalse()
        ->and($r->mensagem)->toBe('O portal de certidões do eproc não respondeu ao download.');
    Log::shouldHaveReceived('warning')->once()->with('eproc: falha ao buscar certidão', [
        'tribunal' => 'tjsp', 'caminho' => '/certidao/download', 'falha' => ConnectionException::class,
    ]);
});
