<?php

use App\Jobs\VarrerLoteMonitoradoJob;
use App\Models\Processo;
use App\Models\ProcessoColagem;
use App\Models\ProcessoGaveta;
use App\Models\User;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_primeiro_grau', 'tjsp_segundo_grau']);

    Bus::fake([VarrerLoteMonitoradoJob::class]);

    $this->user = User::factory()->create();
    app(SaldoService::class)->add($this->user, 100, 'manual_add');
});

/** Número CNJ do TJSP (8.26) com DV correto, para os testes HTTP do lote colado. */
function cnjHttpLote(int $seq): string
{
    $base = str_pad((string) $seq, 7, '0', STR_PAD_LEFT);
    $dv = str_pad((string) (98 - (int) bcmod($base.'2024'.'8'.'26'.'0019'.'00', '97')), 2, '0', STR_PAD_LEFT);

    return "{$base}-{$dv}.2024.8.26.0019";
}

test('visitante nao acessa os endpoints do lote nem da gaveta', function () {
    $this->postJson('/app/processos/lote-cnj/conferir', ['texto' => cnjHttpLote(1)])->assertStatus(401);
    $this->postJson('/app/processos/lote-cnj', [])->assertStatus(401);
    $this->patchJson('/app/processos/gavetas/1', ['nome' => 'x'])->assertStatus(401);
    $this->deleteJson('/app/processos/gavetas/1')->assertStatus(401);
});

test('conferir devolve a contagem', function () {
    $this->actingAs($this->user)
        ->postJson('/app/processos/lote-cnj/conferir', ['texto' => cnjHttpLote(10)."\n".cnjHttpLote(20)])
        ->assertOk()
        ->assertJsonPath('contagem.buscar', 2);
});

test('conferir sem numero nenhum devolve 422', function () {
    $this->actingAs($this->user)
        ->postJson('/app/processos/lote-cnj/conferir', ['texto' => 'nada aqui'])
        ->assertStatus(422)
        ->assertJsonPath('codigo', 'vazio');
});

test('confirmar com preco errado devolve 409 e nao cria nada', function () {
    $this->actingAs($this->user)
        ->postJson('/app/processos/lote-cnj', [
            'texto' => cnjHttpLote(10), 'gaveta_nome' => 'Lote', 'preco_confirmado' => 0.01,
        ])
        ->assertStatus(409)
        ->assertJsonPath('codigo', 'preco_mudou');

    expect(Processo::count())->toBe(0)->and(ProcessoGaveta::count())->toBe(0);
});

test('confirmar devolve gaveta_url do acervo filtrado', function () {
    $texto = cnjHttpLote(10)."\n".cnjHttpLote(20);
    $conf = $this->actingAs($this->user)->postJson('/app/processos/lote-cnj/conferir', ['texto' => $texto])->json();

    $r = $this->actingAs($this->user)
        ->postJson('/app/processos/lote-cnj', [
            'texto' => $texto, 'gaveta_nome' => 'Lote', 'preco_confirmado' => $conf['custo_agora'],
        ])
        ->assertOk()
        ->assertJsonPath('ok', true);

    $gaveta = ProcessoGaveta::first();
    expect($r->json('gaveta_url'))->toBe(route('app.processos.acervo', ['gaveta' => $gaveta->id, 'modo' => 'lista']))
        ->and(Processo::count())->toBe(2);
});

test('renomear para nome existente devolve 422, e renomear livre funciona', function () {
    $a = ProcessoGaveta::create(['user_id' => $this->user->id, 'nome' => 'A']);
    ProcessoGaveta::create(['user_id' => $this->user->id, 'nome' => 'B']);

    $this->actingAs($this->user)->patchJson("/app/processos/gavetas/{$a->id}", ['nome' => 'B'])
        ->assertStatus(422)
        ->assertJsonFragment(['Já existe uma gaveta com esse nome.']);

    $this->actingAs($this->user)->patchJson("/app/processos/gavetas/{$a->id}", ['nome' => 'C'])
        ->assertOk();
    expect($a->fresh()->nome)->toBe('C');
});

test('gaveta de outra conta devolve 404', function () {
    $outro = User::factory()->create();
    $g = ProcessoGaveta::create(['user_id' => $outro->id, 'nome' => 'X']);

    $this->actingAs($this->user)->patchJson("/app/processos/gavetas/{$g->id}", ['nome' => 'Y'])->assertNotFound();
    $this->actingAs($this->user)->deleteJson("/app/processos/gavetas/{$g->id}")->assertNotFound();
    expect(ProcessoGaveta::find($g->id))->not->toBeNull();
});

test('excluir a gaveta nao apaga o processo', function () {
    $p = Processo::create([
        'user_id' => $this->user->id, 'numero_cnj' => Processo::normalizarNumero(cnjHttpLote(5)), 'monitorado' => true,
    ]);
    $g = ProcessoGaveta::create(['user_id' => $this->user->id, 'nome' => 'G']);
    $g->processos()->attach($p->id);

    $this->actingAs($this->user)->deleteJson("/app/processos/gavetas/{$g->id}")->assertOk();

    expect(ProcessoGaveta::find($g->id))->toBeNull()->and(Processo::find($p->id))->not->toBeNull();
});

test('confirmar devolve acompanhamento_url da colagem', function () {
    $texto = cnjHttpLote(30);
    $conf = $this->actingAs($this->user)->postJson('/app/processos/lote-cnj/conferir', ['texto' => $texto])->json();

    $r = $this->actingAs($this->user)
        ->postJson('/app/processos/lote-cnj', ['texto' => $texto, 'gaveta_nome' => 'Lote', 'preco_confirmado' => $conf['custo_agora']])
        ->assertOk();

    expect($r->json('acompanhamento_url'))->toBe(route('app.processos.colagens.show', ProcessoColagem::firstOrFail()->id));
});
