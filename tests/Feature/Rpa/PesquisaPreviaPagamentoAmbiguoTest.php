<?php

use App\Models\PesquisaPreviaPedido;
use App\Models\User;
use App\Services\Rpa\PesquisaPreviaService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Pagamento sem resposta é pagamento AMBÍGUO, nunca pendente.
 *
 * Lote 889 (2026-10-08): o `PATCH` do pagamento levou segundos, mas a chamada `/onr/pnb/pagar` também
 * espera a resposta e baixa o resultado inteiro — 677 s para um CNPJ grande. O Laravel desistiu aos
 * 180 s e o pedido voltou para `CRIADO`, com o dinheiro já fora. `CRIADO` é "pendente de pagamento":
 * outro run do job pagaria de novo. Na dúvida, assumir pago custa uma espera; assumir pendente
 * custa um emolumento em dobro.
 */
uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('rpa.token', 'token-de-teste');
    config()->set('rpa.base_url', 'http://rpa:3000');
    config()->set('rpa.onr.permitir_protocolo', true);
});

function pedidoPendenteDePagamento(): PesquisaPreviaPedido
{
    return PesquisaPreviaPedido::create([
        'user_id' => User::factory()->create()->id, 'documento' => '33000167000101', 'uf' => 'SP',
        'estado' => PesquisaPreviaPedido::CRIADO, 'protocolo' => 'PB261000034475',
        'pesquisa_slug' => '8410979f-7779-4836-82bf-4b1d50e3464b',
        'cobranca_uuid' => '96848877-1e65-49d0-8de0-32336400f78c', 'valor_orcado' => 7.62,
    ]);
}

it('timeout no pagamento não volta o pedido para pendente', function () {
    $pedido = pedidoPendenteDePagamento();
    Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out after 180002 milliseconds'));

    $depois = app(PesquisaPreviaService::class)->pagar($pedido);

    expect($depois->estado)->toBe(PesquisaPreviaPedido::PAGO)
        ->and($depois->pagamentoSemConfirmacao())->toBeTrue();
});

it('pendura da origem no pagamento também é ambígua', function (string $codigo) {
    $pedido = pedidoPendenteDePagamento();
    Http::fake(['rpa:3000/onr/pnb/pagar' => Http::response(['estado' => 'FALHA', 'codigo' => $codigo, 'mensagem' => 'x'], 200)]);

    expect(app(PesquisaPreviaService::class)->pagar($pedido)->estado)->toBe(PesquisaPreviaPedido::PAGO);
})->with(['TIMEOUT', 'RPA_INALCANCAVEL']);

it('pedido com pagamento ambíguo nunca é pago de novo', function () {
    $pedido = pedidoPendenteDePagamento();
    Http::fake(fn () => throw new ConnectionException('cURL error 28'));
    $depois = app(PesquisaPreviaService::class)->pagar($pedido);

    Http::fake();
    expect(fn () => app(PesquisaPreviaService::class)->pagar($depois))->toThrow(RuntimeException::class);
    Http::assertNothingSent();
});

it('recusa explícita da origem sem débito continua pendente', function () {
    $pedido = pedidoPendenteDePagamento();
    Http::fake(['rpa:3000/onr/pnb/pagar' => Http::response([
        'estado' => 'FALHA', 'codigo' => 'SALDO', 'mensagem' => 'sem saldo',
        'contexto' => ['saldoAntes' => 3.00, 'saldoDepois' => 3.00, 'debitouMesmoComErro' => false],
    ], 200)]);

    expect(app(PesquisaPreviaService::class)->pagar($pedido)->estado)->toBe(PesquisaPreviaPedido::CRIADO);
});

it('quando o resultado confirma o pagamento ambíguo, o emolumento entra no ledger uma vez', function () {
    $pedido = pedidoPendenteDePagamento();
    Http::fake(fn () => throw new ConnectionException('cURL error 28'));
    $pedido = app(PesquisaPreviaService::class)->pagar($pedido);
    expect(\App\Models\ProvedorCusto::where('provedor', 'ridigital')->count())->toBe(0);

    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(['rpa:3000/onr/pnb/resultado' => Http::response([
        'estado' => 'SUCESSO', 'status' => 'Respondido', 'resultado' => ['total_itens' => 1, 'itens' => []],
    ], 200)]);
    $servico = app(PesquisaPreviaService::class);
    $pedido = $servico->buscarResultado($pedido);
    $servico->buscarResultado($pedido->forceFill(['estado' => PesquisaPreviaPedido::PAGO]));

    expect($pedido->estado)->toBe(PesquisaPreviaPedido::RESPONDIDO)
        ->and($pedido->pagamentoSemConfirmacao())->toBeFalse()
        ->and(\App\Models\ProvedorCusto::where('provedor', 'ridigital')->count())->toBe(1)
        ->and((float) \App\Models\ProvedorCusto::where('provedor', 'ridigital')->sole()->custo_reais)->toBe(7.62);
});

/**
 * Um download de resultado por pedido. Lote 889: o Laravel desistiu aos 180 s, o robô seguiu
 * baixando, e o comando de entrega pediu de novo 16 vezes em 1 h — cada pedido abandonado ficou na
 * fila serial do robô e rodou inteiro (~10 min), segurando ONR, TJMG, JUCER e PJe por horas.
 */
it('não pede o resultado de novo enquanto o download anterior não voltou', function () {
    $pedido = pedidoPendenteDePagamento();
    $pedido->update(['estado' => PesquisaPreviaPedido::PAGO]);
    $chamadas = 0;
    Http::fake(function () use (&$chamadas) {
        $chamadas++;
        throw new ConnectionException('cURL error 28');
    });
    $servico = app(PesquisaPreviaService::class);

    $servico->buscarResultado($pedido);
    $servico->buscarResultado($pedido->refresh());

    expect($chamadas)->toBe(1);
});

it('a trava sai quando o resultado volta, e a próxima busca acontece', function () {
    $pedido = pedidoPendenteDePagamento();
    $pedido->update(['estado' => PesquisaPreviaPedido::PAGO]);
    Http::fake(['rpa:3000/onr/pnb/resultado' => Http::response(['estado' => 'SUCESSO', 'status' => 'Processando'], 200)]);
    $servico = app(PesquisaPreviaService::class);

    $servico->buscarResultado($pedido);
    $servico->buscarResultado($pedido->refresh());

    Http::assertSentCount(2);
});

it('a busca do resultado espera mais que a chamada comum ao robô', function () {
    expect((int) config('rpa.onr.resultado_timeout'))->toBeGreaterThan((int) config('rpa.timeout'));
});

/**
 * O `pagar` do robô paga, espera a resposta (até 180 s) e baixa o resultado: com 180 s de timeout no
 * Laravel, qualquer download não trivial virava "sem resposta". O teto tem de caber no job (300 s),
 * senão o worker mata o job no meio da chamada.
 */
it('o pagamento espera mais que a chamada comum e cabe no job da fila rpa', function () {
    $pagar = (int) config('rpa.onr.pagar_timeout');

    expect($pagar)->toBeGreaterThan((int) config('rpa.timeout'))
        ->and($pagar)->toBeLessThan((new App\Jobs\ProcessarPesquisaPreviaRpaJob(1))->timeout);
});

/**
 * Nó próprio do ONR (`rpa-onr`): fila serial só dele e conta PJ por certificado, sem recriar o
 * `rpa-1`. Vazio = tudo como antes, no nó principal.
 */
it('rotas do ONR vão para o nó próprio quando ele está configurado', function () {
    config()->set('rpa.onr.base_url', 'http://rpa-onr:3000');
    Http::fake(['rpa-onr:3000/*' => Http::response(['estado' => 'SUCESSO', 'status' => 'Processando'], 200)]);

    app(App\Services\Rpa\RpaClient::class)->resultadoPesquisa('slug');

    Http::assertSent(fn ($req) => str_starts_with($req->url(), 'http://rpa-onr:3000/onr/pnb/resultado'));
});

it('sem nó próprio, as rotas do ONR seguem no nó principal', function () {
    config()->set('rpa.onr.base_url', '');
    Http::fake(['rpa:3000/*' => Http::response(['estado' => 'SUCESSO', 'status' => 'Processando'], 200)]);

    app(App\Services\Rpa\RpaClient::class)->resultadoPesquisa('slug');

    Http::assertSent(fn ($req) => str_starts_with($req->url(), 'http://rpa:3000/onr/pnb/resultado'));
});

/**
 * Virada de conta com pedido em voo: o pedido 17 (lote 889) é da conta pessoal, e a PJ não enxerga
 * pedido de outra conta. Rotear `/onr/*` só pela config global deixaria ele sem entrega para sempre.
 */
it('pedido de outra conta segue no nó onde a sessão dele vive', function () {
    config()->set('rpa.onr.base_url', 'http://rpa-onr:3000');
    config()->set('rpa.onr.conta', 'pj-a1');
    Http::fake(['*' => Http::response(['estado' => 'SUCESSO', 'status' => 'Processando'], 200)]);

    $antigo = pedidoPendenteDePagamento();
    $antigo->update(['estado' => PesquisaPreviaPedido::PAGO, 'conta' => 'principal']);
    app(PesquisaPreviaService::class)->buscarResultado($antigo);

    Http::assertSent(fn ($req) => str_starts_with($req->url(), 'http://rpa:3000/onr/pnb/resultado'));
    Http::assertNotSent(fn ($req) => str_starts_with($req->url(), 'http://rpa-onr:3000'));
});

it('pedido da conta atual vai ao nó próprio dela', function () {
    config()->set('rpa.onr.base_url', 'http://rpa-onr:3000');
    config()->set('rpa.onr.conta', 'pj-a1');
    Http::fake(['*' => Http::response(['estado' => 'SUCESSO', 'status' => 'Processando'], 200)]);

    $novo = pedidoPendenteDePagamento();
    $novo->update(['estado' => PesquisaPreviaPedido::PAGO, 'conta' => 'pj-a1']);
    app(PesquisaPreviaService::class)->buscarResultado($novo);

    Http::assertSent(fn ($req) => str_starts_with($req->url(), 'http://rpa-onr:3000/onr/pnb/resultado'));
});
