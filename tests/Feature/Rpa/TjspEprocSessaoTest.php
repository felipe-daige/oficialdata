<?php

use App\Services\Rpa\RpaClient;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    \Illuminate\Support\Facades\Notification::fake();
    \Illuminate\Support\Facades\Cache::flush();
    \Illuminate\Support\Facades\Storage::fake('local');
    config(['rpa.vigilancia.raiz_app' => \Illuminate\Support\Facades\Storage::disk('local')->path('raiz-app'),
        'consultas.certificado_a1.caminho' => '', 'consultas.certificado_a1.senha' => '']);
    config(['rpa.token' => 'token-de-teste', 'rpa.base_url' => 'http://rpa:3000']);
    Http::preventStrayRequests();
});

it('importa pelo CDP local sem enviar senha nem cookies em argumento', function () {
    Http::fake(['rpa:3000/tjsp-eproc/sessao/importar' => Http::response([
        'estado' => 'SUCESSO', 'sessao' => ['expiraEm' => '2026-09-20T01:00:00Z'],
    ])]);

    $this->artisan('tjsp-eproc:sessao-importar', ['--tribunal' => 'tjsc', '--porta' => '9222'])
        ->expectsOutputToContain('Sessão importada e conferida: TJSC')->assertSuccessful();
    // Importar já libera o protocolo direto — sem esperar a próxima manutenção.
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-09-20T00:30:00Z'));
    expect(\App\Services\Rpa\SessaoEprocGovbr::viva('tjsc'))->toBeTrue();
    Http::assertSent(fn ($r) => $r->url() === 'http://rpa:3000/tjsp-eproc/sessao/importar'
        && $r->hasHeader('Authorization', 'Bearer token-de-teste')
        && $r->data() === ['tribunal' => 'tjsc', 'porta' => 9222]);
    Http::assertSentCount(1);
});

it('importa jar JSON de arquivo, sem imprimir o segredo', function (bool $envelope) {
    $cookies = [['name' => 'certidao_session', 'value' => 'segredo-jar', 'domain' => 'certidoes.tjsp.jus.br', 'path' => '/', 'expires' => -1]];
    $arquivo = tempnam(sys_get_temp_dir(), 'eproc-');
    file_put_contents($arquivo, json_encode($envelope ? ['cookies' => $cookies] : $cookies));
    Http::fake(['rpa:3000/*' => Http::response(['estado' => 'SUCESSO'])]);
    try {
        $this->artisan('tjsp-eproc:sessao-importar', ['--arquivo' => $arquivo])
            ->doesntExpectOutputToContain('segredo-jar')->assertSuccessful();
        Http::assertSent(fn ($r) => $r->data() === ['tribunal' => 'tjsp', 'cookies' => $cookies]);
    } finally {
        unlink($arquivo);
    }
})->with([true, false]);

it('recusa entrada inválida antes de chamar RPA', function (array $opcoes) {
    Http::fake();
    $this->artisan('tjsp-eproc:sessao-importar', $opcoes)->assertFailed();
    Http::assertNothingSent();
})->with([
    [['--tribunal' => '../onr', '--porta' => '9222']],
    [['--porta' => 'https://externo']],
    [['--porta' => '65536']],
    [['--porta' => '9222', '--arquivo' => '/tmp/irrelevante']],
    [['--arquivo' => '/arquivo-que-nao-existe.json']],
]);

it('não aceita arquivo que não é jar JSON', function () {
    $arquivo = tempnam(sys_get_temp_dir(), 'eproc-');
    file_put_contents($arquivo, 'certidao_session=segredo');
    Http::fake();
    try {
        $this->artisan('tjsp-eproc:sessao-importar', ['--arquivo' => $arquivo])->assertFailed();
        Http::assertNothingSent();
    } finally {
        unlink($arquivo);
    }
});

it('cookie recusado não aparece em saída e não dispara retry', function () {
    Http::fake(['rpa:3000/*' => Http::response([
        'estado' => 'FALHA', 'codigo' => 'SESSAO_EXPIRADA', 'mensagem' => 'segredo-na-origem',
    ], 500)]);
    $this->artisan('tjsp-eproc:sessao-importar', ['--porta' => '9222'])
        ->expectsOutputToContain('SESSAO_EXPIRADA')->doesntExpectOutputToContain('segredo-na-origem')->assertFailed();
    Http::assertSentCount(1);
});

it('mantém TJSP/TJSC por padrão até homologar TJMS', function () {
    Http::fake(['rpa:3000/*' => Http::response(['estado' => 'SUCESSO', 'semSessao' => true])]);
    $this->artisan('tjsp-eproc:sessao-manter')->expectsOutputToContain('TJSP: sem sessão')
        ->expectsOutputToContain('TJSC: sem sessão')->assertSuccessful();
    Http::assertSentCount(2);
    foreach (['tjsp', 'tjsc'] as $tribunal) {
        Http::assertSent(fn ($r) => $r->url() === 'http://rpa:3000/tjsp-eproc/sessao/manter'
            && $r->data() === ['tribunal' => $tribunal]);
    }
});

it('sessão expirada falha e orienta login humano mas ainda mantém o outro tribunal', function () {
    Log::spy();
    Http::fakeSequence()->push(['estado' => 'FALHA', 'codigo' => 'SESSAO_EXPIRADA'], 500)
        ->push(['estado' => 'SUCESSO', 'semSessao' => true]);
    $this->artisan('tjsp-eproc:sessao-manter')->expectsOutputToContain('Refaça o login humano')
        ->expectsOutputToContain('TJSC: sem sessão')->assertFailed();
    Http::assertSentCount(2);
    Log::shouldHaveReceived('warning')->with('Falha ao manter sessão eproc', ['tribunal' => 'tjsp', 'codigo' => 'SESSAO_EXPIRADA']);
});

it('RPA indisponível falha explicitamente, sem disfarçar de sessão ausente', function () {
    Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('recusou'));
    $this->artisan('tjsp-eproc:sessao-manter', ['--tribunal' => 'tjsp'])
        ->expectsOutputToContain('RPA_INALCANCAVEL')->doesntExpectOutputToContain('Refaça o login humano')->assertFailed();
});

it('mantém somente o tribunal selecionado', function () {
    Http::fake(['rpa:3000/*' => Http::response(['estado' => 'SUCESSO', 'sessao' => ['expiraEm' => '2026-09-20T01:00:00Z']])]);
    $this->artisan('tjsp-eproc:sessao-manter', ['--tribunal' => 'tjsc'])
        ->expectsOutputToContain('TJSC: sessão mantida')->assertSuccessful();
    Http::assertSentCount(1);
});

it('sem token manutenção é no-op e importação falha', function () {
    config(['rpa.token' => null]);
    Http::fake();
    $this->artisan('tjsp-eproc:sessao-manter')->assertSuccessful();
    $this->artisan('tjsp-eproc:sessao-importar', ['--porta' => '9222'])->assertFailed();
    Http::assertNothingSent();
});

it('cliente de manutenção não envia corpo para ONR', function () {
    Http::fake(['rpa:3000/*' => Http::response(['estado' => 'SUCESSO'])]);
    app(RpaClient::class)->manterSessaoEproc('tjsp');
    Http::assertSent(fn ($r) => $r->method() === 'POST' && $r->url() === 'http://rpa:3000/tjsp-eproc/sessao/manter');
});

it('protocolarEproc envia tribunal e campos, com timeout maior por ser ato jurídico', function () {
    Http::fake(['rpa:3000/*' => Http::response([
        'estado' => 'SUCESSO', 'tribunal' => 'tjsp',
        'respostaOrigem' => ['status' => 302, 'location' => '/pedidoCertidao'],
        'amostraResposta' => 'Pedido registrado, protocolo 123456',
    ])]);

    $r = app(RpaClient::class)->protocolarEproc('tjsp', ['nome' => 'Fulano de Tal', 'cpf' => '12345678900']);

    Http::assertSent(fn ($r) => $r->url() === 'http://rpa:3000/tjsp-eproc/protocolar'
        && $r->method() === 'POST'
        && $r->data() === ['tribunal' => 'tjsp', 'campos' => ['nome' => 'Fulano de Tal', 'cpf' => '12345678900']]);
    Http::assertSentCount(1);
    expect($r['amostraResposta'])->toContain('protocolo 123456');
    // 🔴 `chamar()` sobrescreve `json['http']` incondicionalmente com o status Laravel→RPA (outros
    // consumidores — RfbCertidoesProvider, RpaCndtProvider, PortalSancaoLocalizador — leem `http`
    // como INT). Por isso o status/location REAIS do tribunal vêm em `respostaOrigem`, nunca em
    // `http` — bug achado 2026-09-22 no envio real #5 (200 fake apagando o status verdadeiro).
    expect($r['http'])->toBe(200);
    expect($r['respostaOrigem'])->toBe(['status' => 302, 'location' => '/pedidoCertidao']);
});

it('scheduler mantém intervalo de 20 minutos, lock menor que o intervalo e roda inline', function () {
    $eventos = collect(app(Schedule::class)->events())
        ->filter(fn ($e) => str_contains($e->command ?? '', 'tjsp-eproc:sessao-manter'));
    // TJMS tem agenda própria (23/11/2026), fora do minuto do TJSP/TJSC.
    expect($eventos)->toHaveCount(2);
    $tjms = $eventos->first(fn ($e) => str_contains($e->command, '--tribunal=tjms'));
    expect($tjms->expression)->toBe('10,30,50 * * * *')
        ->and($tjms->withoutOverlapping)->toBeTrue()
        ->and($tjms->expiresAt)->toBe(5)
        ->and($tjms->runInBackground)->toBeFalse();
    $evento = $eventos->first(fn ($e) => ! str_contains($e->command, '--tribunal'));
    expect($evento->expression)->toBe('*/20 * * * *')
        ->and($evento->withoutOverlapping)->toBeTrue()
        ->and($evento->expiresAt)->toBe(5)
        // 🔴 SEM runInBackground de propósito (2026-09-22, commit 01b0715): um disparo em
        // background que morre no meio (recreate de container) some sem log — foi o que matou a
        // sessão do TJSP no mesmo dia. Inline garante 1 linha de log sempre, sucesso ou falha.
        ->and($evento->runInBackground)->toBeFalse();
});

it('🔴 a manutenção grava o estado da sessão que o protocolo direto consulta', function () {
    // `protocoloPronto()` das certidões eproc lê este estado: sessão caída devolve o protocolo à
    // revenda em vez de mandar o cliente para um `fatal` certo.
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-09-29T09:00:00Z'));
    Http::fakeSequence()
        ->push(['estado' => 'SUCESSO', 'sessao' => ['expiraEm' => '2026-09-29T10:00:00.000Z']])
        ->push(['estado' => 'FALHA', 'codigo' => 'SESSAO_EXPIRADA'], 500);

    $this->artisan('tjsp-eproc:sessao-manter')->assertFailed();

    expect(\App\Services\Rpa\SessaoEprocGovbr::viva('tjsp'))->toBeTrue()
        ->and(\App\Services\Rpa\SessaoEprocGovbr::viva('tjsc'))->toBeFalse();

    // A janela declarada vale sozinha: sem nova manutenção, a sessão morre na hora em que expira
    // (com folga), mesmo que ninguém a marque caída.
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-09-29T09:57:00Z'));
    expect(\App\Services\Rpa\SessaoEprocGovbr::viva('tjsp'))->toBeFalse();
});

it('RPA fora do ar não apaga o estado conhecido da sessão, e jar ausente é sessão morta', function () {
    \App\Services\Rpa\SessaoEprocGovbr::registrarViva('tjsp', now()->addHour()->toIso8601String());
    Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('recusou'));
    $this->artisan('tjsp-eproc:sessao-manter', ['--tribunal' => 'tjsp'])->assertFailed();
    expect(\App\Services\Rpa\SessaoEprocGovbr::viva('tjsp'))->toBeTrue();

    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::preventStrayRequests();
    Http::fake(['rpa:3000/*' => Http::response(['estado' => 'SUCESSO', 'semSessao' => true])]);
    $this->artisan('tjsp-eproc:sessao-manter', ['--tribunal' => 'tjsp'])->assertSuccessful();
    expect(\App\Services\Rpa\SessaoEprocGovbr::viva('tjsp'))->toBeFalse();
});

test('TJMS importa sessão própria pelo comando existente', function () {
    Http::fake(['rpa:3000/tjsp-eproc/sessao/importar' => Http::response([
        'estado' => 'SUCESSO', 'sessao' => ['expiraEm' => now()->addHour()->toIso8601String()],
    ])]);
    $this->artisan('tjsp-eproc:sessao-importar', ['--tribunal' => 'tjms', '--porta' => '9222'])->assertSuccessful();
    expect(\App\Services\Rpa\SessaoEprocGovbr::viva('tjms'))->toBeTrue();
    Http::assertSent(fn ($r) => $r->data() === ['tribunal' => 'tjms', 'porta' => 9222]);
});
