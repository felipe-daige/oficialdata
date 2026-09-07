<?php

use App\Jobs\VarrerVigilanciasParteJob;
use App\Models\User;
use App\Services\Monitoramento\CobrancaMonitoramento;
use App\Services\Monitoramento\VigilanciaPartes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

/**
 * A varredura de linha de base da vigilância deixa de ser invisível.
 *
 * Antes: `assinarLote` gravava as assinaturas, despachava o job e a tela dava reload. O usuário
 * caía numa lista onde toda vigilância recém-contratada tinha acervo vazio, sem uma linha dizendo
 * por quê.
 *
 * Spec: docs/plataforma/design-system/progresso-card.md
 */
it('o job escreve progresso no cache no MESMO contrato das outras esperas', function () {
    $user = User::factory()->create();
    $tab = 'tab-teste-1';

    // O contrato do cache é o do produto (`progresso:{user}:{tab}`), não uma chave nova: o cartão
    // é um só, e duas chaves para o mesmo objeto divergiriam.
    (new VarrerVigilanciasParteJob([], $user->id, $tab))
        ->handle(app(CobrancaMonitoramento::class), app(VigilanciaPartes::class));

    $p = Cache::get('progresso:'.$user->id.':'.$tab);

    expect($p)->not->toBeNull()
        ->and($p['total_vigilancias'])->toBe(0)
        ->and($p['status'])->toBe('concluido');
});

it('sem tab_id o job não escreve cache nenhum', function () {
    // O scheduler horário chama o MESMO job sem tela nenhuma esperando. Escrever progresso ali
    // encheria o cache de chaves que ninguém lê — e, pior, com `tab_id` vazio todas colidiriam.
    $user = User::factory()->create();

    (new VarrerVigilanciasParteJob([]))
        ->handle(app(CobrancaMonitoramento::class), app(VigilanciaPartes::class));

    expect(Cache::get('progresso:'.$user->id.':'))->toBeNull();
});

it('a rota de status devolve o contrato que o cartao consome', function () {
    $user = User::factory()->create();
    $tab = 'tab-teste-2';
    Cache::put('progresso:'.$user->id.':'.$tab, [
        'status' => 'processando',
        'vigilancias_feitas' => 5,
        'total_vigilancias' => 20,
        'mensagem' => 'Varrendo o TJSP…',
        'iniciado_em' => now()->timestamp - 12,
        'achados' => 3,
    ], 600);

    $this->actingAs($user)
        ->getJson('/app/vigilancia/status?tab='.$tab)
        ->assertOk()
        ->assertJsonStructure(['estado', 'feitos', 'total', 'unidade', 'mensagem', 'decorrido', 'achados'])
        ->assertJson(['feitos' => 5, 'total' => 20, 'unidade' => 'partes']);
});

it('o status de um tab de OUTRO usuário não vaza', function () {
    // O escopo é a chave do cache, montada com o id de quem pede — nunca com um id vindo da URL.
    $dono = User::factory()->create();
    $bisbilhoteiro = User::factory()->create();
    Cache::put('progresso:'.$dono->id.':tab-x', ['status' => 'processando', 'total_vigilancias' => 9], 600);

    $this->actingAs($bisbilhoteiro)
        ->getJson('/app/vigilancia/status?tab=tab-x')
        ->assertOk()
        ->assertJson(['estado' => 'ausente']);
});

it('lote 100% recusado nao abre espera: nao ha nada rodando', function () {
    config()->set('monitoramento_processos.vigilancia_parte.habilitada', true);
    $user = User::factory()->create();

    // `criadas = 0` → nenhum dispatch → nenhum `tab_id` na resposta → a tela não pinta cartão.
    $r = $this->actingAs($user)->postJson('/app/vigilancia/lote', [
        'alvos' => ['cliente:999999'],   // não existe no cadastro deste usuário
        'destinos' => ['8.26|1'],
    ]);

    expect($r->json('criadas'))->toBe(0)
        ->and($r->json('tab_id'))->toBeNull();
});
