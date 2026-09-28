<?php

use App\Support\Egresso\ContadorBytes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Cache::flush();
    config()->set('egresso.contador.ativo', true);
    config()->set('rpa.proxy_residencial', ['ativo' => true, 'host' => 'res.test', 'porta' => 1, 'usuario' => 'u', 'senha' => 's']);
});

function ctbHoje(): array
{
    return ContadorBytes::ler(now('America/Sao_Paulo')->format('Y-m-d'));
}

it('conta por saída e host de origem só quem sai por proxy', function () {
    Http::fake(['*' => Http::response(str_repeat('x', 1000))]);

    Http::withOptions(['proxy' => 'http://u:s_country-br@res.test:1'])->get('https://origem.test/a');
    Http::withOptions(['proxy' => 'http://u:s_country-br@res.test:1'])->get('https://origem.test/b');
    Http::get('https://direta.test/');

    expect(ctbHoje())->toHaveKey('residencial')
        ->and(ctbHoje()['residencial']['origem.test']['requisicoes'])->toBe(2)
        ->and(ctbHoje())->not->toHaveKey('direto');
});

it('não quebra o transferStats do Laravel', function () {
    Http::fake(['*' => Http::response('ok')]);

    $r = Http::withOptions(['proxy' => 'http://u:s@res.test:1'])->get('https://origem.test/');

    expect($r->transferStats)->not->toBeNull();
});

it('cache quebrado não derruba a requisição', function () {
    Http::fake(['*' => Http::response('ok')]);
    Cache::shouldReceive('add')->andThrow(new RuntimeException('cache fora'));
    Cache::shouldReceive('get')->andReturn(null);

    expect(Http::withOptions(['proxy' => 'http://u:s@res.test:1'])->get('https://origem.test/')->body())->toBe('ok');
});
