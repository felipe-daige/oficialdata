<?php

use App\Services\Captcha\CapSolver;
use Illuminate\Support\Facades\Http;

/**
 * reCAPTCHA v3 no CapSolver. O v3 entrou por causa do RUPE/TJMG, que protege as telas públicas de
 * certidão com v3 invisível (sitekey e ação medidas em 2026-08-27).
 *
 * O que estes casos travam:
 *   1. o tipo de tarefa é `ReCaptchaV3TaskProxyLess` — mandar o do v2 devolve token que a origem
 *      recusa, e a chamada é PAGA nossa;
 *   2. `pageAction` VAI no corpo e é parte da assinatura do token: ação errada = token inútil;
 *   3. `minScore` só é enviado quando pedido — piso alto faz o CapSolver repetir e encarecer;
 *   4. sem chave configurada não sai requisição nenhuma (falha barata, não cara);
 *   5. `errorId: 1` encerra o poll na hora — insistir só prende o worker.
 */
beforeEach(function () {
    config()->set('services.capsolver.base_url', 'https://capsolver.test');
    config()->set('services.capsolver.intervalo_segundos', 1);
    config()->set('services.capsolver.espera_maxima_segundos', 10);
});

it('cria tarefa v3 com pageAction e devolve o token', function () {
    Http::fake([
        'capsolver.test/createTask' => Http::response(['taskId' => 'tarefa-1']),
        'capsolver.test/getTaskResult' => Http::response([
            'status' => 'ready',
            'solution' => ['gRecaptchaResponse' => 'token-v3'],
        ]),
    ]);

    $token = (new CapSolver('chave-teste'))->resolverRecaptchaV3(
        '6LeQY7AUAAAAAEfngXYog4Pmim0eNDxc8kvhHfQy',
        'https://rupe.tjmg.jus.br/rupe/justica/publico/certidoes/criarSolicitacaoCertidao.rupe',
        'submit',
    );

    expect($token)->toBe('token-v3');

    Http::assertSent(function ($req) {
        if (! str_contains($req->url(), 'createTask')) {
            return true;
        }

        $task = $req->data()['task'];

        return $task['type'] === 'ReCaptchaV3TaskProxyLess'
            && $task['pageAction'] === 'submit'
            && $task['websiteKey'] === '6LeQY7AUAAAAAEfngXYog4Pmim0eNDxc8kvhHfQy'
            && ! array_key_exists('minScore', $task);
    });
});

it('envia minScore só quando informado', function () {
    Http::fake([
        'capsolver.test/createTask' => Http::response(['taskId' => 'tarefa-2']),
        'capsolver.test/getTaskResult' => Http::response([
            'status' => 'ready',
            'solution' => ['gRecaptchaResponse' => 'token-v3'],
        ]),
    ]);

    (new CapSolver('chave-teste'))->resolverRecaptchaV3('site-key', 'https://exemplo.test', 'submit', 0.7);

    Http::assertSent(function ($req) {
        if (! str_contains($req->url(), 'createTask')) {
            return true;
        }

        return ($req->data()['task']['minScore'] ?? null) === 0.7;
    });
});

it('o v2 continua mandando o tipo dele', function () {
    Http::fake([
        'capsolver.test/createTask' => Http::response(['taskId' => 'tarefa-3']),
        'capsolver.test/getTaskResult' => Http::response([
            'status' => 'ready',
            'solution' => ['gRecaptchaResponse' => 'token-v2'],
        ]),
    ]);

    expect((new CapSolver('chave-teste'))->resolverRecaptchaV2('site-key', 'https://exemplo.test'))
        ->toBe('token-v2');

    Http::assertSent(function ($req) {
        if (! str_contains($req->url(), 'createTask')) {
            return true;
        }

        $task = $req->data()['task'];

        return $task['type'] === 'ReCaptchaV2TaskProxyLess' && ! array_key_exists('pageAction', $task);
    });
});

it('sem chave nao chama o capsolver', function () {
    config()->set('services.capsolver.key', '');
    Http::fake();

    expect((new CapSolver)->resolverRecaptchaV3('site-key', 'https://exemplo.test'))->toBeNull();

    Http::assertNothingSent();
});

it('errorId 1 encerra o poll e devolve null', function () {
    Http::fake([
        'capsolver.test/createTask' => Http::response(['taskId' => 'tarefa-4']),
        'capsolver.test/getTaskResult' => Http::response([
            'errorId' => 1,
            'errorDescription' => 'ERROR_CAPTCHA_UNSOLVABLE',
        ]),
    ]);

    expect((new CapSolver('chave-teste'))->resolverRecaptchaV3('site-key', 'https://exemplo.test'))->toBeNull();

    Http::assertSentCount(2);
});
