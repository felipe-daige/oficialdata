<?php

use App\Services\Api\EspecificacaoRegistradoresMatricula;
use App\Services\Api\ExemplosIntegracaoApi;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Http::preventStrayRequests();
});

function exemploPhpAutomatico(): Closure
{
    $exemplos = app(ExemplosIntegracaoApi::class)->para(app(EspecificacaoRegistradoresMatricula::class), 'https://api.exemplo.test');
    $arquivo = tempnam(sys_get_temp_dir(), 'exemplo-oficialdata-');
    file_put_contents($arquivo, $exemplos['php']['codigo']);
    try {
        return require $arquivo;
    } finally {
        unlink($arquivo);
    }
}

it('o exemplo preserva chave e dados após timeout e depois acompanha somente por GET', function () {
    $chamadas = [];
    Http::fake(function ($request) use (&$chamadas) {
        $chamadas[] = [$request->method(), $request->header('Idempotency-Key'), $request->body()];
        if (count($chamadas) === 1) {
            throw new ConnectionException('Resposta perdida depois do aceite.');
        }

        return Http::response(['code' => count($chamadas) === 2 ? 202 : 200, 'data' => [['protocolo' => '123']]], count($chamadas) === 2 ? 202 : 200);
    });
    $consultar = exemploPhpAutomatico();
    expect(fn () => $consultar('pedido-erp-1', 'token-ficticio'))->toThrow(ConnectionException::class);
    $guardado = json_decode(Storage::disk('local')->get(Storage::disk('local')->files('integracao-oficialdata')[0]), true);
    expect($guardado['chave'])->toBeUuid()
        ->and(json_encode($guardado))->not->toContain('token-ficticio');

    // Recarrega o código: o estado não depende de variável em memória nem de resposta recebida.
    $consultar = exemploPhpAutomatico();
    expect($consultar('pedido-erp-1', 'token-ficticio')['protocolo'])->toBe('123');
    expect($consultar('pedido-erp-1', 'token-ficticio')['resposta']['code'])->toBe(200);
    expect($chamadas[0])->toBe($chamadas[1])
        ->and($chamadas[2][0])->toBe('GET')
        ->and($chamadas[2][1])->toBeEmpty();
});

it('outro ID interno cria uma chave nova mesmo para o mesmo documento', function () {
    Http::fake(['*' => Http::response(['code' => 202, 'data' => [['protocolo' => '123']]], 202)]);
    $consultar = exemploPhpAutomatico();
    $consultar('pedido-1', 'token');
    $consultar('pedido-2', 'token');
    $chaves = Http::recorded()->map(fn ($par) => $par[0]->header('Idempotency-Key')[0]);
    expect($chaves->unique())->toHaveCount(2);
});

it('não reenvia um pedido sem protocolo após vencer a janela', function () {
    Http::fake(fn () => throw new ConnectionException('Timeout'));
    $consultar = exemploPhpAutomatico();
    expect(fn () => $consultar('pedido-1', 'token'))->toThrow(ConnectionException::class);
    $arquivo = collect(Storage::disk('local')->files('integracao-oficialdata'))->first(fn ($f) => str_ends_with($f, '.json'));
    $pedido = json_decode(Storage::disk('local')->get($arquivo), true);
    $pedido['criado_em'] = time() - 25 * 3600;
    Storage::disk('local')->put($arquivo, json_encode($pedido));
    Http::fake();

    expect(fn () => $consultar('pedido-1', 'token'))->toThrow(RuntimeException::class, 'Prazo de repetição vencido');
    Http::assertNothingSent();
});

it('recusa mudar os dados do mesmo pedido e impede execução concorrente', function () {
    Http::fake(['*' => Http::response(['code' => 202, 'data' => [['protocolo' => '123']]], 202)]);
    $consultar = exemploPhpAutomatico();
    $consultar('pedido-1', 'token');
    $arquivo = collect(Storage::disk('local')->files('integracao-oficialdata'))->first(fn ($f) => str_ends_with($f, '.json'));
    $pedido = json_decode(Storage::disk('local')->get($arquivo), true);
    $pedido['dados']['imovel_matricula'] = 'outra';
    Storage::disk('local')->put($arquivo, json_encode($pedido));
    Http::fake();
    expect(fn () => $consultar('pedido-1', 'token'))->toThrow(RuntimeException::class, 'outros dados');

    $fd = fopen(Storage::disk('local')->path($arquivo).'.lock', 'c');
    flock($fd, LOCK_EX);
    try {
        expect(fn () => $consultar('pedido-1', 'token'))->toThrow(RuntimeException::class, 'em andamento');
    } finally {
        fclose($fd);
    }
    Http::assertNothingSent();
});

it('a doc pública oferece exemplos automáticos e mantém o webhook em breve', function () {
    // View compartilhada também pela área logada, sem login nem consulta externa.
    $spec = app(EspecificacaoRegistradoresMatricula::class);
    expect($spec->integravel())->toBeTrue();
    $html = view('autenticado.apis.doc', ['spec' => $spec, 'precos' => ['BR' => 0.3]])->render();
    // 'Proteção automática' saiu da view em 0404dae8 (18/10/2026), quando cada POST passou a
    // iniciar uma consulta nova e a chave de idempotência deixou de ser oferecida.
    expect($html)->toContain('Node.js', 'PHP/Laravel', 'data-aba-codigo="node"')
        ->not->toContain('SUA_CHAVE_UNICA', '__DADOS_JSON__', '__ENDPOINT_JSON__');
    expect(App\Services\Api\WebhookApiService::ativo())->toBeFalse();
});
