<?php

use App\Jobs\GerarDossieInvestigacaoJob;
use App\Models\AccountSubscription;
use App\Models\DossiePedido;
use App\Models\Investigacao;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Investigacao\DossiePedidoService;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O pedido de dossiê: quem pode, quanto custa, e o que não pode acontecer duas vezes.
 *
 * O que estes testes protegem, em ordem de gravidade:
 * 1. **não cobrar duas vezes** pelo mesmo pedido — dois cliques no botão;
 * 2. **não trabalhar sem cobrar** — saldo insuficiente fecha o pedido antes da fila;
 * 3. **não entregar o arquivo de outra conta** — o escopo é (usuário, investigação, pedido).
 */
function usuarioComDossie(bool $admin = true): User
{
    return User::factory()->create(['is_admin' => $admin]);
}

function investigacaoDe(User $user): Investigacao
{
    return Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Caso Teste',
        'alvo_documento' => '01073199185',
        'grafo' => ['nos' => []],
    ]);
}

it('cobra uma vez e manda para a fila', function () {
    Queue::fake();
    $user = usuarioComDossie();
    $investigacao = investigacaoDe($user);

    $saldo = Mockery::mock(SaldoService::class);
    $saldo->shouldReceive('deduct')->once()->andReturnTrue();
    app()->instance(SaldoService::class, $saldo);

    $resposta = $this->actingAs($user)->postJson(route('app.investigacao.dossie', ['id' => $investigacao->id]));

    $resposta->assertOk()->assertJsonPath('pedido.status', DossiePedido::STATUS_FILA);
    expect((float) DossiePedido::first()->custo_reais)->toBe(DossiePedidoService::PRECO);
    Queue::assertPushed(GerarDossieInvestigacaoJob::class, 1);
});

// 🔴 Dois cliques no botão gerariam dois arquivos idênticos e DUAS cobranças — e a segunda seria
// indefensável, porque o usuário não pediu nada diferente.
it('não abre um segundo pedido enquanto o primeiro está na fila', function () {
    Queue::fake();
    $user = usuarioComDossie();
    $investigacao = investigacaoDe($user);

    $saldo = Mockery::mock(SaldoService::class);
    $saldo->shouldReceive('deduct')->once()->andReturnTrue();
    app()->instance(SaldoService::class, $saldo);

    $primeiro = $this->actingAs($user)->postJson(route('app.investigacao.dossie', ['id' => $investigacao->id]));
    $segundo = $this->actingAs($user)->postJson(route('app.investigacao.dossie', ['id' => $investigacao->id]));

    expect($segundo->json('pedido.id'))->toBe($primeiro->json('pedido.id'))
        ->and(DossiePedido::count())->toBe(1);
    Queue::assertPushed(GerarDossieInvestigacaoJob::class, 1);
});

it('fecha o pedido sem trabalhar quando o saldo não cobre', function () {
    Queue::fake();
    $user = usuarioComDossie();
    $investigacao = investigacaoDe($user);

    $saldo = Mockery::mock(SaldoService::class);
    $saldo->shouldReceive('deduct')->once()->andReturnFalse();
    app()->instance(SaldoService::class, $saldo);

    $resposta = $this->actingAs($user)->postJson(route('app.investigacao.dossie', ['id' => $investigacao->id]));

    $resposta->assertStatus(402);
    expect(DossiePedido::first()->status)->toBe(DossiePedido::STATUS_ERRO);
    Queue::assertNothingPushed();
});

// ⚠️ A armadilha de nome: o código do plano de topo é `enterprise` e o RÓTULO dele é "Corporativo";
// existe um `codigo = corporativo` cujo rótulo é "Escritório". Escolher pelo rótulo daria o dossiê
// de graça ao plano errado.
it('não cobra de quem tem o dossiê incluso no plano', function () {
    Queue::fake();
    $user = usuarioComDossie();
    $investigacao = investigacaoDe($user);

    // Assinatura REAL do plano de topo, não um mock do preço: é justamente a resolução do plano
    // que a armadilha do nome ataca.
    $plano = SubscriptionPlan::firstOrCreate(
        ['codigo' => 'enterprise'],
        ['nome' => 'Corporativo', 'preco_mensal_centavos' => 0, 'preco_anual_centavos' => 0],
    );

    AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => $plano->id,
        'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal',
        'iniciada_em' => now(),
        'renova_em' => now()->addMonth(),
    ]);

    $saldo = Mockery::mock(SaldoService::class);
    $saldo->shouldNotReceive('deduct');
    app()->instance(SaldoService::class, $saldo);

    expect(app(DossiePedidoService::class)->precoPara($user->fresh()))->toBe(0.0);

    $this->actingAs($user)->postJson(route('app.investigacao.dossie', ['id' => $investigacao->id]))->assertOk();

    expect((float) DossiePedido::first()->custo_reais)->toBe(0.0);
    Queue::assertPushed(GerarDossieInvestigacaoJob::class, 1);
});

// O outro lado da mesma armadilha: `corporativo` é o CÓDIGO do plano cujo rótulo é "Escritório",
// e ele NÃO tem o dossiê incluso.
it('cobra de quem tem o plano cujo rótulo parece o de topo', function () {
    $user = usuarioComDossie();

    $plano = SubscriptionPlan::firstOrCreate(
        ['codigo' => 'corporativo'],
        ['nome' => 'Escritório', 'preco_mensal_centavos' => 0, 'preco_anual_centavos' => 0],
    );

    AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => $plano->id,
        'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal',
        'iniciada_em' => now(),
        'renova_em' => now()->addMonth(),
    ]);

    expect(app(DossiePedidoService::class)->precoPara($user->fresh()))->toBe(DossiePedidoService::PRECO);
});

it('entrega o arquivo só para o dono do pedido', function () {
    Storage::fake('local');
    $dono = usuarioComDossie();
    $estranho = usuarioComDossie();
    $investigacao = investigacaoDe($dono);

    Storage::disk('local')->put("arquivos/{$dono->id}/dossie.zip", 'PACOTE');

    $pedido = DossiePedido::create([
        'user_id' => $dono->id,
        'investigacao_id' => $investigacao->id,
        'status' => DossiePedido::STATUS_PRONTO,
        'arquivo_path' => "arquivos/{$dono->id}/dossie.zip",
        'bytes' => 6,
        'custo_reais' => 30,
    ]);

    $rota = route('app.investigacao.dossie.baixar', ['id' => $investigacao->id, 'pedido' => $pedido->id]);

    $this->actingAs($dono)->get($rota)->assertOk();
    $this->actingAs($estranho)->get($rota)->assertNotFound();
});

// Memória exaurida é erro FATAL: o `catch` do job não pega e o worker morre. Sem o `failed()`, o
// pedido ficaria "processando" para sempre e o usuário olhando uma tela que nunca muda.
it('fecha o pedido quando o job morre sem passar pelo catch', function () {
    $user = usuarioComDossie();
    $investigacao = investigacaoDe($user);

    $pedido = DossiePedido::create([
        'user_id' => $user->id,
        'investigacao_id' => $investigacao->id,
        'status' => DossiePedido::STATUS_PROCESSANDO,
        'custo_reais' => 0,
    ]);

    (new GerarDossieInvestigacaoJob($pedido->id))->failed(new RuntimeException('Allowed memory size exhausted'));

    $pedido->refresh();

    expect($pedido->status)->toBe(DossiePedido::STATUS_ERRO)
        ->and($pedido->erro)->toContain('memory');
});

it('fecha para quem não é admin, como o resto da janela', function () {
    Queue::fake();
    $user = usuarioComDossie(admin: false);
    $investigacao = investigacaoDe($user);

    $this->actingAs($user)
        ->postJson(route('app.investigacao.dossie', ['id' => $investigacao->id]))
        ->assertStatus(403);

    Queue::assertNothingPushed();
});
