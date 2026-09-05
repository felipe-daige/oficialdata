<?php

use App\Services\Captcha\TwoCaptcha;
use Illuminate\Support\Facades\Http;

it('cria RecaptchaV2TaskProxyless e devolve o token da solução', function () {
    Http::fake([
        '*/createTask' => Http::response(['taskId' => 'abc123']),
        '*/getTaskResult' => Http::response(['status' => 'ready', 'solution' => ['gRecaptchaResponse' => 'TOKEN_OK']]),
    ]);
    config(['services.twocaptcha.key' => 'k', 'services.twocaptcha.intervalo_segundos' => 1]);

    $token = (new TwoCaptcha)->resolverRecaptchaV2('SITEKEY', 'https://cnj/x');

    expect($token)->toBe('TOKEN_OK');
    Http::assertSent(fn ($r) => $r->url() === 'https://api.2captcha.com/createTask'
        && $r['task']['type'] === 'RecaptchaV2TaskProxyless'
        && $r['task']['websiteKey'] === 'SITEKEY'
        && $r['task']['websiteURL'] === 'https://cnj/x');
});

it('sem chave devolve null', function () {
    config(['services.twocaptcha.key' => '']);
    expect((new TwoCaptcha)->resolverRecaptchaV2('S', 'https://cnj/x'))->toBeNull();
});

it('usa RecaptchaV2Task e injeta os campos de proxy quando ativo', function () {
    Http::fake([
        '*/createTask' => Http::response(['taskId' => 'abc123']),
        '*/getTaskResult' => Http::response(['status' => 'ready', 'solution' => ['gRecaptchaResponse' => 'TOKEN_PROXY']]),
    ]);
    config(['services.twocaptcha.key' => 'k', 'services.twocaptcha.intervalo_segundos' => 1]);

    $proxy = [
        'ativo' => true,
        'host' => 'p.example',
        'porta' => 8080,
        'usuario' => 'u',
        'senha' => 's',
        'tipo' => 'socks5',
    ];
    $token = (new TwoCaptcha)->resolverRecaptchaV2('SITEKEY', 'https://cnj/x', $proxy);

    expect($token)->toBe('TOKEN_PROXY');
    Http::assertSent(fn ($r) => $r->url() === 'https://api.2captcha.com/createTask'
        && $r['task']['type'] === 'RecaptchaV2Task'
        && $r['task']['proxyType'] === 'socks5'
        && $r['task']['proxyAddress'] === 'p.example'
        && $r['task']['proxyPort'] === 8080
        && $r['task']['proxyLogin'] === 'u'
        && $r['task']['proxyPassword'] === 's');
});

it('inclui userAgent na task quando fornecido', function () {
    Http::fake([
        '*/createTask' => Http::response(['taskId' => 'abc123']),
        '*/getTaskResult' => Http::response(['status' => 'ready', 'solution' => ['gRecaptchaResponse' => 'TOKEN_UA']]),
    ]);
    config(['services.twocaptcha.key' => 'k', 'services.twocaptcha.intervalo_segundos' => 1]);

    $userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)';
    $token = (new TwoCaptcha)->resolverRecaptchaV2('SITEKEY', 'https://cnj/x', [], $userAgent);

    expect($token)->toBe('TOKEN_UA');
    Http::assertSent(fn ($r) => $r->url() === 'https://api.2captcha.com/createTask'
        && $r['task']['userAgent'] === $userAgent);
});

it('omite userAgent da task quando não fornecido', function () {
    Http::fake([
        '*/createTask' => Http::response(['taskId' => 'abc123']),
        '*/getTaskResult' => Http::response(['status' => 'ready', 'solution' => ['gRecaptchaResponse' => 'TOKEN_NO_UA']]),
    ]);
    config(['services.twocaptcha.key' => 'k', 'services.twocaptcha.intervalo_segundos' => 1]);

    $token = (new TwoCaptcha)->resolverRecaptchaV2('SITEKEY', 'https://cnj/x');

    expect($token)->toBe('TOKEN_NO_UA');
    Http::assertSent(fn ($r) => $r->url() === 'https://api.2captcha.com/createTask'
        && ! isset($r['task']['userAgent']));
});
