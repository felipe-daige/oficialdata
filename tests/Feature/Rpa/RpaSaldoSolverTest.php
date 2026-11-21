<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Saldo do 2Captcha vira batimento que o `rpa:juntas-vigiar` lê (20/11/2026). Em 19/11 o saldo zerou
 * e todo relogin gov.br morreu com `ERROR_ZERO_BALANCE` sem ninguém saber.
 */
beforeEach(function () {
    Storage::fake('local');
    config(['services.twocaptcha.key' => 'chave-de-teste', 'services.twocaptcha.base_url' => 'https://api.2captcha.com']);
});

it('saldo acima do mínimo: batimento ok', function () {
    Http::fake(['api.2captcha.com/getBalance' => Http::response(['errorId' => 0, 'balance' => 30.0055])]);

    $this->artisan('rpa:saldo-solver')->assertSuccessful();

    $s = json_decode(Storage::disk('local')->get('rpa/solver/status.json'), true);
    expect($s['ok'])->toBeTrue()->and($s['saldo'])->toBe(30.0055)->and($s)->toHaveKey('ts');
});

it('saldo abaixo do mínimo: batimento NÃO ok, e o vigia passa a acusar', function () {
    Http::fake(['api.2captcha.com/getBalance' => Http::response(['errorId' => 0, 'balance' => 0.0055])]);

    $this->artisan('rpa:saldo-solver')->assertSuccessful();

    expect(json_decode(Storage::disk('local')->get('rpa/solver/status.json'), true)['ok'])->toBeFalse();
});

it('erro da API: batimento NÃO ok com o código, e a chave nunca vai ao arquivo', function () {
    Http::fake(['api.2captcha.com/getBalance' => Http::response(['errorId' => 1, 'errorCode' => 'ERROR_KEY_DOES_NOT_EXIST'])]);

    $this->artisan('rpa:saldo-solver')->assertSuccessful();

    $bruto = Storage::disk('local')->get('rpa/solver/status.json');
    expect(json_decode($bruto, true))->ok->toBeFalse()->motivo->toBe('ERROR_KEY_DOES_NOT_EXIST')
        ->and($bruto)->not->toContain('chave-de-teste');
});
