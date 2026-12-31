<?php

use App\Models\ConsultaPendencia;
use App\Models\User;
use App\Services\Consultas\Saude\PendenciaService;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->cliente = User::factory()->create();

    $this->pendencia = app(PendenciaService::class)->pendurar(
        userId: $this->cliente->id, loteId: 1, fonte: 'cnd_federal',
        alvoTipo: 'participante', alvoId: 7, alvoDocumento: '11222333000181',
        valorRetido: 4.00, codigo: 615, mensagem: 'origem fora',
    );
});

it('mostra a fila com o total retido em destaque', function () {
    $this->actingAs($this->admin)->get('/app/admin?fila=pendencias-fontes&detalhes=1')
        ->assertOk()
        ->assertSee('Consultas Penduradas')
        ->assertSee('Valor Retido')
        ->assertSee(\App\Support\Dinheiro::brl(4.00))
        ->assertSee('CND Federal (Receita/PGFN)');
});

it('retestar adianta o relógio sem mexer no dinheiro', function () {
    $saldoAntes = app(SaldoService::class)->getBalance($this->cliente);

    $this->actingAs($this->admin)
        ->post("/app/admin/pendencias-fontes/{$this->pendencia->id}/retestar")
        ->assertRedirect();

    $p = $this->pendencia->fresh();
    expect($p->proximo_reteste_em->isPast())->toBeTrue()
        ->and($p->status)->toBe(ConsultaPendencia::STATUS_AGUARDANDO);
    expect(app(SaldoService::class)->getBalance($this->cliente->fresh()))->toBe($saldoAntes);
});

it('liberar encerra MANTENDO a cobrança', function () {
    $saldoAntes = app(SaldoService::class)->getBalance($this->cliente);

    $this->actingAs($this->admin)
        ->post("/app/admin/pendencias-fontes/{$this->pendencia->id}/liberar")
        ->assertRedirect();

    expect($this->pendencia->fresh()->status)->toBe(ConsultaPendencia::STATUS_CANCELADA);
    // Liberar e estornar são decisões OPOSTAS: aqui o dinheiro não volta.
    expect(app(SaldoService::class)->getBalance($this->cliente->fresh()))->toBe($saldoAntes);
});

it('estornar devolve o valor retido ao cliente', function () {
    $saldoAntes = app(SaldoService::class)->getBalance($this->cliente);

    $this->actingAs($this->admin)
        ->post("/app/admin/pendencias-fontes/{$this->pendencia->id}/estornar")
        ->assertRedirect();

    expect($this->pendencia->fresh()->status)->toBe(ConsultaPendencia::STATUS_ESTORNADA);
    expect(app(SaldoService::class)->getBalance($this->cliente->fresh()))->toBe($saldoAntes + 4.00);
});

it('não age sobre pendência já encerrada', function () {
    $this->pendencia->update(['status' => ConsultaPendencia::STATUS_ENTREGUE]);

    $this->actingAs($this->admin)
        ->post("/app/admin/pendencias-fontes/{$this->pendencia->id}/estornar")
        ->assertStatus(422);
});

it('ação em massa estorna todas as pendências da fonte', function () {
    $servico = app(PendenciaService::class);
    $servico->pendurar($this->cliente->id, 2, 'cnd_federal', 'participante', 8, null, 1.00, 615, null);
    $servico->pendurar($this->cliente->id, 3, 'cndt', 'participante', 9, null, 9.00, 615, null);

    $saldoAntes = app(SaldoService::class)->getBalance($this->cliente);

    $this->actingAs($this->admin)->post('/app/admin/pendencias-fontes/massa', [
        'fonte' => 'cnd_federal',
        'acao' => 'estornar',
    ])->assertRedirect();

    // Só a fonte pedida; a de outra fonte segue retida.
    expect(app(SaldoService::class)->getBalance($this->cliente->fresh()))->toBe($saldoAntes + 5.00);
    expect(ConsultaPendencia::aguardando()->pluck('fonte')->all())->toBe(['cndt']);
});

it('filtra por fonte e por status', function () {
    app(PendenciaService::class)->pendurar($this->cliente->id, 2, 'cndt', 'participante', 8, null, 1.00, 615, null);

    $this->actingAs($this->admin)->get('/app/admin?fila=pendencias-fontes&detalhes=1&fonte=cndt')
        ->assertOk()
        ->assertSee('CNDT (débitos trabalhistas)')
        ->assertDontSee('11222333000181');
});

it('não-admin não acessa nem age', function () {
    $comum = User::factory()->create(['is_admin' => false]);

    $this->actingAs($comum)->get('/app/admin/pendencias-fontes')->assertForbidden();
    $this->get('/app/admin?fila=pendencias-fontes&detalhes=1')->assertForbidden();
    $this->actingAs($comum)
        ->post("/app/admin/pendencias-fontes/{$this->pendencia->id}/estornar")
        ->assertForbidden();
});

/**
 * Confirmação de dinheiro passa pelo modal do DS, não pelo `confirm()` nativo: o diálogo do
 * navegador não diz quanto volta nem para quem, e no celular some atrás da barra de endereço.
 */
it('confirma estorno e encerramento pelo modal do DS, com o valor na linha', function () {
    $html = $this->actingAs($this->admin)->get('/app/admin?fila=pendencias-fontes&detalhes=1')
        ->assertOk()
        ->assertSee('id="pf-modal-estornar"', false)
        ->assertSee('id="pf-modal-liberar"', false)
        ->assertSee('data-acao="'.route('app.admin.pendencias-fontes.estornar', $this->pendencia).'"', false)
        ->getContent();

    expect($html)->not->toContain('confirm(');
});

it('chip de status traz a contagem e marca o filtro ativo', function () {
    app(PendenciaService::class)->estornar($this->pendencia, 'teste');

    $this->actingAs($this->admin)->get('/app/admin?fila=pendencias-fontes&detalhes=1&status=estornada')
        ->assertOk()
        ->assertSeeInOrder(['aria-current="true"', 'Estornada', '<span>1</span>'], false)
        ->assertSee('Limpar Filtros');
});
