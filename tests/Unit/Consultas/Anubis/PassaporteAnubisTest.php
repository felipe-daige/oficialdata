<?php

use App\Services\Consultas\Anubis\AnubisFalhou;
use App\Services\Consultas\Anubis\PassaporteAnubis;
use Illuminate\Support\Carbon;

if (! function_exists('anubisJwt')) {
    /** JWT com o formato do Anubis (EdDSA); só o `exp` importa para nós — não validamos assinatura. */
    function anubisJwt(int $exp): string
    {
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');

        return $b64('{"alg":"EdDSA","typ":"JWT"}').'.'.$b64(json_encode(['action' => 'CHALLENGE', 'exp' => $exp, 'iat' => $exp - 604800])).'.assinatura';
    }
}

afterEach(fn () => Carbon::setTestNow());

it('lê o exp do JWT do Anubis', function () {
    expect(PassaporteAnubis::expDoJwt(anubisJwt(1792727455)))->toBe(1792727455)
        ->and(PassaporteAnubis::expDoJwt('lixo'))->toBeNull()
        ->and(PassaporteAnubis::expDoJwt('a.b.c'))->toBeNull();
});

it('guarda e devolve o cookie até o exp', function () {
    Carbon::setTestNow('2026-10-16 12:00:00');
    $p = new PassaporteAnubis;
    $exp = now()->addDays(7)->getTimestamp();

    expect($p->guardar('trt23', 'techaro.lol-anubis-auth-347ddb4a', anubisJwt($exp)))->toBe($exp)
        ->and($p->cookie('trt23'))->toBe('techaro.lol-anubis-auth-347ddb4a='.anubisJwt($exp))
        ->and($p->expiraEm('trt23')?->getTimestamp())->toBe($exp)
        ->and($p->cookie('trt24'))->toBeNull();

    Carbon::setTestNow(Carbon::createFromTimestamp($exp + 1));
    expect($p->cookie('trt23'))->toBeNull();
});

it('recusa cookie sem validade legível ou já vencido', function () {
    $p = new PassaporteAnubis;

    expect(fn () => $p->guardar('trt23', 'n', 'sem-jwt'))->toThrow(AnubisFalhou::class)
        ->and(fn () => $p->guardar('trt23', 'n', anubisJwt(now()->subMinute()->getTimestamp())))->toThrow(AnubisFalhou::class);
});

it('invalida', function () {
    $p = new PassaporteAnubis;
    $p->guardar('trt23', 'n', anubisJwt(now()->addDays(7)->getTimestamp()));

    $p->invalidar('trt23');

    expect($p->cookie('trt23'))->toBeNull()->and($p->precisaRenovar('trt23'))->toBeTrue();
});

it('renova cedo só na madrugada, e já quando está perto de vencer', function () {
    $p = new PassaporteAnubis;
    // 2026-10-16 15:00 UTC = 12:00 SP
    Carbon::setTestNow('2026-10-16 15:00:00');
    $p->guardar('trt23', 'n', anubisJwt(now()->addDays(5)->getTimestamp()));
    expect($p->precisaRenovar('trt23'))->toBeFalse();            // 5 dias: nada a fazer

    $p->guardar('trt23', 'n', anubisJwt(now()->addHours(30)->getTimestamp()));
    expect($p->precisaRenovar('trt23'))->toBeFalse();            // 30 h, meio-dia SP: espera a madrugada

    Carbon::setTestNow('2026-10-17 06:00:00');                   // 03:00 SP, faltam 15 h
    expect($p->precisaRenovar('trt23'))->toBeTrue();

    Carbon::setTestNow('2026-10-16 15:00:00');
    $p->guardar('trt23', 'n', anubisJwt(now()->addHours(10)->getTimestamp()));
    expect($p->precisaRenovar('trt23'))->toBeTrue();             // < 12 h: a qualquer hora
});
