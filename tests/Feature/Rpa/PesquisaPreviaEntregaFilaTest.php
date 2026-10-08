<?php

use App\Jobs\EntregarPesquisaPreviaJob;
use App\Models\ConsultaResultado;
use App\Models\PesquisaPreviaPedido;
use App\Models\User;
use App\Services\Rpa\PesquisaPreviaService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/**
 * A entrega tardia em paralelo, um job por pedido.
 *
 * 2026-10-08, 17:22 UTC: a rodada do comando ficou 15 min esperando o pedido 17 no `rpa-1` (fila
 * cheia de downloads abandonados) e o pedido 19, da PJ no `rpa-onr`, não foi olhado nesse tempo —
 * o comando processava um pedido por vez, e a trava de 30 min pulava as rodadas seguintes. Um nó
 * lento não pode segurar os outros: o comando só distribui, e cada pedido é um job.
 */
uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('rpa.token', 'tok');
    config()->set('rpa.ativo', true);
    config()->set('rpa.base_url', 'http://rpa:3000');
});

function cardEsperandoPedido(): PesquisaPreviaPedido
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $pedido = PesquisaPreviaPedido::create([
        'user_id' => $userId, 'conta' => 'principal', 'documento' => '00000000000191', 'uf' => 'SP',
        'valor_orcado' => 7.62, 'estado' => PesquisaPreviaPedido::PAGO, 'protocolo' => 'PB'.$loteId,
        'pago_em' => now(), 'pesquisa_slug' => (string) Illuminate\Support\Str::uuid(),
        'idempotency_key' => 'k-fila-'.$loteId,
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $loteId, 'participante_id' => $participanteId, 'status' => 'sucesso',
        'resultado_dados' => ['pesquisa_previa_bens' => [
            'status_consulta' => 'EM_EMISSAO', 'pedido_id' => $pedido->id, 'preco_cobrado' => 9.14,
        ]],
    ]);

    return $pedido;
}

it('o comando distribui um job por pedido na fila rpa, sem baixar nada ele mesmo', function () {
    Queue::fake();
    Http::fake();
    $a = cardEsperandoPedido();
    $b = cardEsperandoPedido();

    test()->artisan('rpa:pesquisa-previa-entregar')->assertSuccessful();

    Queue::assertPushedOn('rpa', EntregarPesquisaPreviaJob::class);
    Queue::assertPushed(EntregarPesquisaPreviaJob::class, 2);
    Queue::assertPushed(EntregarPesquisaPreviaJob::class, fn ($job) => $job->pedidoId === $a->id);
    Queue::assertPushed(EntregarPesquisaPreviaJob::class, fn ($job) => $job->pedidoId === $b->id);
    Http::assertNothingSent();
});

it('o job é único por pedido enquanto a busca pode durar', function () {
    $job = new EntregarPesquisaPreviaJob(42, 7);

    expect($job)->toBeInstanceOf(Illuminate\Contracts\Queue\ShouldBeUnique::class)
        ->and($job->uniqueId())->toBe('42')
        ->and($job->uniqueFor)->toBeGreaterThanOrEqual((int) config('rpa.onr.resultado_timeout'))
        ->and($job->tries)->toBe(1);
});

it('a busca do resultado cabe no job que a executa', function () {
    expect((int) config('rpa.onr.resultado_timeout'))->toBeLessThan((new EntregarPesquisaPreviaJob(1, 1))->timeout);
});

it('robô que respondeu com erro libera a trava: só a desistência do Laravel segura', function () {
    $pedido = cardEsperandoPedido();
    $chamadas = 0;
    Http::fake(function () use (&$chamadas) {
        $chamadas++;

        return Http::response(['estado' => 'FALHA', 'codigo' => 'TIMEOUT', 'mensagem' => 'PNB não respondeu'], 500);
    });
    $servico = app(PesquisaPreviaService::class);

    $servico->buscarResultado($pedido);
    $servico->buscarResultado($pedido->refresh());

    expect($chamadas)->toBe(2);
});

/**
 * A trava de idempotência protege contra clique duplo e retry — pedido EM ANDAMENTO. Até
 * 2026-10-08 ela devolvia o pedido antigo em qualquer estado, para sempre: o pedido 18 (falha, conta
 * sem saldo) fazia toda nova consulta do mesmo CNPJ falhar e ser estornada.
 */
it('pedido terminado não prende a próxima consulta do mesmo alvo', function (string $estado) {
    Queue::fake();
    $user = User::factory()->create();
    $consulta = new App\Services\Rpa\Dto\PesquisaPreviaConsulta(cpfCnpj: '10505913000113', uf: 'SP', nomePessoa: 'YESSINERGY');
    $servico = app(PesquisaPreviaService::class);

    $primeiro = $servico->enfileirar($user, $consulta, 'participante', 5);
    $primeiro->update(['estado' => $estado]);
    if ($estado !== PesquisaPreviaPedido::FALHA) {
        test()->travel(25)->hours(); // resultado fora da janela de reaproveitamento
    }
    $segundo = $servico->enfileirar($user, $consulta, 'participante', 5);

    expect($segundo->id)->not->toBe($primeiro->id)
        ->and($segundo->estado)->toBe(PesquisaPreviaPedido::ENFILEIRADO);
})->with([PesquisaPreviaPedido::FALHA, PesquisaPreviaPedido::RESPONDIDO, PesquisaPreviaPedido::VAZIO]);

it('pedido em andamento é reaproveitado: clique duplo não paga duas vezes', function (string $estado) {
    Queue::fake();
    $user = User::factory()->create();
    $consulta = new App\Services\Rpa\Dto\PesquisaPreviaConsulta(cpfCnpj: '10505913000113', uf: 'SP', nomePessoa: 'YESSINERGY');
    $servico = app(PesquisaPreviaService::class);

    $primeiro = $servico->enfileirar($user, $consulta, 'participante', 5);
    $primeiro->update(['estado' => $estado]);

    expect($servico->enfileirar($user, $consulta, 'participante', 5)->id)->toBe($primeiro->id);
})->with([PesquisaPreviaPedido::ENFILEIRADO, PesquisaPreviaPedido::CRIADO, PesquisaPreviaPedido::PAGO, PesquisaPreviaPedido::DIVERGENTE, PesquisaPreviaPedido::RESPONDIDO]);

/**
 * 2026-10-08: o download do resultado do Banco do Brasil (pedido já pago) voltava `TIMEOUT` a cada
 * minuto e abriu o disjuntor do ONR com 14 falhas — a Pesquisa Prévia sumiu da tela e o Marvin não
 * conseguiu consultar. Ler um resultado enorme não diz nada sobre o ONR aceitar pedidos novos.
 */
it('download de resultado que estoura não abre o disjuntor do ONR', function () {
    Http::fake(['rpa:3000/onr/pnb/resultado' => Http::response(['estado' => 'FALHA', 'codigo' => 'TIMEOUT', 'mensagem' => 'PNB não respondeu'], 500)]);
    $rpa = app(App\Services\Rpa\RpaClient::class);
    $disjuntor = app(App\Services\Rpa\RpaDisponibilidade::class);
    $disjuntor->fechar();

    foreach (range(1, 5) as $i) {
        $rpa->resultadoPesquisa('slug-'.$i);
    }

    expect($disjuntor->disponivel())->toBeTrue()
        ->and($disjuntor->falhasSeguidas())->toBe(0);
});

it('origem que não responde a uma chamada de pedido segue abrindo o disjuntor', function () {
    Http::fake(['rpa:3000/onr/pnb/saldo' => Http::response(['estado' => 'FALHA', 'codigo' => 'TIMEOUT', 'mensagem' => 'PNB não respondeu'], 500)]);
    $disjuntor = app(App\Services\Rpa\RpaDisponibilidade::class);
    $disjuntor->fechar();

    app(App\Services\Rpa\RpaClient::class)->saldo();
    app(App\Services\Rpa\RpaClient::class)->saldo();

    expect($disjuntor->disponivel())->toBeFalse();
});
