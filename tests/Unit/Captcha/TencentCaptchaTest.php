<?php

use App\Services\Captcha\TencentCaptcha;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['services.twocaptcha.key' => 'teste', 'services.twocaptcha.intervalo_segundos' => 0]);
});

it('resolve várias tarefas juntas e devolve uma posição por tarefa', function () {
    Http::fake([
        '2captcha.com/in.php' => Http::sequence()->push(['status' => 1, 'request' => '11'])->push(['status' => 1, 'request' => '22'])
            ->push(['status' => 1, 'request' => '33']),
        '2captcha.com/res.php*' => function ($req) {
            return match ($req['id']) {
                '11' => Http::response(['status' => 1, 'request' => ['appid' => '189956587', 'ret' => 0, 'ticket' => 't1', 'randstr' => 'r1']]),
                // appid de outro captcha: resposta envenenada nunca vira solução.
                '22' => Http::response(['status' => 1, 'request' => ['appid' => '999', 'ret' => 0, 'ticket' => 't2', 'randstr' => 'r2']]),
                default => Http::response(['status' => 0, 'request' => 'ERROR_CAPTCHA_UNSOLVABLE']),
            };
        },
    ]);

    $s = app(TencentCaptcha::class)->resolverVarios('189956587', 'https://exemplo', 3);

    expect($s)->toHaveCount(3)->and($s[0]['ticket'])->toBe('t1')->and($s[1])->toBeNull()->and($s[2])->toBeNull();
    Http::assertSentCount(6);
});

it('sem chave do solver não chama ninguém', function () {
    config(['services.twocaptcha.key' => '']);
    Http::fake();
    expect(app(TencentCaptcha::class)->resolverVarios('1', 'https://exemplo', 2))->toBe([null, null])
        ->and(app(TencentCaptcha::class)->resolver('1', 'https://exemplo'))->toBeNull();
    Http::assertNothingSent();
});
