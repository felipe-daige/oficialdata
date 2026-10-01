<?php

use App\Services\Captcha\CapSolver;
use App\Services\Captcha\TwoCaptcha;
use Illuminate\Support\Facades\Http;

/**
 * OCR de captcha texto-em-imagem (`ImageToTextTask`). Entrou na F2 da CNDT/TST
 * (`docs/plataforma/rpa/cndt-tst.md`): o portal do TST serve um captcha PRÓPRIO de imagem e o
 * `RpaCndtProvider` resolve por aqui.
 *
 * O que estes casos travam:
 *   1. `ImageToTextTask` costuma responder SÍNCRONO — a solução já vem no `createTask`, sem
 *      `taskId`. Insistir no `getTaskResult` de um task inexistente só gasta requisição.
 *   2. o `body` vai SEM o prefixo `data:image/...;base64,` (o container manda a imagem crua, mas
 *      um src de `<img>` traria o prefixo).
 *   3. solução vazia / `errorId: 1` → `null`, e quem chama traduz em `retry` (nunca cobra).
 *   4. sem chave configurada não sai requisição nenhuma.
 *   5. o `TwoCaptcha` é a contingência — mesma tarefa, solução em `solution.text`.
 */
beforeEach(function () {
    config()->set('services.capsolver.base_url', 'https://capsolver.test');
    config()->set('services.capsolver.intervalo_segundos', 1);
    config()->set('services.capsolver.espera_maxima_segundos', 10);
    config()->set('services.twocaptcha.base_url', 'https://2captcha.test');
    config()->set('services.twocaptcha.intervalo_segundos', 1);
    config()->set('services.twocaptcha.espera_maxima_segundos', 10);
});

it('lê o texto da resposta síncrona do createTask, sem pollar', function () {
    Http::fake([
        'capsolver.test/createTask' => Http::response([
            'errorId' => 0,
            'status' => 'ready',
            'solution' => ['text' => 'x4f9a'],
        ]),
        'capsolver.test/getTaskResult' => Http::response([], 500),
    ]);

    expect((new CapSolver('chave-teste'))->resolverImagem('AQID'))->toBe('x4f9a');

    Http::assertSent(fn ($req) => str_contains($req->url(), 'createTask')
        && $req->data()['task']['type'] === 'ImageToTextTask'
        && $req->data()['task']['body'] === 'AQID');
    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'getTaskResult'));
});

it('tira o prefixo data:image do body', function () {
    Http::fake([
        'capsolver.test/createTask' => Http::response(['errorId' => 0, 'solution' => ['text' => 'abcd']]),
    ]);

    (new CapSolver('chave-teste'))->resolverImagem('data:image/png;base64,QUJDRA==');

    Http::assertSent(fn ($req) => ($req->data()['task']['body'] ?? null) === 'QUJDRA==');
});

it('cai no poll quando o createTask só devolve taskId', function () {
    Http::fake([
        'capsolver.test/createTask' => Http::response(['errorId' => 0, 'taskId' => 'ocr-1']),
        'capsolver.test/getTaskResult' => Http::response([
            'status' => 'ready',
            'solution' => ['text' => 'lido-no-poll'],
        ]),
    ]);

    expect((new CapSolver('chave-teste'))->resolverImagem('AQID'))->toBe('lido-no-poll');

    Http::assertSent(fn ($req) => str_contains($req->url(), 'getTaskResult')
        && ($req->data()['taskId'] ?? null) === 'ocr-1');
});

it('manda case só quando informado', function () {
    Http::fake([
        'capsolver.test/createTask' => Http::response(['errorId' => 0, 'solution' => ['text' => 'abcd']]),
    ]);

    (new CapSolver('chave-teste'))->resolverImagem('AQID');
    (new CapSolver('chave-teste'))->resolverImagem('AQID', ['case' => true]);

    $tasks = [];
    Http::assertSent(function ($req) use (&$tasks) {
        if (str_contains($req->url(), 'createTask')) {
            $tasks[] = $req->data()['task'];
        }

        return true;
    });

    expect($tasks[0])->not->toHaveKey('case')
        ->and($tasks[1]['case'])->toBeTrue();
});

it('solução vazia devolve null', function () {
    Http::fake([
        'capsolver.test/createTask' => Http::response(['errorId' => 0, 'solution' => ['text' => '']]),
        'capsolver.test/getTaskResult' => Http::response(['errorId' => 1, 'errorDescription' => 'CAPTCHA_UNSOLVABLE']),
    ]);

    expect((new CapSolver('chave-teste'))->resolverImagem('AQID'))->toBeNull();
});

it('errorId 1 no poll devolve null', function () {
    Http::fake([
        'capsolver.test/createTask' => Http::response(['errorId' => 0, 'taskId' => 'ocr-2']),
        'capsolver.test/getTaskResult' => Http::response(['errorId' => 1, 'errorDescription' => 'CAPTCHA_UNSOLVABLE']),
    ]);

    expect((new CapSolver('chave-teste'))->resolverImagem('AQID'))->toBeNull();
});

it('base64 vazio nem chama o capsolver', function () {
    Http::fake();

    expect((new CapSolver('chave-teste'))->resolverImagem('   '))->toBeNull();

    Http::assertNothingSent();
});

it('sem chave configurada não sai requisição', function () {
    config()->set('services.capsolver.key', '');
    Http::fake();

    expect((new CapSolver)->resolverImagem('AQID'))->toBeNull();

    Http::assertNothingSent();
});

it('o TwoCaptcha resolve a mesma tarefa e lê solution.text', function () {
    Http::fake([
        '2captcha.test/createTask' => Http::response(['taskId' => 'ocr-2c']),
        '2captcha.test/getTaskResult' => Http::response([
            'status' => 'ready',
            'solution' => ['text' => 'do-2captcha'],
        ]),
    ]);

    expect((new TwoCaptcha('chave-2c'))->resolverImagem('AQID'))->toBe('do-2captcha');

    Http::assertSent(fn ($req) => str_contains($req->url(), 'createTask')
        && $req->data()['task']['type'] === 'ImageToTextTask');
});

it('o TwoCaptcha repassa o tamanho exato da resposta quando o captcha tem tamanho fixo', function () {
    Http::fake([
        '2captcha.test/createTask' => Http::response(['taskId' => 'ocr-2c']),
        '2captcha.test/getTaskResult' => Http::response(['status' => 'ready', 'solution' => ['text' => 'AB12']]),
    ]);

    (new TwoCaptcha('chave-2c'))->resolverImagem('AQID', ['min' => 4, 'max' => 4]);

    Http::assertSent(fn ($req) => str_contains($req->url(), 'createTask')
        && $req->data()['task']['minLength'] === 4
        && $req->data()['task']['maxLength'] === 4);
});
