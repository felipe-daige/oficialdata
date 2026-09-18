<?php

use App\Services\Captcha\CapSolver;
use Illuminate\Support\Facades\Http;

/**
 * Turnstile SEM proxy (`AntiTurnstileTaskProxyLess`).
 *
 * Existe ao lado do `resolverTurnstile()` com proxy, e não no lugar dele: as duas origens medidas
 * divergem. O Turnstile da unificada do TJSP amarra o token ao IP que o resolveu (2026-09-01); o do
 * eproc do TJRJ aceitou, em 2026-09-17, token resolvido pelo CapSolver e postado do nosso IP. A
 * escolha é por PORTAL e por medição.
 */
beforeEach(function () {
    config()->set('services.capsolver.base_url', 'https://capsolver.test');
    config()->set('services.capsolver.intervalo_segundos', 1);
    config()->set('services.capsolver.espera_maxima_segundos', 10);
});

it('pede a tarefa sem proxy e lê o token da solução', function () {
    Http::fake([
        'capsolver.test/createTask' => Http::response(['errorId' => 0, 'taskId' => 't-1']),
        'capsolver.test/getTaskResult' => Http::response(['errorId' => 0, 'status' => 'ready', 'solution' => ['token' => '0.abc']]),
    ]);

    $token = (new CapSolver('chave-teste'))->resolverTurnstileSemProxy('0x4AAAA', 'https://origem.test/form');

    expect($token)->toBe('0.abc');

    Http::assertSent(fn ($req) => str_contains($req->url(), 'createTask')
        && $req->data()['task']['type'] === 'AntiTurnstileTaskProxyLess'
        && $req->data()['task']['websiteKey'] === '0x4AAAA'
        && $req->data()['task']['websiteURL'] === 'https://origem.test/form'
        && ! array_key_exists('proxyAddress', $req->data()['task']));
});

it('não resolvido é null, para quem chama traduzir em retry', function () {
    Http::fake([
        'capsolver.test/createTask' => Http::response(['errorId' => 1, 'errorDescription' => 'ERROR_INVALID_TASK_DATA']),
    ]);

    expect((new CapSolver('chave-teste'))->resolverTurnstileSemProxy('0x4AAAA', 'https://origem.test/form'))->toBeNull();
});
