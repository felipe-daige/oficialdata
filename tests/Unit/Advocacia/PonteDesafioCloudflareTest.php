<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\PjeLegado\PonteNavegadorPje;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

/*
 * TJPB (16/11/2026): a consulta pública fica atrás do desafio do Cloudflare ("Um momento…"), que aparece
 * de forma intermitente. A ponte devolve os parâmetros do `turnstile.render` da página de desafio; o
 * LARAVEL resolve no 2Captcha (a chave nunca sai daqui) e manda o token de volta num pedido `TOKEN`.
 * Autorizado pelo Felipe. Medição em docs/provedores/tjpb/smokes.md.
 */

it('resolve o Turnstile da página de desafio com os parâmetros que o Cloudflare exige', function () {
    config(['services.twocaptcha.key' => 'chave-teste', 'services.twocaptcha.intervalo_segundos' => 0]);
    Http::fake([
        '*/createTask' => Http::response(['errorId' => 0, 'taskId' => 77]),
        '*/getTaskResult' => Http::response(['errorId' => 0, 'status' => 'ready', 'solution' => ['token' => 'tok-cf']]),
    ]);

    $token = (new TwoCaptcha)->resolverTurnstileDesafio('0x4AAAA', 'https://consultapublica.tjpb.jus.br/pje/x', 'managed', 'cdata', 'pagedata', 'UA/1');
    $tarefa = collect(Http::recorded())->map(fn ($p) => $p[0])->first(fn (Request $r) => str_ends_with($r->url(), '/createTask'))['task'];

    expect($token)->toBe('tok-cf')
        ->and($tarefa)->toMatchArray(['type' => 'TurnstileTaskProxyless', 'websiteKey' => '0x4AAAA',
            'action' => 'managed', 'data' => 'cdata', 'pagedata' => 'pagedata', 'userAgent' => 'UA/1']);
});

it('a ponte que devolve desafio recebe o token resolvido aqui e entrega a página liberada', function () {
    Storage::fake('local');
    Storage::disk('local')->put('rpa/pje-transporte/status.json', json_encode(['ts' => now()->toIso8601String()]));
    [$u1, $u2] = ['11111111-1111-4111-8111-111111111111', '22222222-2222-4222-8222-222222222222'];
    Str::createUuidsUsingSequence([Uuid::fromString($u1), Uuid::fromString($u2)]);
    Storage::disk('local')->put("rpa/pje-transporte/respostas/{$u1}.json", json_encode(['desafio' => [
        'sitekey' => '0x4AAAA', 'action' => 'managed', 'cData' => 'c', 'chlPageData' => 'p', 'ua' => 'UA/1',
        'url' => 'https://consultapublica.tjpb.jus.br/pje/ConsultaPublica/listView.seam']]));
    Storage::disk('local')->put("rpa/pje-transporte/respostas/{$u2}.json", json_encode(['http' => 200, 'corpo' => '<html>PJe</html>']));
    $solver = Mockery::mock(TwoCaptcha::class);
    $solver->shouldReceive('resolverTurnstileDesafio')->once()
        ->with('0x4AAAA', 'https://consultapublica.tjpb.jus.br/pje/ConsultaPublica/listView.seam', 'managed', 'c', 'p', 'UA/1')
        ->andReturn('tok-cf');
    app()->instance(TwoCaptcha::class, $solver);

    try {
        $r = app(PonteNavegadorPje::class)->requisitar('Abc1234567', 'https://consultapublica.tjpb.jus.br/pje/ConsultaPublica/listView.seam');
    } finally {
        Str::createUuidsNormally();
    }

    expect($r)->toBe(['http' => 200, 'corpo' => '<html>PJe</html>']);
});

it('desafio que o solver não resolve vira nulo — a busca dá retry, nunca nada consta', function () {
    Storage::fake('local');
    Storage::disk('local')->put('rpa/pje-transporte/status.json', json_encode(['ts' => now()->toIso8601String()]));
    $u1 = '33333333-3333-4333-8333-333333333333';
    Str::createUuidsUsingSequence([Uuid::fromString($u1)]);
    Storage::disk('local')->put("rpa/pje-transporte/respostas/{$u1}.json", json_encode(['desafio' => [
        'sitekey' => 'k', 'action' => 'managed', 'cData' => 'c', 'chlPageData' => 'p', 'ua' => 'UA', 'url' => 'https://consultapublica.tjpb.jus.br/pje/x']]));
    config(['consultas.providers.pje_legado.pausa_desafio_ms' => 0]);
    $solver = Mockery::mock(TwoCaptcha::class);
    $solver->shouldReceive('resolverTurnstileDesafio')->twice()->andReturnNull();
    app()->instance(TwoCaptcha::class, $solver);

    try {
        expect(app(PonteNavegadorPje::class)->requisitar('Abc1234567', 'https://consultapublica.tjpb.jus.br/pje/x', null, 5))->toBeNull();
    } finally {
        Str::createUuidsNormally();
    }
});

it('solver sobrecarregado ganha uma segunda tentativa antes de virar retry', function () {
    Storage::fake('local');
    Storage::disk('local')->put('rpa/pje-transporte/status.json', json_encode(['ts' => now()->toIso8601String()]));
    [$u1, $u2] = ['44444444-4444-4444-8444-444444444444', '55555555-5555-4555-8555-555555555555'];
    Str::createUuidsUsingSequence([Uuid::fromString($u1), Uuid::fromString($u2)]);
    Storage::disk('local')->put("rpa/pje-transporte/respostas/{$u1}.json", json_encode(['desafio' => [
        'sitekey' => 'k', 'action' => 'managed', 'cData' => 'c', 'chlPageData' => 'p', 'ua' => 'UA', 'url' => 'https://consultapublica.tjpb.jus.br/pje/x']]));
    Storage::disk('local')->put("rpa/pje-transporte/respostas/{$u2}.json", json_encode(['http' => 200, 'corpo' => 'ok']));
    config(['consultas.providers.pje_legado.pausa_desafio_ms' => 0]);
    $solver = Mockery::mock(TwoCaptcha::class);
    $solver->shouldReceive('resolverTurnstileDesafio')->twice()->andReturn(null, 'tok');
    app()->instance(TwoCaptcha::class, $solver);

    try {
        expect(app(PonteNavegadorPje::class)->requisitar('Abc1234567', 'https://consultapublica.tjpb.jus.br/pje/x'))->toBe(['http' => 200, 'corpo' => 'ok']);
    } finally {
        Str::createUuidsNormally();
    }
});

it('recusa a segunda despesa na sessão com teto, inclusive se a primeira tarefa não respondeu', function (?string $resultado) {
    Storage::fake('local');
    $disco = Storage::disk('local');
    $disco->put('rpa/pje-transporte/status.json', json_encode(['ts' => now()->toIso8601String()]));
    $ids = [Str::uuid(), Str::uuid(), Str::uuid()];
    Str::createUuidsUsingSequence($ids);
    $url = 'https://consultapublica.tjpb.jus.br/pje/ConsultaPublica/listView.seam';
    $desafio = json_encode(['desafio' => ['url' => $url]]);
    $disco->put("rpa/pje-transporte/respostas/{$ids[0]}.json", $desafio);
    $disco->put("rpa/pje-transporte/respostas/{$ids[1]}.json", $resultado === null ? $desafio : json_encode(['http' => 200, 'corpo' => 'ok']));
    $disco->put("rpa/pje-transporte/respostas/{$ids[2]}.json", $desafio);
    config(['consultas.providers.pje_legado.pausa_desafio_ms' => 0]);
    $solver = Mockery::mock(TwoCaptcha::class);
    $solver->shouldReceive('resolverTurnstileDesafio')->once()->andReturn($resultado);
    app()->instance(TwoCaptcha::class, $solver);
    $ponte = app(PonteNavegadorPje::class);
    $sessao = Str::random(10);

    try {
        $prazo = microtime(true) + 450;
        $r = $ponte->requisitar($sessao, $url, null, 115, $prazo, 1);
        expect($r['corpo'] ?? null)->toBe($resultado === null ? null : 'ok');
        expect($ponte->requisitar($sessao, $url, null, 115, $prazo, 1))->toBeNull();
        expect($ponte->desafiosResolvidos($sessao))->toBe($resultado === null ? 0 : 1);
    } finally {
        Str::createUuidsNormally();
    }
})->with(['tarefa paga' => ['ok'], 'resultado incerto' => [null]]);

it('não envia pedido vencido nem inicia despesa sem tempo suficiente para finalizar', function () {
    Storage::fake('local');
    $disco = Storage::disk('local');
    $disco->put('rpa/pje-transporte/status.json', json_encode(['ts' => now()->toIso8601String()]));
    $id = Str::uuid();
    Str::createUuidsUsingSequence([$id]);
    $url = 'https://consultapublica.tjpb.jus.br/pje/ConsultaPublica/listView.seam';
    $disco->put("rpa/pje-transporte/respostas/{$id}.json", json_encode(['desafio' => ['url' => $url]]));
    $solver = Mockery::mock(TwoCaptcha::class);
    $solver->shouldNotReceive('resolverTurnstileDesafio');
    app()->instance(TwoCaptcha::class, $solver);
    $ponte = app(PonteNavegadorPje::class);

    try {
        expect($ponte->requisitar('ForaTempo1', $url, null, 115, microtime(true) - 1, 1))->toBeNull();
        $disco->assertExists("rpa/pje-transporte/respostas/{$id}.json");
        expect($ponte->requisitar('ForaTempo1', $url, null, 115, microtime(true) + 15, 1))->toBeNull();
        $disco->assertMissing("rpa/pje-transporte/respostas/{$id}.json");
    } finally {
        Str::createUuidsNormally();
    }
});
