<?php

use App\Jobs\ConsultarProcessoUmaVezJob;
use App\Models\Processo;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Entitlements\EntitlementService;
use App\Services\Monitoramento\PrecoMonitoramento;
use App\Services\Monitoramento\ProgressoVarredura;
use App\Services\Monitoramento\VarreduraProcessos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_primeiro_grau', 'tjsp_segundo_grau']);
    Bus::fake();
    Queue::fake();
    Http::preventStrayRequests();

    $this->titular = User::factory()->create(['credits' => 10]);
    $this->actingAs($this->titular);
    $this->numero = '99999988020258260001';
    $this->url = '/app/processos/consultar-numero';
    $this->pedido = ['numero' => Processo::formatarNumero($this->numero), 'preco_confirmado' => 0.60];
    $this->precos = Mockery::mock(PrecoMonitoramento::class, [app(EntitlementService::class)])->makePartial();
    $this->app->instance(PrecoMonitoramento::class, $this->precos);
    $this->precos->shouldReceive('porVarreduraDe')
        ->andReturnUsing(fn (User $user, ?string $fonte = null, ?Processo $p = null) => $p?->monitorado ? 0.25 : 0.60);
});

it('cria na conta sem monitorar e debita a cotação do número uma vez', function () {
    $this->postJson('/app/processos/verificar-cobertura', ['numero' => $this->pedido['numero']])
        ->assertOk()->assertJsonPath('preco_verificacao', 0.60);
    $id = $this->postJson($this->url, $this->pedido)->assertOk()
        ->assertJson(['ok' => true, 'preco' => 0.60])->json('processo_id');

    $this->assertDatabaseHas('processos', [
        'id' => $id, 'user_id' => $this->titular->id, 'numero_cnj' => $this->numero, 'monitorado' => false,
    ]);
    $this->assertDatabaseHas('credit_transactions', [
        'user_id' => $this->titular->id, 'type' => 'monitoramento_processo', 'source_id' => $id, 'amount' => -0.60,
    ]);
    expect(SaldoTransacao::where('user_id', $this->titular->id)->count())->toBe(1)
        ->and((float) $this->titular->fresh()->credits)->toBe(9.40);
    Bus::assertDispatched(ConsultarProcessoUmaVezJob::class, fn ($job) => $job->processoId === $id && $job->preco === 0.60);
    Http::assertNothingSent();
});

it('reaproveita o andamento de dois pedidos seguidos, com um processo e um débito', function () {
    $id = $this->postJson($this->url, $this->pedido)->assertOk()->json('processo_id');
    $this->postJson($this->url, $this->pedido)->assertOk()
        ->assertJson(['ok' => true, 'processo_id' => $id, 'preco' => 0.60, 'ja_em_andamento' => true]);
    $this->assertDatabaseCount('processos', 1);
    $this->assertDatabaseCount('credit_transactions', 1);
    Bus::assertDispatchedTimes(ConsultarProcessoUmaVezJob::class, 1);
});

it('recusa preço alterado, saldo insuficiente, falta de cobertura e CNJ inválido sem gravar', function (string $motivo, int $status) {
    $pedido = $this->pedido;
    match ($motivo) {
        'preço' => $pedido['preco_confirmado'] = 0.30,
        'saldo' => $this->titular->update(['credits' => 0]),
        'cobertura' => config()->set('advocacia.fontes_publicas_liberadas', []),
        'CNJ' => $pedido['numero'] = '99999980020258260001',
    };
    $saldo = $this->titular->fresh()->credits;

    $this->postJson($this->url, $pedido)->assertStatus($status)
        ->assertJsonPath('ok', false)->assertJsonStructure(['erro']);
    $this->assertDatabaseCount('processos', 0);
    $this->assertDatabaseCount('credit_transactions', 0);
    expect($this->titular->fresh()->credits)->toBe($saldo);
    Bus::assertNotDispatched(ConsultarProcessoUmaVezJob::class);
    Http::assertNothingSent();
})->with([['preço', 409], ['saldo', 422], ['cobertura', 422], ['CNJ', 422]]);

it('recoloca o processo arquivado ou excluído na carteira só após aceitar a consulta', function (bool $excluido) {
    $processo = Processo::create([
        'user_id' => $this->titular->id, 'numero_cnj' => $this->numero, 'tribunal' => '8.26',
        'arquivado_em' => now(), 'excluido_em' => $excluido ? now() : null,
    ]);
    $this->getJson("/app/processos/{$processo->id}/status")->assertNotFound();
    $this->postJson($this->url, ['preco_confirmado' => 0.30] + $this->pedido)->assertConflict();
    expect($processo->fresh()->arquivado_em)->not->toBeNull();
    if ($excluido) {
        expect($processo->fresh()->excluido_em)->not->toBeNull();
    }

    $this->postJson($this->url, $this->pedido)->assertOk()->assertJsonPath('processo_id', $processo->id);
    $this->assertDatabaseHas('processos', [
        'id' => $processo->id, 'arquivado_em' => null, 'excluido_em' => null, 'monitorado' => false,
    ]);
    $this->getJson("/app/processos/{$processo->id}/status")->assertOk()
        ->assertJsonPath('processos.0.progresso.estado', 'andamento');
})->with([false, true]);

it('consulta o mesmo CNJ em linha própria sem ler status ou modificar processo de outra conta', function () {
    $alheio = Processo::create([
        'user_id' => User::factory()->create()->id, 'numero_cnj' => $this->numero, 'monitorado' => true,
    ]);
    $this->getJson("/app/processos/{$alheio->id}/status")->assertNotFound();
    $this->postJson('/app/processos/verificar-cobertura', ['numero' => $this->numero])->assertOk()
        ->assertJson(['processo_id' => null, 'ja_monitorado' => false, 'preco_verificacao' => 0.60]);

    $id = $this->postJson($this->url, $this->pedido)->assertOk()->json('processo_id');
    expect($id)->not->toBe($alheio->id)
        ->and($alheio->fresh()->monitorado)->toBeTrue();
    $this->assertDatabaseCount('processos', 2);
    Bus::assertDispatched(ConsultarProcessoUmaVezJob::class, fn ($job) => $job->processoId === $id);
});

it('usa a condição de preço do processo existente na prévia e no débito', function (bool $monitorado, float $preco) {
    $processo = Processo::create([
        'user_id' => $this->titular->id, 'numero_cnj' => $this->numero, 'grau' => 1, 'monitorado' => $monitorado,
    ]);
    $this->postJson('/app/processos/verificar-cobertura', ['numero' => $this->numero])
        ->assertOk()->assertJson(['preco_verificacao' => $preco, 'processo_id' => $processo->id]);
    $this->postJson($this->url, ['preco_confirmado' => $preco] + $this->pedido)
        ->assertOk()->assertJson(['preco' => $preco, 'processo_id' => $processo->id]);
    expect((float) $this->titular->fresh()->credits)->toBe(round(10 - $preco, 2))
        ->and($processo->fresh()->monitorado)->toBe($monitorado);
})->with([[false, 0.60], [true, 0.25]]);

it('expõe os desfechos pelo mesmo status usado na tela do processo', function (string $estado, ?bool $estornado) {
    $id = $this->postJson($this->url, $this->pedido)->assertOk()->json('processo_id');
    $processos = [Processo::findOrFail($id)];
    $progresso = app(ProgressoVarredura::class);

    match ($estado) {
        'concluido' => $progresso->concluir($processos),
        'sem_leitura' => $progresso->semLeitura($processos, $estornado),
        'nao_localizado' => $progresso->naoLocalizado($processos, $estornado),
        'indisponivel' => $progresso->indisponivel($processos, 'Tribunal indisponível.', $estornado),
        'erro' => $progresso->falhar($processos, 'A consulta foi interrompida.', $estornado),
    };

    $this->getJson("/app/processos/{$id}/status")->assertOk()
        ->assertJsonPath('processos.0.progresso.concluido', true)
        ->assertJsonPath('processos.0.progresso.estado', $estado)
        ->assertJsonPath('processos.0.progresso.estornado', $estornado);
})->with([['concluido', null], ['sem_leitura', true], ['nao_localizado', true], ['indisponivel', true], ['erro', false]]);

it('estorna o débito da consulta quando a origem responde sem abrir o processo', function () {
    $provider = $this->mock(ConsultaProvider::class);
    $provider->shouldReceive('nome')->andReturn('fake');
    $provider->shouldReceive('consultar')->atLeast()->once()
        ->andReturn(new RespostaProvider('sucesso', 200, ['data' => []], null));

    $id = $this->postJson($this->url, $this->pedido)->assertOk()->json('processo_id');
    Bus::dispatched(ConsultarProcessoUmaVezJob::class)->sole()->handle(app(VarreduraProcessos::class));

    $this->getJson("/app/processos/{$id}/status")->assertOk()
        ->assertJsonPath('processos.0.progresso.estado', 'sem_leitura')
        ->assertJsonPath('processos.0.progresso.estornado', true);
    expect((float) $this->titular->fresh()->credits)->toBe(10.0);
    $this->assertDatabaseHas('credit_transactions', [
        'user_id' => $this->titular->id, 'source_id' => $id, 'type' => 'monitoramento_processo_refund', 'amount' => 0.60,
    ]);
    Http::assertNothingSent();
});

it('devolve o valor uma vez quando a consulta cai no meio', function () {
    $id = $this->postJson($this->url, $this->pedido)->assertOk()->json('processo_id');
    $job = Bus::dispatched(ConsultarProcessoUmaVezJob::class)->sole();
    $job->failed();
    $job->failed();

    $this->getJson("/app/processos/{$id}/status")->assertOk()
        ->assertJsonPath('processos.0.progresso.estado', 'erro')
        ->assertJsonPath('processos.0.progresso.mensagem', 'A consulta foi interrompida. O valor voltou ao saldo.');
    expect((float) $this->titular->fresh()->credits)->toBe(10.0);
});
