<?php

use App\Services\Consultas\ClassificadorCodigo;
use App\Services\Consultas\Providers\InfoSimplesProvider;
use Illuminate\Support\Facades\Http;

it('allowlist de CNPJ não bloqueia consulta por chave_acesso (clearance)', function () {
    config()->set('consultas.infosimples_teste_cnpjs', ['11111111111111']);
    config()->set('consultas.providers.infosimples.token', 'tok');

    Http::fake(['api.infosimples.com/*' => Http::response(['code' => 200, 'data' => [[]]], 200)]);

    $provider = new InfoSimplesProvider(new ClassificadorCodigo);
    $resp = $provider->consultar('receita-federal/nfe', ['chave_acesso' => str_repeat('5', 44)]);

    expect($resp->status)->toBe('sucesso');
    Http::assertSent(fn ($req) => str_contains($req->url(), 'receita-federal/nfe'));
});

it('allowlist de CNPJ continua bloqueando CNPJ fora da lista', function () {
    config()->set('consultas.infosimples_teste_cnpjs', ['11111111111111']);

    Http::fake();
    $provider = new InfoSimplesProvider(new ClassificadorCodigo);
    $resp = $provider->consultar('receita-federal/pgfn', ['cnpj' => '99999999999999']);

    expect($resp->status)->toBe('nao_aplicavel');
    Http::assertNothingSent();
});

it('usa o timeout por slug em origem lenta e cai no global no resto', function () {
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('consultas.providers.infosimples.timeout', 120);
    config()->set('consultas.providers.infosimples.timeout_por_slug', ['ibama/autuacoes' => 300]);

    Http::fake(['api.infosimples.com/*' => Http::response(['code' => 200, 'data' => [[]]], 200)]);
    $provider = new InfoSimplesProvider(new ClassificadorCodigo);

    // O IBAMA leva ~213s na média medida: com o default de 120s a chamada volta 605 (timeout)
    // como se fosse falha nossa. O timeout viaja no CORPO da requisição, para a InfoSimples.
    $provider->consultar('ibama/autuacoes', ['cnpj' => '11111111111111', 'ano' => '2025']);
    Http::assertSent(fn ($req) => $req['timeout'] === 300);

    Http::fake(['api.infosimples.com/*' => Http::response(['code' => 200, 'data' => [[]]], 200)]);
    $provider->consultar('portal-transparencia/ceis', ['cnpj' => '11111111111111']);
    Http::assertSent(fn ($req) => $req['timeout'] === 120);
});

it('clampa o timeout por slug para não estourar o teto do worker', function () {
    config()->set('consultas.providers.infosimples.token', 'tok');
    // Config mal calibrada não pode matar o job: o worker roda com --timeout=600 e o HTTP local
    // usa timeout+10, então o valor efetivo tem de ficar abaixo disso.
    config()->set('consultas.providers.infosimples.timeout_por_slug', ['x/lento' => 9000, 'x/curto' => 1]);

    Http::fake(['api.infosimples.com/*' => Http::response(['code' => 200, 'data' => [[]]], 200)]);
    $provider = new InfoSimplesProvider(new ClassificadorCodigo);

    $provider->consultar('x/lento', ['cnpj' => '11111111111111']);
    Http::assertSent(fn ($req) => $req['timeout'] === 580);

    Http::fake(['api.infosimples.com/*' => Http::response(['code' => 200, 'data' => [[]]], 200)]);
    $provider->consultar('x/curto', ['cnpj' => '11111111111111']);
    Http::assertSent(fn ($req) => $req['timeout'] === 15);
});
