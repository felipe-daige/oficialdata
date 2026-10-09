<?php

use App\Services\Rpa\RpaClient;
use App\Services\Rpa\RpaDisponibilidade;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

/**
 * Robôs próprios do RI Digital — conferência (docs/provedores/onr/robos-matricula-certidao.md).
 * Pedido #85 (2026-10-08): o recibo do cartório saiu como certidão porque a revenda só baixa o
 * 1º anexo. Aqui a escolha é do documento que PROVA ser a certidão.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'rpa.token' => 'tok',
        'rpa.onr.base_url' => 'http://rpa-onr:3000',
        'rpa.onr.conta' => 'pj-a1',
    ]);
});

it('espiar a listagem vai ao nó do ONR e não mexe no disjuntor da pesquisa prévia', function () {
    Http::fake(['rpa-onr:3000/*' => Http::response(['estado' => 'FALHA', 'codigo' => 'TIMEOUT'], 200)]);

    foreach (range(1, 3) as $_) {
        app(RpaClient::class)->riEspiar('certidao');
    }

    Http::assertSent(fn ($r) => $r->url() === 'http://rpa-onr:3000/onr/ridigital/espiar' && $r['servico'] === 'certidao');
    expect(app(RpaDisponibilidade::class)->disponivel())->toBeTrue();
});

it('espiar o detalhe de um pedido manda o IDPedido junto com o serviço', function () {
    Http::fake(['rpa-onr:3000/*' => Http::response(['estado' => 'SUCESSO'], 200)]);

    app(RpaClient::class)->riEspiar('certidao', '45468045');

    $enviados = Http::recorded()->map(fn ($par) => [$par[0]->url(), $par[0]->data()])->all();
    expect($enviados)->toBe([
        ['http://rpa-onr:3000/onr/ridigital/espiar', ['servico' => 'certidao', 'id_pedido' => '45468045']],
    ]);
});

it('espiar sem IDPedido não manda id_pedido: o nó lê a listagem', function () {
    Http::fake(['rpa-onr:3000/*' => Http::response(['estado' => 'SUCESSO'], 200)]);

    app(RpaClient::class)->riEspiar('certidao');
    app(RpaClient::class)->riEspiar('certidao', null);
    app(RpaClient::class)->riEspiar('certidao', '');

    $corpos = Http::recorded()->map(fn ($par) => $par[0]->data())->all();
    expect($corpos)->toBe([['servico' => 'certidao'], ['servico' => 'certidao'], ['servico' => 'certidao']]);
});

/**
 * Leitura da CERTIDÃO no nó do ONR: a listagem de "Meus pedidos" e o download de UM anexo. R$ 0 —
 * só lê. As duas rotas ficam FORA do disjuntor da Pesquisa Prévia (`ROTAS_ONR_FORA_DO_DISJUNTOR`).
 */
it('a listagem e o documento da certidão vão ao nó do ONR com protocolo e anexo', function () {
    Http::fake(['rpa-onr:3000/*' => Http::response(['estado' => 'SUCESSO', 'pedidos' => []], 200)]);

    $c = app(RpaClient::class);
    $c->riCertidaoListagem('P26100250427D');
    $c->riCertidaoDocumento('P26100250427D', '52444574');

    $enviados = Http::recorded()->map(fn ($par) => [$par[0]->url(), $par[0]->data()])->all();
    expect($enviados)->toBe([
        ['http://rpa-onr:3000/onr/certidao/listagem', ['protocolo' => 'P26100250427D']],
        ['http://rpa-onr:3000/onr/certidao/documento', ['protocolo' => 'P26100250427D', 'anexo_id' => '52444574']],
    ]);
});

it('a listagem da certidão sem protocolo não manda protocolo: o nó lê todos os pedidos', function () {
    Http::fake(['rpa-onr:3000/*' => Http::response(['estado' => 'SUCESSO'], 200)]);

    app(RpaClient::class)->riCertidaoListagem();
    app(RpaClient::class)->riCertidaoListagem(null);
    app(RpaClient::class)->riCertidaoListagem('');

    $corpos = Http::recorded()->map(fn ($par) => $par[0]->data())->all();
    expect($corpos)->toBe([[], [], []]);
});

// Os dois códigos que de fato abrem o disjuntor numa rota que o alimenta: `FONTE_EM_MANUTENCAO` na
// primeira, `TIMEOUT` na segunda seguida. Um código qualquer (`SELETOR_AUSENTE`) não o abriria nem
// com a rota registrada — a asserção passaria vazia.
it('falha na listagem ou no documento da certidão não abre o disjuntor da pesquisa prévia', function (string $codigo) {
    Http::fake(['rpa-onr:3000/*' => Http::response(['estado' => 'FALHA', 'codigo' => $codigo], 200)]);

    foreach (range(1, 3) as $_) {
        app(RpaClient::class)->riCertidaoListagem('P26100250427D');
        app(RpaClient::class)->riCertidaoDocumento('P26100250427D', '52444574');
    }

    $d = app(RpaDisponibilidade::class);
    expect($d->disponivel())->toBeTrue()
        ->and($d->falhasSeguidas())->toBe(0);
})->with(['FONTE_EM_MANUTENCAO', 'TIMEOUT']);

it('o teto do documento da certidão é o dela: o da VM não vaza para cá', function () {
    config([
        'rpa.onr.ri_listagem_timeout' => 91,
        'rpa.onr.ri_documento_timeout' => 241, // da VM
        'rpa.onr.ri_certidao_documento_timeout' => 151,
    ]);
    $tetos = [];
    Http::fake(function ($request, $options) use (&$tetos) {
        $tetos[basename($request->url())] = $options['timeout'];

        return Http::response(['estado' => 'SUCESSO'], 200);
    });

    app(RpaClient::class)->riCertidaoListagem('P26100250427D');
    app(RpaClient::class)->riCertidaoDocumento('P26100250427D', '52444574');

    expect($tetos)->toBe(['listagem' => 91, 'documento' => 151]);
});

it('a config declara o teto do documento da certidão e o máximo de anexos baixados por conferência', function () {
    expect(config('rpa.onr.ri_certidao_documento_timeout'))->toBeInt()->toBeGreaterThan(0)
        ->and(config('rpa.onr.ri_certidao_max_anexos'))->toBeInt()->toBeGreaterThan(0);
});
