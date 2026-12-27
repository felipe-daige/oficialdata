<?php

use App\Models\ParecerUso;
use App\Models\User;
use App\Models\UsuarioEstado;
use App\Services\Whatsapp\EvolutionWhatsappService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/** Pessoa no estado, com parecer pendente. */
function parecerParaDecidir(string $estado = UsuarioEstado::NUNCA_RODOU, string $acao = ParecerUso::ACAO_CREDITO, int $prioridade = 0, ?string $email = null): ParecerUso
{
    $user = User::factory()->create(array_filter(['email' => $email]));
    UsuarioEstado::create(['user_id' => $user->id, 'estado' => $estado, 'entrou_em' => now()->subDays(20), 'prioridade' => $prioridade, 'motivo' => []]);

    return ParecerUso::create([
        'user_id' => $user->id, 'estado' => $estado, 'texto' => 'Nunca rodou nada. Vale uma conversa.',
        'acao_proposta' => $acao, 'valor_proposto' => 20, 'mensagem_proposta' => 'Oi, tudo bem?', 'decisao' => ParecerUso::PENDENTE,
    ]);
}

beforeEach(function () {
    $this->admin = User::factory()->create(['is_admin' => true]);
    config(['analista.credito_valor' => 20.0, 'analista.credito_dias' => 30, 'analista.aprovacoes_dia' => 20, 'analista.teto_campanha' => 1400.0]);
});

it('aprovar credita, registra contato e marca o parecer', function () {
    $p = parecerParaDecidir();

    $this->actingAs($this->admin)->post("/app/admin/analista/{$p->id}/decidir", ['decisao' => 'aprovado'])->assertRedirect();

    $alvo = $p->user->fresh();
    expect((float) $alvo->credito_campanha_restante)->toBe(20.0)
        ->and(DB::table('contatos_marketing')->where('user_id', $alvo->id)->where('autor_id', $this->admin->id)->exists())->toBeTrue()
        ->and(DB::table('admin_action_logs')->where('target_user_id', $alvo->id)->where('acao', 'analista_aprovou')->exists())->toBeTrue();
    $p->refresh();
    expect($p->decisao)->toBe('aprovado')->and($p->decidido_por)->toBe($this->admin->id)->and($p->creditado_em)->not->toBeNull();
});

it('nao envia mensagem ao cliente', function () {
    Http::fake();
    \Illuminate\Support\Facades\Notification::fake();
    \Illuminate\Support\Facades\Mail::fake();
    $p = parecerParaDecidir();

    $this->mock(EvolutionWhatsappService::class)->shouldNotReceive('enviarTexto');
    $this->actingAs($this->admin)->post("/app/admin/analista/{$p->id}/decidir", ['decisao' => 'aprovado'])->assertRedirect();

    Http::assertNothingSent();
    \Illuminate\Support\Facades\Notification::assertNothingSent();
    \Illuminate\Support\Facades\Mail::assertNothingSent();
    \Illuminate\Support\Facades\Mail::assertNothingQueued();
});

it('aprovar duas vezes credita uma vez', function () {
    $p = parecerParaDecidir();

    $this->actingAs($this->admin)->post("/app/admin/analista/{$p->id}/decidir", ['decisao' => 'aprovado']);
    $this->actingAs($this->admin)->post("/app/admin/analista/{$p->id}/decidir", ['decisao' => 'aprovado'])->assertSessionHasErrors('analista');

    expect((float) $p->user->fresh()->credito_campanha_restante)->toBe(20.0)
        ->and(DB::table('contatos_marketing')->where('user_id', $p->user_id)->count())->toBe(1);
});

it('recusa a 21a aprovacao do dia', function () {
    for ($i = 0; $i < 20; $i++) {
        $feito = parecerParaDecidir();
        $feito->forceFill(['decisao' => 'aprovado', 'decidido_em' => now()])->save();
    }
    $p = parecerParaDecidir();

    $this->actingAs($this->admin)->post("/app/admin/analista/{$p->id}/decidir", ['decisao' => 'aprovado'])->assertSessionHasErrors('analista');
    expect(session('errors')->first('analista'))->toContain('Teto de 20 aprovações');

    expect($p->fresh()->decisao)->toBe('pendente')->and((float) $p->user->fresh()->credito_campanha_restante)->toBe(0.0);
});

it('recusar nao conta no teto do dia', function () {
    for ($i = 0; $i < 20; $i++) {
        parecerParaDecidir()->forceFill(['decisao' => 'aprovado', 'decidido_em' => now()])->save();
    }
    $p = parecerParaDecidir();

    $this->actingAs($this->admin)->post("/app/admin/analista/{$p->id}/decidir", ['decisao' => 'recusado'])->assertSessionHasNoErrors();

    expect($p->fresh()->decisao)->toBe('recusado')
        ->and(DB::table('contatos_marketing')->where('user_id', $p->user_id)->exists())->toBeFalse();
});

it('recusa quando o orcamento de R$ 1.400 da campanha foi atingido', function () {
    User::factory()->create(['credito_campanha_concedido' => 1390.0]);
    $p = parecerParaDecidir();

    $this->actingAs($this->admin)->post("/app/admin/analista/{$p->id}/decidir", ['decisao' => 'aprovado'])->assertSessionHasErrors('analista');
    expect(session('errors')->first('analista'))->toContain('Orçamento');

    expect($p->fresh()->decisao)->toBe('pendente')->and((float) $p->user->fresh()->credito_campanha_restante)->toBe(0.0);
});

it('aceita o credito que fecha o orcamento exatamente', function () {
    User::factory()->create(['credito_campanha_concedido' => 1380.0]);
    $p = parecerParaDecidir();

    $this->actingAs($this->admin)->post("/app/admin/analista/{$p->id}/decidir", ['decisao' => 'aprovado'])->assertSessionHasNoErrors();

    expect((float) $p->user->fresh()->credito_campanha_restante)->toBe(20.0);
});

it('gastar o credito nao reabre o orcamento', function () {
    $gasto = User::factory()->create(['credito_campanha_concedido' => 1400.0, 'credito_campanha_restante' => 0.0]);
    $p = parecerParaDecidir();

    $this->actingAs($this->admin)->post("/app/admin/analista/{$p->id}/decidir", ['decisao' => 'aprovado'])->assertSessionHasErrors('analista');
    expect(session('errors')->first('analista'))->toContain('Orçamento');

    expect((float) $gasto->fresh()->credito_campanha_concedido)->toBe(1400.0)->and($p->fresh()->decisao)->toBe('pendente');
});

it('um credito por pessoa: segundo parecer da mesma conta nao credita de novo', function () {
    $p1 = parecerParaDecidir();
    $this->actingAs($this->admin)->post("/app/admin/analista/{$p1->id}/decidir", ['decisao' => 'aprovado'])->assertSessionHasNoErrors();
    // a pessoa gastou tudo e continua no mesmo estado: o analista escreve outro parecer
    $p1->user->forceFill(['credito_campanha_restante' => 0.0])->save();
    $p2 = ParecerUso::create(['user_id' => $p1->user_id, 'estado' => UsuarioEstado::NUNCA_RODOU, 'texto' => 'De novo.', 'acao_proposta' => ParecerUso::ACAO_CREDITO, 'valor_proposto' => 20, 'mensagem_proposta' => 'Oi', 'decisao' => ParecerUso::PENDENTE]);

    $this->actingAs($this->admin)->post("/app/admin/analista/{$p2->id}/decidir", ['decisao' => 'aprovado'])->assertSessionHasErrors('analista');
    expect(session('errors')->first('analista'))->toContain('já recebeu R$ 20,00');

    expect((float) $p1->user->fresh()->credito_campanha_concedido)->toBe(20.0)->and($p2->fresh()->decisao)->toBe('pendente');
});

it('um credito por pessoa vale pelo dono da conta, nao pelo membro', function () {
    $dono = User::factory()->create(['credito_campanha_concedido' => 20.0]);
    $conta = app(\App\Services\Accounts\AccountService::class)->ensureForOwner($dono)->account;
    $p = parecerParaDecidir();
    $vinculo = app(\App\Services\Accounts\AccountService::class)->ensureForOwner($p->user);
    $vinculo->update(['account_id' => $conta->id, 'papel' => 'operador']);

    $this->actingAs($this->admin)->post("/app/admin/analista/{$p->id}/decidir", ['decisao' => 'aprovado'])->assertSessionHasErrors('analista');
    expect(session('errors')->first('analista'))->toContain('já recebeu R$ 20,00');

    expect($p->fresh()->decisao)->toBe('pendente');
});

it('o texto editado e gravado mesmo com o botao Aprovar', function () {
    $p = parecerParaDecidir();

    $this->actingAs($this->admin)->post("/app/admin/analista/{$p->id}/decidir", ['decisao' => 'aprovado', 'mensagem' => 'Meu texto.']);

    expect($p->fresh()->mensagem_proposta)->toBe('Meu texto.')->and($p->fresh()->decisao)->toBe('aprovado');
});

it('nao credita em estado sem credito, mas registra contato e decisao', function (string $estado) {
    $p = parecerParaDecidir($estado, ParecerUso::ACAO_CREDITO);

    $this->actingAs($this->admin)->post("/app/admin/analista/{$p->id}/decidir", ['decisao' => 'aprovado'])->assertSessionHasNoErrors();

    $p->refresh();
    expect((float) $p->user->fresh()->credito_campanha_restante)->toBe(0.0)
        ->and($p->decisao)->toBe('aprovado')->and($p->creditado_em)->toBeNull()
        ->and(DB::table('contatos_marketing')->where('user_id', $p->user_id)->exists())->toBeTrue();
})->with([UsuarioEstado::PAROU_POS_FALHA, UsuarioEstado::PAGOU_SALDO_PARADO]);

it('nao credita quando a acao proposta nao e credito', function () {
    $p = parecerParaDecidir(UsuarioEstado::NUNCA_RODOU, ParecerUso::ACAO_CONVERSA);

    $this->actingAs($this->admin)->post("/app/admin/analista/{$p->id}/decidir", ['decisao' => 'aprovado']);

    expect((float) $p->user->fresh()->credito_campanha_restante)->toBe(0.0);
});

it('recusa aprovar parecer de quem ja saiu do estado', function () {
    $p = parecerParaDecidir();
    UsuarioEstado::where('user_id', $p->user_id)->update(['saiu_em' => now()]);

    $this->actingAs($this->admin)->post("/app/admin/analista/{$p->id}/decidir", ['decisao' => 'aprovado'])->assertSessionHasErrors('analista');

    expect((float) $p->user->fresh()->credito_campanha_restante)->toBe(0.0)->and($p->fresh()->decisao)->toBe('pendente');
});

it('aprovar com mensagem editada grava o texto novo', function () {
    $p = parecerParaDecidir();

    $this->actingAs($this->admin)->post("/app/admin/analista/{$p->id}/decidir", ['decisao' => 'editado', 'mensagem' => 'Texto reescrito.']);

    $p->refresh();
    expect($p->decisao)->toBe('editado')->and($p->mensagem_proposta)->toBe('Texto reescrito.')
        ->and((float) $p->user->fresh()->credito_campanha_restante)->toBe(20.0);
});

it('fecha a tela para quem nao e admin', function () {
    $p = parecerParaDecidir();
    $comum = User::factory()->create(['is_admin' => false]);

    $this->actingAs($comum)->get('/app/admin/analista')->assertForbidden();
    $this->actingAs($comum)->get("/app/admin/analista/{$p->user_id}")->assertForbidden();
    $this->actingAs($comum)->post("/app/admin/analista/{$p->id}/decidir", ['decisao' => 'aprovado'])->assertForbidden();

    expect($p->fresh()->decisao)->toBe('pendente');
});

it('a fila exclui ativo e ordena dentro de cada estado', function () {
    parecerParaDecidir(UsuarioEstado::ATIVO, ParecerUso::ACAO_NENHUMA, 999, 'ativo@x.com');
    parecerParaDecidir(UsuarioEstado::NUNCA_RODOU, ParecerUso::ACAO_CREDITO, 0, 'nunca@x.com');
    parecerParaDecidir(UsuarioEstado::PAROU_POS_FALHA, ParecerUso::ACAO_CONSERTO, 10, 'falha-baixa@x.com');
    parecerParaDecidir(UsuarioEstado::PAROU_POS_FALHA, ParecerUso::ACAO_CONSERTO, 90, 'falha-alta@x.com');

    $html = $this->actingAs($this->admin)->get(route('app.admin.clientes', ['gaveta' => 'analista']))->assertOk()->getContent();

    expect($html)->not->toContain('ativo@x.com')->toContain('nunca@x.com');
    $ordem = fn (string $e) => strpos($html, $e);
    expect($ordem('falha-alta@x.com'))->toBeLessThan($ordem('falha-baixa@x.com'))
        ->and($ordem('falha-baixa@x.com'))->toBeLessThan($ordem('nunca@x.com'));
});

it('a ficha abre pelo link do WhatsApp e mostra a mensagem e os tres botoes', function () {
    $p = parecerParaDecidir();

    $this->actingAs($this->admin)->get(route('app.admin.cliente', ['user' => $p->user_id, 'parecer' => $p->user_id]))->assertOk()
        ->assertSee('Oi, tudo bem?')->assertSee('Aprovar')->assertSee('Recusar')->assertSee('Aprovar com a mensagem editada');
});

it('o item aparece na navegacao do console', function () {
    $this->actingAs($this->admin)->get(route('app.admin.clientes'))->assertOk()
        ->assertSee('Analista de uso')->assertSee(route('app.admin.clientes', ['gaveta' => 'analista']));
});
