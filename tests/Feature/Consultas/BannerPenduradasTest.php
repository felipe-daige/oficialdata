<?php

use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Consultas\Saude\PendenciaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    $this->user = User::factory()->create();

    $this->lote = ConsultaLote::create([
        'user_id' => $this->user->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'fontes_selecionadas' => ['cnd_federal'],
        'processado_em' => now(),
    ]);
});

it('mostra o aviso de consulta pendurada com o que o sistema vai fazer', function () {
    app(PendenciaService::class)->pendurar(
        userId: $this->user->id, loteId: $this->lote->id, fonte: 'cnd_federal',
        alvoTipo: 'participante', alvoId: 7, alvoDocumento: '11222333000181',
        valorRetido: 3.00, codigo: 615, mensagem: 'origem fora',
    );

    $resp = $this->actingAs($this->user)->get("/app/consulta/lote/{$this->lote->id}");

    $resp->assertOk()
        ->assertSee('Uma consulta ainda está sendo obtida')
        // O ponto do banner: dizer que não precisa reconsultar (nem pagar de novo).
        ->assertSee('Você não precisa', false)
        ->assertSee('devolvido ao seu saldo', false)
        ->assertSee('CND Federal (Receita/PGFN)');
});

it('não mostra nada quando não há pendência', function () {
    $this->actingAs($this->user)->get("/app/consulta/lote/{$this->lote->id}")
        ->assertOk()
        ->assertDontSee('ainda está sendo obtida');
});

it('some depois que a pendência é entregue', function () {
    $p = app(PendenciaService::class)->pendurar(
        userId: $this->user->id, loteId: $this->lote->id, fonte: 'cnd_federal',
        alvoTipo: 'participante', alvoId: 7, alvoDocumento: null,
        valorRetido: 3.00, codigo: 615, mensagem: null,
    );
    app(PendenciaService::class)->marcarEntregue($p);

    $this->actingAs($this->user)->get("/app/consulta/lote/{$this->lote->id}")
        ->assertOk()
        ->assertDontSee('ainda está sendo obtida');
});

it('não vaza pendência de outro usuário no lote', function () {
    $outro = User::factory()->create();

    app(PendenciaService::class)->pendurar(
        userId: $outro->id, loteId: $this->lote->id, fonte: 'cnd_federal',
        alvoTipo: 'participante', alvoId: 7, alvoDocumento: null,
        valorRetido: 3.00, codigo: 615, mensagem: null,
    );

    $this->actingAs($this->user)->get("/app/consulta/lote/{$this->lote->id}")
        ->assertOk()
        ->assertDontSee('ainda está sendo obtida');
});

it('pluraliza com mais de uma pendência', function () {
    $servico = app(PendenciaService::class);
    $servico->pendurar($this->user->id, $this->lote->id, 'cnd_federal', 'participante', 7, null, 1.0, 615, null);
    $servico->pendurar($this->user->id, $this->lote->id, 'cndt', 'participante', 7, null, 1.0, 615, null);

    $this->actingAs($this->user)->get("/app/consulta/lote/{$this->lote->id}")
        ->assertOk()
        ->assertSee('2 consultas ainda estão sendo obtidas');
});
