<?php

use App\Models\TrialQualificacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Comercial\BonusQualificacaoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(fn () => \Illuminate\Support\Facades\Queue::fake());

beforeEach(function () {
    Notification::fake();
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->dono = User::factory()->create(['credits' => 0, 'email_verified_at' => now(), 'telefone' => '67999990000']);
    app(AccountService::class)->ensureForOwner($this->dono);
    $this->q = app(BonusQualificacaoService::class)->enviar($this->dono, [
        'ferramenta_atual' => 'jusfy', 'gasto_mensal' => '100_500', 'tamanho_operacao' => '11_50',
        'usuarios' => '2_5', 'consultas_prioritarias' => ['processos'], 'decisor' => 'eu',
        'prazo_decisao' => 'este_mes', 'como_conheceu' => 'indicacao',
        'resolver_agora' => 'Monitorar 40 processos.', 'disponibilidade' => ['ter_tarde'],
    ]);
});

it('seleção do pedido mostra respostas, disponibilidade e whatsapp', function () {
    $this->actingAs($this->admin)->get(route('app.admin.index', ['fila' => 'qualificacoes', 'detalhes' => 1, 'pedido' => $this->q->id]))->assertOk()
        ->assertSee('Monitorar 40 processos.')
        ->assertSee('Jusfy')
        ->assertSee('Ter tarde')
        ->assertSee('wa.me/5567999990000', false);
});

it('mostra outros cadastros com o mesmo telefone', function () {
    User::factory()->create(['telefone' => '67999990000', 'email' => 'gemeo@x.com']);

    $this->actingAs($this->admin)->get(route('app.admin.index', ['fila' => 'qualificacoes', 'detalhes' => 1, 'pedido' => $this->q->id]))->assertOk()
        ->assertSee('gemeo@x.com');
});

it('não mostra duplicado quando o usuário não tem telefone, CPF nem documento', function () {
    // `telefone` é NOT NULL: o "sem telefone" real é string vazia.
    $this->dono->forceFill(['telefone' => '', 'cpf' => null, 'cnpj' => null])->save();
    User::factory()->create(['email' => 'qualquer@x.com', 'telefone' => '']);

    $this->actingAs($this->admin)->get(route('app.admin.index', ['fila' => 'qualificacoes', 'detalhes' => 1, 'pedido' => $this->q->id]))->assertOk()
        ->assertDontSee('qualquer@x.com');
});

it('não-admin não entra', function () {
    $this->actingAs($this->dono)->get('/app/admin/qualificacoes')->assertForbidden();
    $this->actingAs($this->dono)->post("/app/admin/qualificacoes/{$this->q->id}/concluir", ['valor' => 40])->assertForbidden();
});

it('tria e aprova três dias sem saldo', function () {
    $this->actingAs($this->admin)
        ->post("/app/admin/qualificacoes/{$this->q->id}/triar", ['status' => 'reuniao', 'reuniao_em' => '2026-10-06T15:00'])
        ->assertRedirect()->assertSessionHasNoErrors();
    // Admin digita em Brasília; banco guarda UTC.
    expect($this->q->fresh()->reuniao_em->format('Y-m-d H:i'))->toBe('2026-10-06 18:00');

    $this->post("/app/admin/qualificacoes/{$this->q->id}/concluir", ['valor' => '0'])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect($this->q->fresh()->status)->toBe(TrialQualificacao::CONCLUIDO)
        ->and($this->dono->fresh()->credits)->toBe(0.0);
});

it('recusa valor não numérico ou acima do teto', function () {
    $this->actingAs($this->admin)->post("/app/admin/qualificacoes/{$this->q->id}/triar", ['status' => 'whatsapp']);

    $this->post("/app/admin/qualificacoes/{$this->q->id}/concluir", ['valor' => 'quarenta'])->assertSessionHasErrors('valor');
    $this->post("/app/admin/qualificacoes/{$this->q->id}/concluir", ['valor' => '31'])->assertSessionHasErrors('valor');

    expect($this->dono->fresh()->credits)->toBe(0.0);
});

it('recusa segunda aprovação sem quebrar a tela', function () {
    $this->actingAs($this->admin)->post("/app/admin/qualificacoes/{$this->q->id}/concluir", ['valor' => 0])->assertSessionHasNoErrors();
    $this->post("/app/admin/qualificacoes/{$this->q->id}/concluir", ['valor' => 0])->assertSessionHasErrors('bonus');
});

it('ficha do usuário mostra o status do bônus', function () {
    $this->actingAs($this->admin)->get(route('app.admin.cliente', $this->dono))->assertOk()
        ->assertSee('Pedido de Trial')->assertSee('Em análise');
});

it('marcar reunião sem horário não muda nada', function () {
    $this->actingAs($this->admin)
        ->post("/app/admin/qualificacoes/{$this->q->id}/triar", ['status' => 'reuniao'])
        ->assertSessionHasErrors('bonus');

    expect($this->q->fresh()->status)->toBe(TrialQualificacao::RESPONDIDO);
});
