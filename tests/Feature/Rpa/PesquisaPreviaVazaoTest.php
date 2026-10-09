<?php

use App\Jobs\AcompanharPesquisaPreviaJob;
use App\Jobs\ProcessarPesquisaPreviaRpaJob;
use App\Models\PesquisaPreviaPedido;
use App\Models\User;
use App\Services\Rpa\PesquisaPreviaService;
use App\Services\Rpa\RpaDisponibilidade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Vazão da Pesquisa Prévia (2026-10-08). Medido: o robô pagava em segundos e seguia até 3 min
 * DENTRO da trava da conta esperando a origem responder — ~20 pedidos/hora. E o job que esbarrava
 * na trava da conta era descartado (`dontRelease`) sem ninguém reenfileirar: em rajada, só o
 * primeiro pedido andava; os outros ficavam ENFILEIRADOS para sempre, reservando caixa.
 */
beforeEach(function () {
    config()->set('rpa.token', 'tok');
    config()->set('rpa.ativo', true);
    config()->set('rpa.base_url', 'http://rpa:3000');
    config()->set('rpa.onr.permitir_protocolo', true);
    config()->set('rpa.onr.pagar_sem_esperar', true);
    config()->set('rpa.onr.cobertura_por_uf.SP.valor', 7.62);
    app(RpaDisponibilidade::class)->fechar();
    app(\App\Services\Rpa\SaldoOnr::class)->esquecer();
});

/** @param array<string, mixed> $extra */
function pedidoVazao(array $extra = []): PesquisaPreviaPedido
{
    return PesquisaPreviaPedido::create([
        'user_id' => User::factory()->create()->id,
        'conta' => 'pj-a1',
        'idempotency_key' => (string) Str::uuid(),
        'documento' => '44227304873',
        'uf' => 'SP',
        'finalidade' => 2,
        'estado' => PesquisaPreviaPedido::ENFILEIRADO,
        'enfileirado_em' => now(),
        ...$extra,
    ]);
}

/** Pedido já criado no portal, pronto para pagar. */
function pedidoCriadoVazao(array $extra = []): PesquisaPreviaPedido
{
    return pedidoVazao([
        'estado' => PesquisaPreviaPedido::CRIADO,
        'protocolo' => 'PB'.Str::random(8), 'pesquisa_slug' => (string) Str::uuid(),
        'cobranca_uuid' => (string) Str::uuid(), 'valor_orcado' => 7.62,
        ...$extra,
    ]);
}

function robotPagaSemEsperar(): void
{
    Http::fake([
        'rpa:3000/onr/pnb/saldo' => Http::response(['estado' => 'SUCESSO', 'saldo' => 99.64], 200),
        'rpa:3000/onr/pnb/pagar' => Http::response([
            'estado' => 'SUCESSO', 'status' => null, 'respondido' => false, 'resultado' => null,
            'pagamento' => ['status' => 'Efetivado', 'valor' => 7.62, 'saldoAntes' => 99.64, 'saldoDepois' => 92.02],
        ], 200),
    ]);
}

it('paga pedindo ao robô para NÃO esperar a origem, e agenda o acompanhamento', function () {
    Queue::fake();
    robotPagaSemEsperar();
    $pedido = pedidoCriadoVazao();

    (new ProcessarPesquisaPreviaRpaJob($pedido->id))->handle(app(PesquisaPreviaService::class));

    Http::assertSent(fn ($req) => str_contains($req->url(), '/onr/pnb/pagar') && $req['esperar'] === false);
    expect($pedido->refresh()->estado)->toBe(PesquisaPreviaPedido::PAGO)
        ->and((float) $pedido->valor_pago)->toBe(7.62);
    Queue::assertPushed(AcompanharPesquisaPreviaJob::class, fn ($job) => $job->pedidoId === $pedido->id);
});

it('com o interruptor desligado, paga esperando a origem como antes', function () {
    config()->set('rpa.onr.pagar_sem_esperar', false);
    Queue::fake();
    Http::fake([
        'rpa:3000/onr/pnb/saldo' => Http::response(['estado' => 'SUCESSO', 'saldo' => 99.64], 200),
        'rpa:3000/onr/pnb/pagar' => Http::response([
            'estado' => 'SUCESSO', 'status' => 'Respondido', 'respondido' => true,
            'pagamento' => ['status' => 'Efetivado', 'valor' => 7.62],
        ], 200),
    ]);
    $pedido = pedidoCriadoVazao();

    (new ProcessarPesquisaPreviaRpaJob($pedido->id))->handle(app(PesquisaPreviaService::class));

    Http::assertSent(fn ($req) => str_contains($req->url(), '/onr/pnb/pagar') && $req['esperar'] === true);
    expect($pedido->refresh()->estado)->toBe(PesquisaPreviaPedido::RESPONDIDO);
    Queue::assertNotPushed(AcompanharPesquisaPreviaJob::class);
});

it('ao terminar, chama o próximo pedido ENFILEIRADO da MESMA conta — e não o de outra', function () {
    Queue::fake();
    robotPagaSemEsperar();
    $atual = pedidoCriadoVazao();
    $proximo = pedidoVazao(['enfileirado_em' => now()->subSeconds(20)]);
    $depois = pedidoVazao(['enfileirado_em' => now()->subSeconds(5)]);
    $outraConta = pedidoVazao(['conta' => 'principal', 'enfileirado_em' => now()->subMinute()]);

    (new ProcessarPesquisaPreviaRpaJob($atual->id))->handle(app(PesquisaPreviaService::class));

    Queue::assertPushed(ProcessarPesquisaPreviaRpaJob::class, fn ($job) => $job->pedidoId === $proximo->id);
    Queue::assertNotPushed(ProcessarPesquisaPreviaRpaJob::class, fn ($job) => in_array($job->pedidoId, [$depois->id, $outraConta->id], true));
});

it('a varredura acorda o pedido ENFILEIRADO esquecido, um por conta, e nunca um adiado', function () {
    Queue::fake();
    $velho = pedidoVazao(['enfileirado_em' => now()->subMinutes(3)]);
    pedidoVazao(['enfileirado_em' => now()->subMinutes(2)]);
    $outraConta = pedidoVazao(['conta' => 'principal', 'enfileirado_em' => now()->subMinutes(2)]);
    // Recém-criado: o dispatch dele ainda está na fila — acordar agora seria duplicata.
    pedidoVazao(['conta' => 'pj-b2', 'enfileirado_em' => now()]);
    // Adiado por falta de saldo: já tem o próprio retorno agendado, e cada volta conta tentativa.
    pedidoVazao(['conta' => 'pj-c3', 'enfileirado_em' => now()->subMinutes(5), 'tentativas' => 1, 'erro' => ['codigo' => 'SEM_SALDO']]);

    $this->artisan('rpa:pesquisa-previa-despachar')->assertSuccessful();

    Queue::assertPushed(ProcessarPesquisaPreviaRpaJob::class, 2);
    Queue::assertPushed(ProcessarPesquisaPreviaRpaJob::class, fn ($job) => $job->pedidoId === $velho->id);
    Queue::assertPushed(ProcessarPesquisaPreviaRpaJob::class, fn ($job) => $job->pedidoId === $outraConta->id);
});

it('acompanha o pedido pago enquanto a origem processa, com intervalo crescente', function () {
    Queue::fake();
    Http::fake(['rpa:3000/onr/pnb/resultado' => Http::response(['estado' => 'SUCESSO', 'status' => 'Processando', 'resultado' => null], 200)]);
    $pedido = pedidoCriadoVazao(['estado' => PesquisaPreviaPedido::PAGO, 'pago_em' => now()]);

    (new AcompanharPesquisaPreviaJob($pedido->id, 3))->handle(app(PesquisaPreviaService::class));

    expect($pedido->refresh()->estado)->toBe(PesquisaPreviaPedido::PAGO);
    Queue::assertPushed(AcompanharPesquisaPreviaJob::class, fn ($job) => $job->pedidoId === $pedido->id && $job->volta === 4);
    expect(AcompanharPesquisaPreviaJob::intervaloSegundos(1))->toBeLessThan(AcompanharPesquisaPreviaJob::intervaloSegundos(8));
});

it('origem respondeu: grava o resultado e para de acompanhar', function () {
    Queue::fake();
    Http::fake(['rpa:3000/onr/pnb/resultado' => Http::response([
        'estado' => 'SUCESSO', 'status' => 'Respondido',
        'resultado' => ['status_pesquisa' => 'Respondido', 'total_itens' => 1, 'itens' => [['cartorio' => 'RI X', 'gerou_ocorrencias' => false]]],
    ], 200)]);
    $pedido = pedidoCriadoVazao(['estado' => PesquisaPreviaPedido::PAGO, 'pago_em' => now()]);

    (new AcompanharPesquisaPreviaJob($pedido->id))->handle(app(PesquisaPreviaService::class));

    expect($pedido->refresh()->estado)->toBe(PesquisaPreviaPedido::RESPONDIDO)
        ->and($pedido->resultado['total_itens'])->toBe(1);
    Queue::assertNotPushed(AcompanharPesquisaPreviaJob::class);
});

it('passada a janela, para e deixa a entrega tardia com a varredura de sempre', function () {
    Queue::fake();
    Http::fake();
    $pedido = pedidoCriadoVazao(['estado' => PesquisaPreviaPedido::PAGO, 'pago_em' => now()->subMinutes(30)]);

    (new AcompanharPesquisaPreviaJob($pedido->id, 40))->handle(app(PesquisaPreviaService::class));

    Http::assertNothingSent();
    Queue::assertNotPushed(AcompanharPesquisaPreviaJob::class);
});

/**
 * 2026-10-08, pedido 27 (lote 906): logo depois do débito o PNB ainda mostra a pesquisa como
 * "Aguardando pagamento". `estadoPorStatus` traduzia isso para CRIADO — um pedido PAGO voltava a
 * "criado", o acompanhamento parava (não era mais PAGO) e o pedido ficava no estado que o sistema
 * PAGA. No modo antigo o robô esperava a resposta e o estado transitório nunca aparecia.
 */
it('pedido já pago não volta a CRIADO quando a origem ainda mostra "Aguardando pagamento"', function () {
    Queue::fake();
    Http::fake(['rpa:3000/onr/pnb/resultado' => Http::response(['estado' => 'SUCESSO', 'status' => 'Aguardando pagamento', 'resultado' => null], 200)]);
    $pedido = pedidoCriadoVazao(['estado' => PesquisaPreviaPedido::PAGO, 'pago_em' => now(), 'status_pagamento' => 'Efetivado']);

    (new AcompanharPesquisaPreviaJob($pedido->id, 2))->handle(app(PesquisaPreviaService::class));

    expect($pedido->refresh()->estado)->toBe(PesquisaPreviaPedido::PAGO);
    Queue::assertPushed(AcompanharPesquisaPreviaJob::class, fn ($job) => $job->pedidoId === $pedido->id && $job->volta === 3);
});

it('pedido ainda não pago segue podendo voltar a CRIADO pela origem (reconciliação)', function () {
    Http::fake(['rpa:3000/onr/pnb/resultado' => Http::response(['estado' => 'SUCESSO', 'status' => 'Aguardando pagamento', 'resultado' => null], 200)]);
    $pedido = pedidoCriadoVazao(['estado' => PesquisaPreviaPedido::PAGO, 'pago_em' => null, 'status_pagamento' => null,
        'erro' => ['codigo' => PesquisaPreviaPedido::ERRO_PAGAMENTO_SEM_CONFIRMACAO]]);

    app(PesquisaPreviaService::class)->buscarResultado($pedido);

    expect($pedido->refresh()->estado)->toBe(PesquisaPreviaPedido::CRIADO);
});
