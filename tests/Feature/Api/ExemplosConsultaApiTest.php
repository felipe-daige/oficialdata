<?php

use App\Services\Api\EspecificacaoRegistradoresMatricula;
use App\Services\Api\ExemplosConsultaApi;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => Http::preventStrayRequests());

function exemploConsultaSimples(): Closure
{
    $codigo = app(ExemplosConsultaApi::class)->para(app(EspecificacaoRegistradoresMatricula::class), 'https://api.exemplo.test')['php']['codigo'];
    $arquivo = tempnam(sys_get_temp_dir(), 'consulta-simples-');
    file_put_contents($arquivo, $codigo);
    try {
        return require $arquivo;
    } finally {
        unlink($arquivo);
    }
}

it('exemplo PHP envia só token e dados, não retenta automaticamente e acompanha por GET', function () {
    $chamadas = [];
    Http::fake(function ($r) use (&$chamadas) {
        $chamadas[] = [$r->method(), $r->url(), $r->body(), $r->header('Idempotency-Key')];
        expect($r->header('Authorization'))->toBe(['Bearer token-ficticio']);
        if (count($chamadas) === 1) {
            throw new ConnectionException('Timeout');
        }

        return Http::response(['code' => $r->method() === 'POST' ? 202 : 200, 'data' => [['protocolo' => '123']]], $r->method() === 'POST' ? 202 : 200);
    });
    $consultar = exemploConsultaSimples();
    expect(fn () => $consultar('token-ficticio'))->toThrow(ConnectionException::class);
    expect($chamadas)->toHaveCount(1);
    expect($consultar('token-ficticio')['protocolo'])->toBe('123');
    expect($consultar('token-ficticio', null, '123')['resposta']['code'])->toBe(200);
    expect($chamadas[0])->toBe($chamadas[1])
        ->and($chamadas[2][0])->toBe('GET')
        ->and($chamadas[2][1])->toBe('https://api.exemplo.test/v1/consultas/123');
    foreach ($chamadas as $chamada) {
        expect($chamada[3])->toBeEmpty();
    }
});

it('todos os exemplos básicos não geram chave nem exigem identificador do ERP', function () {
    foreach (app(App\Services\Api\CatalogoApisProprias::class)->todas() as $spec) {
        foreach (app(ExemplosConsultaApi::class)->para($spec, 'https://api.exemplo.test') as $exemplo) {
            expect($exemplo['codigo'])->not->toContain('Idempotency-Key', 'pedidoId', 'randomUUID', 'Str::uuid', '__ENDPOINT_JSON__', '__DADOS_JSON__')
                ->toContain('/v1/consultas/', 'Cada POST inicia uma nova consulta')
                ->not->toContain('reaproveitam', '__JANELA_HORAS__')
                ->toMatch('/Authorization|withToken/');
        }
    }
});
