<?php

use App\Services\Rpa\RpaClient;
use App\Services\Rpa\RpaDisponibilidade;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'rpa.base_url' => 'http://rpa:3000',
        'rpa.onr.base_url' => 'http://rpa-onr:3000',
        'rpa.token' => 'token-de-teste',
    ]);
});

it('pedido e orçamento com portão fechado não fazem HTTP', function () {
    config(['consultas.registradores.certidoes_tipo.habilitado' => false]);
    Http::fake();
    Http::preventStrayRequests();

    expect(app(RpaClient::class)->riCertidaoTipoPedido(['chave_idempotencia' => 'x']))->toBe(['estado' => 'PROTOCOLO_DESLIGADO']);
    Http::assertNothingSent();
});

it('os desfechos do pedido chegam como o robô disse', function (string $estado) {
    config(['consultas.registradores.certidoes_tipo.habilitado' => true]);
    Http::fake(['*/onr/certidao-tipo/pedido' => Http::response(['estado' => $estado, 'protocolo' => 'P26120100001D'])]);

    expect(app(RpaClient::class)->riCertidaoTipoPedido(['chave_idempotencia' => 'x'])['estado'])->toBe($estado);
})->with(['PROTOCOLADO', 'JA_EXISTE', 'AMBIGUO', 'NAO_ENVIADO', 'COTACAO_DIVERGENTE', 'TETO_EXCEDIDO', 'SEM_SALDO',
    'CREDITO_INDISPONIVEL', 'PROTOCOLO_DESLIGADO', 'PEDIDO_INVALIDO', 'CHAVE_DIVERGENTE', 'NAO_AUTORIZADO', 'ABANDONADO',
    'MODO_DIVERGENTE', 'TIPO_INDISPONIVEL', 'DADOS_RECUSADOS', 'PAR_NAO_MEDIDO']);

it('o preparo devolve modo e as respostas que não são falha', function (string $estado) {
    Http::fake(['*/onr/certidao-tipo/preparar' => Http::response(['estado' => $estado])]);

    expect(app(RpaClient::class)->riCertidaoTipoPreparar(['tipo' => '6'])['estado'])->toBe($estado);
})->with(['SUCESSO', 'TIPO_INDISPONIVEL', 'DADOS_RECUSADOS', 'PEDIDO_INVALIDO']);

it('o estado guardado chega como o robô disse', function (string $estado) {
    Http::fake(['*/onr/certidao-tipo/estado' => Http::response(['estado' => $estado])]);

    expect(app(RpaClient::class)->riCertidaoTipoEstado('5b0f0a5e-0000-4000-8000-000000000000')['estado'])->toBe($estado);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/onr/certidao-tipo/estado')
        && $r['chave_idempotencia'] === '5b0f0a5e-0000-4000-8000-000000000000');
})->with(['AUSENTE', 'AMBIGUO', 'PROTOCOLADO', 'JA_EXISTE', 'CHAVE_DIVERGENTE', 'PEDIDO_INVALIDO']);

it('falha nas certidões por tipo não derruba a pesquisa prévia de todos', function (string $codigo) {
    config(['consultas.registradores.certidoes_tipo.habilitado' => true]);
    Http::fake(['*/onr/certidao-tipo/*' => Http::response(['estado' => 'FALHA', 'codigo' => $codigo, 'mensagem' => 'x'])]);
    $d = new RpaDisponibilidade;
    $c = new RpaClient($d);
    foreach (range(1, 3) as $_) {
        $c->riCertidaoTipoPreparar(['tipo' => '6']);
        $c->riCertidaoTipoPedido(['chave_idempotencia' => 'x']);
        $c->riCertidaoTipoEstado('5b0f0a5e-0000-4000-8000-000000000000');
    }
    expect($d->disponivel())->toBeTrue();
})->with(['FONTE_EM_MANUTENCAO', 'TIMEOUT']);
