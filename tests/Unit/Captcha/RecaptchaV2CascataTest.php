<?php

use App\Services\Captcha\CapSolver;
use App\Services\Captcha\RecaptchaV2Cascata;
use App\Services\Captcha\TwoCaptcha;
use Illuminate\Support\Facades\Http;

/**
 * A corrida existe pela CAUDA: o 2Captcha entrega a mediana (~5 s) e ocasionalmente prende o worker
 * por mais de um minuto; o CapSolver é lento e previsível. O que estes testes travam é o contrato —
 * largada simultânea (é o que torna a latência `min` em vez de soma), desempate, desistência
 * individual sem derrubar a corrida, e nada de token de graça.
 */
beforeEach(function () {
    config()->set('services.twocaptcha.key', 'k-2c');
    config()->set('services.capsolver.key', 'k-cs');
    config()->set('services.captcha_recaptcha_v2.intervalo_segundos', 1);
    config()->set('services.captcha_recaptcha_v2.teto_segundos', 6);
});

$ambos = ['twocaptcha', 'capsolver'];

it('dispara TODOS os solvers ANTES de esperar — é o que faz a latência ser a do mais rápido', function () use ($ambos) {
    Http::fake([
        'api.2captcha.com/createTask' => Http::response(['taskId' => 'T1']),
        'api.2captcha.com/getTaskResult' => Http::response(['status' => 'processing']),
        'api.capsolver.com/createTask' => Http::response(['taskId' => 'T2']),
        'api.capsolver.com/getTaskResult' => Http::response([
            'status' => 'ready', 'solution' => ['gRecaptchaResponse' => 'tok-capsolver'],
        ]),
    ]);

    $token = (new RecaptchaV2Cascata)->resolver('sitekey', 'https://exemplo/pagina', $ambos);

    expect($token)->toBe('tok-capsolver');

    // As duas tarefas nasceram; o CapSolver não esperou o 2Captoken desistir para começar.
    Http::assertSent(fn ($r) => str_contains($r->url(), '2captcha.com/createTask'));
    Http::assertSent(fn ($r) => str_contains($r->url(), 'capsolver.com/createTask'));
});

it('o mais lento não atrasa o resultado — vence quem responde primeiro', function () use ($ambos) {
    Http::fake([
        'api.2captcha.com/createTask' => Http::response(['taskId' => 'T1']),
        'api.2captcha.com/getTaskResult' => Http::response([
            'status' => 'ready', 'solution' => ['gRecaptchaResponse' => 'tok-2captcha'],
        ]),
        'api.capsolver.com/createTask' => Http::response(['taskId' => 'T2']),
        'api.capsolver.com/getTaskResult' => Http::response(['status' => 'processing']),
    ]);

    $t0 = microtime(true);
    $token = (new RecaptchaV2Cascata)->resolver('sitekey', 'https://exemplo/pagina', $ambos);

    expect($token)->toBe('tok-2captcha')
        ->and(microtime(true) - $t0)->toBeLessThan(5.0);  // teto é 6 s: não esperou o lento
});

it('um solver desistindo NÃO derruba a corrida — o outro segue e ganha', function () use ($ambos) {
    Http::fake([
        'api.2captcha.com/createTask' => Http::response(['taskId' => 'T1']),
        'api.2captcha.com/getTaskResult' => Http::response(['status' => 'erro', 'errorDescription' => 'sem saldo']),
        'api.capsolver.com/createTask' => Http::response(['taskId' => 'T2']),
        'api.capsolver.com/getTaskResult' => Http::response([
            'status' => 'ready', 'solution' => ['gRecaptchaResponse' => 'tok-capsolver'],
        ]),
    ]);

    expect((new RecaptchaV2Cascata)->resolver('sitekey', 'https://exemplo/pagina', $ambos))
        ->toBe('tok-capsolver');
});

it('solver sem chave é PULADO em silêncio (contingência não contratada não é erro)', function () use ($ambos) {
    config()->set('services.twocaptcha.key', '');

    Http::fake([
        'api.capsolver.com/createTask' => Http::response(['taskId' => 'T2']),
        'api.capsolver.com/getTaskResult' => Http::response([
            'status' => 'ready', 'solution' => ['gRecaptchaResponse' => 'tok-capsolver'],
        ]),
    ]);

    expect((new RecaptchaV2Cascata)->resolver('sitekey', 'https://exemplo/pagina', $ambos))
        ->toBe('tok-capsolver');
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '2captcha'));
});

it('nenhum solver aceitou a tarefa → null sem entrar no laço de espera', function () use ($ambos) {
    Http::fake([
        'api.2captcha.com/createTask' => Http::response(['errorDescription' => 'erro']),
        'api.capsolver.com/createTask' => Http::response(['errorDescription' => 'erro']),
    ]);

    $t0 = microtime(true);

    expect((new RecaptchaV2Cascata)->resolver('sitekey', 'https://exemplo/pagina', $ambos))->toBeNull()
        ->and(microtime(true) - $t0)->toBeLessThan(2.0);
});

it('todos desistindo no meio → null, para o chamador traduzir em retry (nunca em veredito)', function () use ($ambos) {
    Http::fake([
        'api.2captcha.com/createTask' => Http::response(['taskId' => 'T1']),
        'api.2captcha.com/getTaskResult' => Http::response(['status' => 'erro', 'errorDescription' => 'x']),
        'api.capsolver.com/createTask' => Http::response(['taskId' => 'T2']),
        'api.capsolver.com/getTaskResult' => Http::response(['errorId' => 1, 'errorDescription' => 'y']),
    ]);

    expect((new RecaptchaV2Cascata)->resolver('sitekey', 'https://exemplo/pagina', $ambos))->toBeNull();
});

it('ninguém resolve dentro do teto → null, sem prender o worker', function () use ($ambos) {
    config()->set('services.captcha_recaptcha_v2.teto_segundos', 2);

    Http::fake([
        'api.2captcha.com/createTask' => Http::response(['taskId' => 'T1']),
        'api.2captcha.com/getTaskResult' => Http::response(['status' => 'processing']),
        'api.capsolver.com/createTask' => Http::response(['taskId' => 'T2']),
        'api.capsolver.com/getTaskResult' => Http::response(['status' => 'processing']),
    ]);

    $t0 = microtime(true);

    expect((new RecaptchaV2Cascata)->resolver('sitekey', 'https://exemplo/pagina', $ambos))->toBeNull()
        ->and(microtime(true) - $t0)->toBeLessThan(8.0);
});

it('um solver só na lista → corrida de um, o comportamento antigo continua disponível', function () {
    Http::fake([
        'api.2captcha.com/createTask' => Http::response(['taskId' => 'T1']),
        'api.2captcha.com/getTaskResult' => Http::response([
            'status' => 'ready', 'solution' => ['gRecaptchaResponse' => 'tok-2captcha'],
        ]),
        'api.capsolver.com/*' => Http::response(['taskId' => 'NAO-DEVE-SER-CHAMADO']),
    ]);

    expect((new RecaptchaV2Cascata)->resolver('sitekey', 'https://exemplo/pagina', ['twocaptcha']))
        ->toBe('tok-2captcha');
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'capsolver'));
});

it('injeção explícita de solvers é respeitada (o provider testa sem tocar a rede)', function () {
    Http::fake([
        'api.capsolver.com/createTask' => Http::response(['taskId' => 'T7']),
        'api.capsolver.com/getTaskResult' => Http::response([
            'status' => 'ready', 'solution' => ['gRecaptchaResponse' => 'tok-injetado'],
        ]),
    ]);

    $cascata = new RecaptchaV2Cascata(new TwoCaptcha(''), new CapSolver);

    expect($cascata->resolver('sitekey', 'https://exemplo/pagina', ['twocaptcha', 'capsolver']))
        ->toBe('tok-injetado');
});
