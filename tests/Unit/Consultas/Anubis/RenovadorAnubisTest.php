<?php

use App\Services\Consultas\Anubis\AnubisFalhou;
use App\Services\Consultas\Anubis\DesafioAnubis;
use App\Services\Consultas\Anubis\PassaporteAnubis;
use App\Services\Consultas\Anubis\RenovadorAnubis;
use App\Services\Consultas\Anubis\SolucaoAnubis;
use App\Services\Consultas\Anubis\SolverAnubis;
use Illuminate\Support\Facades\Http;

if (! function_exists('anubisJwt')) {
    function anubisJwt(int $exp): string
    {
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');

        return $b64('{"alg":"EdDSA","typ":"JWT"}').'.'.$b64(json_encode(['action' => 'CHALLENGE', 'exp' => $exp, 'iat' => $exp - 604800])).'.assinatura';
    }
}

if (! function_exists('anubisSolverFixo')) {
    /** Solver que devolve uma prova fixa — o que se testa aqui é o fluxo HTTP. */
    function anubisSolverFixo(): SolverAnubis
    {
        return new class extends SolverAnubis
        {
            public ?DesafioAnubis $recebido = null;

            public function resolver(DesafioAnubis $desafio): SolucaoAnubis
            {
                $this->recebido = $desafio;

                return new SolucaoAnubis(4242, str_repeat('0', 8).str_repeat('a', 56), 1.0);
            }
        };
    }
}

beforeEach(function () {
    config()->set('consultas.providers.pje_consulta_api.portais.trt23', [
        'url' => 'https://trt23.test', 'via_proxy_residencial' => false, 'anubis' => true,
    ]);
    config()->set('consultas.providers.pje_consulta_api.user_agent', 'UA-de-teste');
    config()->set('rpa.proxy_residencial.ativo', false);
    $this->desafio = file_get_contents(base_path('tests/Fixtures/Anubis/desafio.html'));
    $this->jwt = anubisJwt(now()->addDays(7)->getTimestamp());
});

it('resolve o desafio, passa e guarda o passaporte provado', function () {
    $sonda = 'trt23.test/pje-consulta-api/api/processos/dadosbasicos/'.RenovadorAnubis::NUMERO_SONDA;
    Http::fake([
        $sonda => Http::sequence()
            ->push($this->desafio, 200, [
                'Content-Type' => 'text/html',
                // HTTP/2 chega em caixa baixa
                'set-cookie' => ['techaro.lol-anubis-cookie-verification-347ddb4a=verif-1; Path=/; Secure'],
            ])
            ->push('', 204),
        'trt23.test/.within.website/x/cmd/anubis/api/pass-challenge*' => Http::response('', 302, [
            'Location' => 'https://trt23.test/pje-consulta-api/api/processos/dadosbasicos/'.RenovadorAnubis::NUMERO_SONDA,
            'Set-Cookie' => ['outro=1; Path=/', "techaro.lol-anubis-auth-347ddb4a={$this->jwt}; Path=/; Secure"],
        ]),
    ]);
    $solver = anubisSolverFixo();
    $passaporte = new PassaporteAnubis;

    $s = (new RenovadorAnubis($solver, $passaporte))->renovar('trt23');

    expect($s?->nonce)->toBe(4242)
        ->and($solver->recebido?->id)->toBe('01a142b1-fd5b-7780-a29b-f4d8b5b547f8')
        ->and($passaporte->cookie('trt23'))->toBe("techaro.lol-anubis-auth-347ddb4a={$this->jwt}");

    Http::assertSent(fn ($r) => str_contains($r->url(), 'pass-challenge')
        && str_contains($r->url(), 'id=01a142b1-fd5b-7780-a29b-f4d8b5b547f8')
        && str_contains($r->url(), 'nonce=4242')
        && str_contains($r->header('Cookie')[0] ?? '', 'techaro.lol-anubis-cookie-verification-347ddb4a=verif-1'));
    Http::assertSent(fn ($r) => $r->hasHeader('User-Agent', 'UA-de-teste'));
    // 🔴 Medido em 2026-10-16: a `restriction` do JWT inclui o Accept-Language — o provider tem de
    // mandar o MESMO valor, senão o passaporte recém-emitido é recusado na consulta.
    Http::assertSent(fn ($r) => $r->hasHeader('Accept-Language', App\Services\Consultas\Providers\PjeConsultaApiProvider::ACCEPT_LANGUAGE));
});

it('devolve null e não grava quando a origem não pede prova', function () {
    Http::fake(['trt23.test/*' => Http::response('', 204)]);
    $passaporte = new PassaporteAnubis;

    expect((new RenovadorAnubis(anubisSolverFixo(), $passaporte))->renovar('trt23'))->toBeNull()
        ->and($passaporte->cookie('trt23'))->toBeNull();
});

it('falha sem gravar quando o pass-challenge não devolve o passaporte', function () {
    Http::fake([
        'trt23.test/pje-consulta-api/*' => Http::response($this->desafio, 200),
        'trt23.test/.within.website/*' => Http::response('nope', 403),
    ]);
    $passaporte = new PassaporteAnubis;

    expect(fn () => (new RenovadorAnubis(anubisSolverFixo(), $passaporte))->renovar('trt23'))
        ->toThrow(AnubisFalhou::class, 'HTTP 403');
    expect($passaporte->cookie('trt23'))->toBeNull();
});

it('falha sem gravar quando a origem recusa o passaporte recém-emitido', function () {
    Http::fake([
        // desafio na sonda e de novo na prova: cookie recusado (IP/UA trocou no meio)
        'trt23.test/pje-consulta-api/*' => Http::response($this->desafio, 200),
        'trt23.test/.within.website/*' => Http::response('', 302, [
            'Set-Cookie' => ["techaro.lol-anubis-auth-347ddb4a={$this->jwt}; Path=/"],
        ]),
    ]);
    $passaporte = new PassaporteAnubis;

    expect(fn () => (new RenovadorAnubis(anubisSolverFixo(), $passaporte))->renovar('trt23'))
        ->toThrow(AnubisFalhou::class, 'recusou');
    expect($passaporte->cookie('trt23'))->toBeNull();
});

it('falha quando o portal não tem URL', function () {
    (new RenovadorAnubis(anubisSolverFixo(), new PassaporteAnubis))->renovar('trt99');
})->throws(AnubisFalhou::class, 'sem URL');

it('vira AnubisFalhou quando não há conexão', function () {
    Http::fake(['trt23.test/*' => Http::failedConnection('timeout')]);

    (new RenovadorAnubis(anubisSolverFixo(), new PassaporteAnubis))->renovar('trt23');
})->throws(AnubisFalhou::class, 'conexão');
