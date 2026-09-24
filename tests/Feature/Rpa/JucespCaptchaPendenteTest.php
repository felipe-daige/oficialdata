<?php

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Providers\JucespProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Regressão da JUCESP que nunca respondia o captcha (lotes 754/755, 2026-09-24).
 *
 * O robô devolve `CAPTCHA_PENDENTE` e deixa a aba viva esperando o código. O `RpaClient::chamar()`
 * normalizava todo `estado` pelo `EstadoLeitura`, que só conhece SUCESSO/VAZIO/FALHA — o pendente
 * virava FALHA antes de chegar ao `JucespProvider`, o laço do CapSolver nunca rodava e a consulta
 * saía como falha permanente. As abas abandonadas ainda ocupavam o teto de 3 do robô por 3 min.
 *
 * Aqui o `RpaClient` é o de verdade (só o HTTP é falso), porque o defeito morava justamente nele —
 * os testes da fonte trocavam o cliente por um dublê e passavam por cima do buraco.
 */
beforeEach(function () {
    config()->set('rpa.base_url', 'http://rpa:3000');
    config()->set('rpa.token', 'token-de-teste');
    config()->set('rpa.jucesp.tentativas_captcha', 3);
    config()->set('rpa.jucesp.espera_captcha_segundos', 0);
});

it('CAPTCHA_PENDENTE chega ao provider, vai ao CapSolver e responde na mesma sessão', function () {
    Http::fake([
        'rpa:3000/jucesp/socio-empresas/captcha' => Http::response([
            'estado' => 'SUCESSO',
            'empresas' => [['nire' => '35212345678', 'empresa' => 'ACME LTDA', 'municipio' => 'SAO PAULO']],
        ], 200),
        'rpa:3000/jucesp/socio-empresas' => Http::response([
            'estado' => 'CAPTCHA_PENDENTE',
            'sessao' => 'sessao-1',
            'imagemBase64' => 'aW1hZ2Vt',
        ], 200),
    ]);

    $captcha = Mockery::mock(CapSolver::class);
    $captcha->shouldReceive('resolverImagem')->once()->andReturn('AB12C');

    $r = (new JucespProvider(new RpaClient, $captcha))->consultar('', ['documento' => '442.598.438-26']);

    expect($r->status)->toBe('sucesso');

    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/jucesp/socio-empresas/captcha')
        && $req['sessao'] === 'sessao-1'
        && $req['resposta'] === 'AB12C');
});

it('responde o código em MAIÚSCULAS, como o desafio desenha', function () {
    // Medido em 2026-09-24: o CapSolver devolve `grnqz`/`9fart` para desafios que só têm
    // maiúsculas, e a mesma busca passou respondida como `Z9GZ4`.
    Http::fake([
        'rpa:3000/jucesp/socio-empresas/captcha' => Http::response(['estado' => 'VAZIO', 'empresas' => []], 200),
        'rpa:3000/jucesp/socio-empresas' => Http::response(['estado' => 'CAPTCHA_PENDENTE', 'sessao' => 's', 'imagemBase64' => 'aW1n'], 200),
    ]);

    $captcha = Mockery::mock(CapSolver::class);
    $captcha->shouldReceive('resolverImagem')->andReturn('z9gz4');

    (new JucespProvider(new RpaClient, $captcha))->consultar('', ['documento' => '442.598.438-26']);

    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/captcha') && $req['resposta'] === 'Z9GZ4');
});

it('leitura com tamanho errado não gasta a sessão: pede desafio novo', function () {
    // O campo é `maxlength=5`. Mandar 4 ou 6 caracteres é recusa certa e ainda mata a aba.
    Http::fake([
        'rpa:3000/jucesp/socio-empresas/captcha' => Http::response(['estado' => 'SUCESSO', 'empresas' => [['nire' => '1', 'empresa' => 'X', 'municipio' => 'Y']]], 200),
        'rpa:3000/jucesp/socio-empresas' => Http::sequence()
            ->push(['estado' => 'CAPTCHA_PENDENTE', 'sessao' => 's1', 'imagemBase64' => 'aW1n'], 200)
            ->push(['estado' => 'CAPTCHA_PENDENTE', 'sessao' => 's2', 'imagemBase64' => 'aW1n'], 200),
    ]);

    $captcha = Mockery::mock(CapSolver::class);
    $captcha->shouldReceive('resolverImagem')->twice()->andReturn('9fa', 'ABCDE');

    $r = (new JucespProvider(new RpaClient, $captcha))->consultar('', ['documento' => '442.598.438-26']);

    expect($r->status)->toBe('sucesso');
    Http::assertSentCount(3);
    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/captcha') && $req['sessao'] === 's2' && $req['resposta'] === 'ABCDE');
});

it('espera antes de responder: resposta imediata é recusada pela origem', function () {
    // Medido em 2026-09-24: 0 de 8 aceitos respondendo ~0,25 s depois do desafio, 4 de 5 com 15 s
    // ou mais — mesmas leituras do CapSolver, que estavam certas.
    config()->set('rpa.jucesp.espera_captcha_segundos', 15);
    Sleep::fake();

    Http::fake([
        'rpa:3000/jucesp/socio-empresas/captcha' => Http::response(['estado' => 'VAZIO', 'empresas' => []], 200),
        'rpa:3000/jucesp/socio-empresas' => Http::response(['estado' => 'CAPTCHA_PENDENTE', 'sessao' => 's', 'imagemBase64' => 'aW1n'], 200),
    ]);

    $captcha = Mockery::mock(CapSolver::class);
    $captcha->shouldReceive('resolverImagem')->andReturn('ABCDE');

    (new JucespProvider(new RpaClient, $captcha))->consultar('', ['documento' => '442.598.438-26']);

    Sleep::assertSleptTimes(1);
    Sleep::assertSequence([Sleep::for(15)->seconds()]);
});

it('esgotar as tentativas com desafio aberto é retry, nunca falha permanente', function () {
    Http::fake(['rpa:3000/jucesp/socio-empresas' => Http::response(['estado' => 'CAPTCHA_PENDENTE', 'sessao' => 's', 'imagemBase64' => 'aW1n'], 200)]);

    $captcha = Mockery::mock(CapSolver::class);
    $captcha->shouldReceive('resolverImagem')->andReturn('ABC');

    $r = (new JucespProvider(new RpaClient, $captcha))->consultar('', ['documento' => '442.598.438-26']);

    expect($r->status)->toBe('retry');
});

it('o pendente não vaza para rota que não o declara: estado desconhecido segue virando FALHA', function () {
    Http::fake(['rpa:3000/*' => Http::response(['estado' => 'CAPTCHA_PENDENTE'], 200)]);

    expect((new RpaClient)->saude()['estado'])->toBe('FALHA');
});
