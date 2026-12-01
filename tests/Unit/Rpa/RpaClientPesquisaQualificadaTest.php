<?php

use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'rpa.base_url' => 'http://rpa:3000',
        'rpa.onr.base_url' => 'http://rpa-onr:3000',
        'rpa.token' => 'token-de-teste',
    ]);
});

it('pedido com portão fechado não faz HTTP', function () {
    config(['consultas.registradores.qualificada.habilitado' => false]);
    Http::fake();
    Http::preventStrayRequests();

    expect(app(RpaClient::class)->riCePedido(['chave_idempotencia' => 'x']))->toBe(['estado' => 'PROTOCOLO_DESLIGADO']);
    Http::assertNothingSent();
});

it('os desfechos do pedido chegam como o robô disse', function (string $estado) {
    config(['consultas.registradores.qualificada.habilitado' => true]);
    Http::fake(['*/onr/ce/pedido' => Http::response(['estado' => $estado, 'protocolo' => '123456'])]);

    expect(app(RpaClient::class)->riCePedido(['chave_idempotencia' => 'x'])['estado'])->toBe($estado);
})->with(['PROTOCOLADO', 'JA_EXISTE', 'AMBIGUO', 'NAO_ENVIADO', 'COTACAO_DIVERGENTE', 'ACIMA_DO_TETO',
    'SALDO_INSUFICIENTE', 'PROTOCOLO_DESLIGADO', 'PEDIDO_INVALIDO', 'CHAVE_DIVERGENTE', 'NAO_AUTORIZADO', 'ABANDONADO']);

it('o estado guardado chega como o robô disse', function (string $estado) {
    Http::fake(['*/onr/ce/estado' => Http::response(['estado' => $estado])]);

    expect(app(RpaClient::class)->riCeEstado('5b0f0a5e-0000-4000-8000-000000000000')['estado'])->toBe($estado);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/onr/ce/estado')
        && $r['chave_idempotencia'] === '5b0f0a5e-0000-4000-8000-000000000000');
})->with(['AUSENTE', 'NAO_ENVIADO', 'AMBIGUO', 'PROTOCOLADO', 'JA_EXISTE']);

it('o preparo vai à rota de cotação com os ordinais', function () {
    Http::fake(['*/onr/ce/preparar' => Http::response(['estado' => 'SUCESSO', 'total' => 7.62])]);

    $r = app(RpaClient::class)->riCePreparar(['uf' => 'SP', 'municipio' => 'SÃO PAULO', 'cartorios' => ['1']]);

    expect($r['estado'])->toBe('SUCESSO')->and($r['total'])->toBe(7.62);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/onr/ce/preparar') && $r['cartorios'] === ['1']);
});

it('falha na qualificada não derruba a pesquisa prévia de todos', function (string $codigo) {
    config(['consultas.registradores.qualificada.habilitado' => true]);
    Http::fake(['*/onr/ce/*' => Http::response(['estado' => 'FALHA', 'codigo' => $codigo, 'mensagem' => 'x'])]);
    $d = new App\Services\Rpa\RpaDisponibilidade;
    $c = new RpaClient($d);
    foreach (range(1, 3) as $_) {
        $c->riCePreparar(['uf' => 'SP']);
        $c->riCePedido(['chave_idempotencia' => 'x']);
        $c->riCeEstado('5b0f0a5e-0000-4000-8000-000000000000');
    }
    expect($d->disponivel())->toBeTrue();
})->with(['FONTE_EM_MANUTENCAO', 'TIMEOUT']);
