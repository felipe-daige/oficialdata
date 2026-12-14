<?php

use App\Jobs\ProcessarPesquisaPreviaRpaJob;
use App\Models\PesquisaPreviaPedido;
use App\Models\User;
use App\Services\Rpa\Dto\PesquisaPreviaConsulta;
use App\Services\Rpa\EstadoLeitura;
use App\Services\Rpa\PesquisaPreviaService;
use App\Services\Rpa\RpaClient;
use App\Services\Rpa\RpaDisponibilidade;
use App\Services\Rpa\RpaPesquisaPreviaAdapter;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * A fila Laravel->RPA (a arquitetura do Felipe: sempre fila, para não ter conflito de sessão).
 */
beforeEach(function () {
    config()->set('rpa.token', 'tok');
    config()->set('rpa.ativo', true);
    config()->set('rpa.base_url', 'http://rpa:3000');
    app(RpaDisponibilidade::class)->fechar();
    app(\App\Services\Rpa\SaldoOnr::class)->esquecer();
});

/** @param array<string, mixed> $extra */
function pedidoDeTeste(array $extra = []): PesquisaPreviaPedido
{
    return PesquisaPreviaPedido::create([
        'user_id' => User::factory()->create()->id,
        'conta' => 'principal',
        'idempotency_key' => (string) Str::uuid(),
        'documento' => '44227304873',
        'uf' => 'SP',
        'finalidade' => 2,
        'estado' => PesquisaPreviaPedido::ENFILEIRADO,
        ...$extra,
    ]);
}

it('🔴 serializa por CONTA — dois pedidos da mesma conta não rodam juntos', function () {
    $pedido = pedidoDeTeste(['conta' => 'conta-544ef6f3']);

    $mw = collect((new ProcessarPesquisaPreviaRpaJob($pedido->id))->middleware())
        ->first(fn ($m) => $m instanceof WithoutOverlapping);

    expect($mw)->not->toBeNull()
        // A chave é a CONTA, não o pedido: é o que impede dois fluxos na MESMA sessão do portal —
        // e é também o que faz uma conta nova virar paralelismo real sem tocar em código.
        ->and($mw->key)->toBe('rpa:conta:conta-544ef6f3');
});

it('não retenta sozinho — retry cego pagaria o emolumento 2×', function () {
    expect((new ProcessarPesquisaPreviaRpaJob(pedidoDeTeste()->id))->tries)->toBe(1);
});

it('🔴 com a trava de dinheiro fechada, o job NÃO chama o container', function () {
    config()->set('rpa.onr.permitir_protocolo', false);
    Http::fake();

    $pedido = pedidoDeTeste();
    (new ProcessarPesquisaPreviaRpaJob($pedido->id))->handle(app(PesquisaPreviaService::class));

    Http::assertNothingSent();
    expect($pedido->refresh()->estado)->toBe(PesquisaPreviaPedido::ENFILEIRADO)
        ->and($pedido->erro['codigo'])->toBe('TRAVA_FECHADA');
});

/**
 * 🔴 A invariante mais cara do sistema: um pedido que JÁ tem protocolo não é criado de novo. Sem
 * isto, um job reenfileirado protocola outro pedido e paga outro emolumento pelo mesmo trabalho.
 */
it('não protocola de novo um pedido que já tocou o portal', function () {
    config()->set('rpa.onr.permitir_protocolo', true);
    config()->set('rpa.onr.cobertura_por_uf.SP.valor', 7.62);

    $pedido = pedidoDeTeste([
        'estado' => PesquisaPreviaPedido::CRIADO,
        'protocolo' => 'PB2608000JA', 'pesquisa_slug' => (string) Str::uuid(),
        'cobranca_uuid' => (string) Str::uuid(), 'valor_orcado' => 7.62,
    ]);

    Http::fake([
        'rpa:3000/onr/pnb/saldo' => Http::response(['estado' => 'SUCESSO', 'saldo' => 99.64], 200),
        'rpa:3000/onr/pnb/pagar' => Http::response([
            'estado' => 'SUCESSO', 'status' => 'Respondido',
            'pagamento' => ['status' => 'Efetivado', 'valor' => 7.62],
        ], 200),
    ]);

    (new ProcessarPesquisaPreviaRpaJob($pedido->id))->handle(app(PesquisaPreviaService::class));

    Http::assertNotSent(fn ($req) => str_contains($req->url(), '/onr/pnb/criar'));
    expect($pedido->refresh()->estado)->toBe(PesquisaPreviaPedido::RESPONDIDO);
});

/** Portal em manutenção não é falha do pedido: espera e volta, sem tocar em dinheiro. */
it('adia (sem falhar) quando o portal está em manutenção', function () {
    config()->set('rpa.onr.permitir_protocolo', true);
    Queue::fake();
    app(RpaDisponibilidade::class)->registrar(['codigo' => 'FONTE_EM_MANUTENCAO']);
    Http::fake();

    $pedido = pedidoDeTeste();
    (new ProcessarPesquisaPreviaRpaJob($pedido->id))->handle(app(PesquisaPreviaService::class));

    Http::assertNothingSent();
    expect($pedido->refresh()->erro['codigo'])->toBe('FONTE_EM_MANUTENCAO');
    Queue::assertPushed(ProcessarPesquisaPreviaRpaJob::class);
});

/**
 * Saldo é recurso COMPARTILHADO: o que outros pedidos já prometeram não está disponível para este.
 * Dez pedidos lendo o mesmo saldo é como se estoura um caixa pré-pago.
 */
it('não protocola quando o saldo livre já está prometido a outros pedidos', function () {
    config()->set('rpa.onr.permitir_protocolo', true);
    config()->set('rpa.onr.cobertura_por_uf.RJ.valor', 122.39);
    // O pedido barrado passa a vez ao próximo da conta (o "outro" abaixo); com a fila síncrona ele
    // protocolaria aqui dentro. O que este teste prova é que ESTE não protocola.
    Queue::fake();

    // R$ 99 no portal, R$ 95 já reservados por um pedido em voo.
    pedidoDeTeste(['uf' => 'SP', 'valor_orcado' => 95.00, 'idempotency_key' => 'outro']);
    $pedido = pedidoDeTeste(['uf' => 'RJ', 'valor_orcado' => 122.39, 'idempotency_key' => 'este']);

    Http::fake(['rpa:3000/onr/pnb/saldo' => Http::response(['estado' => 'SUCESSO', 'saldo' => 99.64], 200)]);

    (new ProcessarPesquisaPreviaRpaJob($pedido->id))->handle(app(PesquisaPreviaService::class));

    Http::assertNotSent(fn ($req) => str_contains($req->url(), '/onr/pnb/criar'));
    expect($pedido->refresh()->erro['codigo'])->toBe('SEM_SALDO');
});

it('processa o resultado do container e o mapeia (trava liberada)', function () {
    config()->set('rpa.onr.permitir_protocolo', true);
    Http::fake(['rpa:3000/onr/pnb/pesquisa' => Http::response([
        'estado' => 'SUCESSO',
        'resultado' => [
            'protocolo' => 'PB260800060888',
            'status_pesquisa' => 'Respondido',
            'gerou_ocorrencia' => true,
            'itens' => [[
                'uf' => 'SP', 'cartorio' => '4º RI SP', 'matricula' => '173267',
                'gerou_ocorrencias' => true, 'acervo_incompleto' => false, 'cns' => '113498', 'indisponivel' => false,
            ]],
        ],
    ], 200)]);

    $adapter = new RpaPesquisaPreviaAdapter(app(RpaClient::class));
    $r = $adapter->pesquisaPrevia(new PesquisaPreviaConsulta(cpfCnpj: '44227304873', uf: 'SP'));

    expect($r->estado)->toBe(EstadoLeitura::SUCESSO)
        ->and($r->ocorrencias[0]->matricula)->toBe('173267');

    Http::assertSent(fn ($req) => str_contains($req->url(), '/onr/pnb/pesquisa'));
});

/**
 * 🔴 Duplicata não se resolve esperando 10 min (a janela é de dias), e a tela desistia aos 180 s com
 * a mensagem genérica "refaça a busca". Encerra na hora, com o motivo, e a conta segue a fila.
 */
it('duplicata na origem encerra o pedido na hora e passa a vez ao próximo da conta', function () {
    config()->set('rpa.onr.permitir_protocolo', true);
    Queue::fake();
    Http::fake();
    $this->mock(\App\Services\Rpa\SaldoOnr::class, fn ($m) => $m->shouldReceive('disponivel')->andReturn(500.0));
    $this->mock(\App\Services\Rpa\ReconciliacaoPesquisaPrevia::class, fn ($m) => $m
        ->shouldReceive('duplicataNaOrigem')->andReturn(['protocolo' => 'PB261200013423', 'status' => 'Respondido']));

    $pedido = pedidoDeTeste(['valor_orcado' => 7.62, 'enfileirado_em' => now()->subMinute()]);
    $proximo = pedidoDeTeste(['valor_orcado' => 7.62, 'uf' => 'RJ', 'enfileirado_em' => now()]);

    (new ProcessarPesquisaPreviaRpaJob($pedido->id))->handle(app(PesquisaPreviaService::class));

    $pedido->refresh();
    expect($pedido->estado)->toBe(PesquisaPreviaPedido::FALHA)
        ->and($pedido->erro['codigo'])->toBe('DUPLICATA_NA_ORIGEM');
    Http::assertNothingSent();
    Queue::assertPushed(ProcessarPesquisaPreviaRpaJob::class, fn ($job) => $job->pedidoId === $proximo->id);
    Queue::assertNotPushed(ProcessarPesquisaPreviaRpaJob::class, fn ($job) => $job->pedidoId === $pedido->id);
});

/** Saldo que não cobre ESTE pedido pode cobrir o próximo (SP R$ 7,62 atrás de RJ R$ 122,39). */
it('pedido adiado por saldo passa a vez ao próximo da conta', function () {
    config()->set('rpa.onr.permitir_protocolo', true);
    config()->set('rpa.onr.cobertura_por_uf.RJ.valor', 122.39);
    Queue::fake();
    Http::fake(['rpa:3000/onr/pnb/saldo' => Http::response(['estado' => 'SUCESSO', 'saldo' => 99.64], 200)]);

    $pedido = pedidoDeTeste(['uf' => 'RJ', 'valor_orcado' => 122.39, 'enfileirado_em' => now()->subMinute()]);
    $proximo = pedidoDeTeste(['uf' => 'SP', 'valor_orcado' => 7.62, 'enfileirado_em' => now()]);

    (new ProcessarPesquisaPreviaRpaJob($pedido->id))->handle(app(PesquisaPreviaService::class));

    expect($pedido->refresh()->erro['codigo'])->toBe('SEM_SALDO')
        ->and($pedido->estado)->toBe(PesquisaPreviaPedido::ENFILEIRADO);
    Queue::assertPushed(ProcessarPesquisaPreviaRpaJob::class, fn ($job) => $job->pedidoId === $proximo->id);
});

// Falta de crédito NOSSO no ONR (Felipe, 11/12/2026): a prévia espera até 24 h, com aviso ao admin, em vez de
// parar calada depois de 8 voltas; vencida, encerra sem tocar o portal (EsperaCaixaOnr).
it('sem saldo no ONR a prévia espera além de 8 voltas, avisa o admin e encerra no prazo de 24 h', function () {
    config()->set('rpa.onr.permitir_protocolo', true);
    config()->set('rpa.onr.cobertura_por_uf.SP.valor', 12.19);
    config()->set('rpa.onr.espera_caixa_horas', 24);
    Queue::fake();
    Http::fake(['rpa:3000/onr/pnb/saldo' => Http::response(['estado' => 'SUCESSO', 'saldo' => 1.00], 200)]);
    $pedido = pedidoDeTeste(['valor_orcado' => 12.19, 'tentativas' => 9]);

    (new ProcessarPesquisaPreviaRpaJob($pedido->id))->handle(app(PesquisaPreviaService::class));

    expect($pedido->refresh()->estado)->toBe(PesquisaPreviaPedido::ENFILEIRADO)->and($pedido->erro['codigo'])->toBe('SEM_SALDO');
    Queue::assertPushed(ProcessarPesquisaPreviaRpaJob::class, fn ($j) => $j->pedidoId === $pedido->id);
    Http::assertNotSent(fn ($req) => str_contains($req->url(), '/onr/pnb/criar'));

    $novo = pedidoDeTeste(['valor_orcado' => 12.19, 'idempotency_key' => 'novo']);
    (new ProcessarPesquisaPreviaRpaJob($novo->id))->handle(app(PesquisaPreviaService::class));
    Queue::assertPushed(\App\Jobs\AvisarPortaAdminJob::class, fn ($j) => str_contains(serialize($j), 'pesquisa prévia'));

    $this->travel(25)->hours();
    (new ProcessarPesquisaPreviaRpaJob($pedido->id))->handle(app(PesquisaPreviaService::class));
    expect($pedido->refresh()->estado)->toBe(PesquisaPreviaPedido::FALHA)->and($pedido->protocolo)->toBeNull();
    Queue::assertPushed(\App\Jobs\AvisarPortaAdminJob::class, fn ($j) => str_contains(serialize($j), 'devolvida ao cliente'));
});
