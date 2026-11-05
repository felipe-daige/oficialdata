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
    $p = parecerParaDecidir();

    $this->mock(EvolutionWhatsappService::class)->shouldNotReceive('enviarTexto');
    $this->actingAs($this->admin)->post("/app/admin/analista/{$p->id}/decidir", ['decisao' => 'aprovado'])->assertRedirect();

    Http::assertNothingSent();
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

it('recusa quando o teto de R$ 1.400 da campanha foi atingido', function () {
    User::factory()->create(['credito_campanha_restante' => 1390.0]);
    $p = parecerParaDecidir();

    $this->actingAs($this->admin)->post("/app/admin/analista/{$p->id}/decidir", ['decisao' => 'aprovado'])->assertSessionHasErrors('analista');

    expect($p->fresh()->decisao)->toBe('pendente')->and((float) $p->user->fresh()->credito_campanha_restante)->toBe(0.0);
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

    $html = $this->actingAs($this->admin)->get('/app/admin/analista')->assertOk()->getContent();

    expect($html)->not->toContain('ativo@x.com')->toContain('nunca@x.com');
    $ordem = fn (string $e) => strpos($html, $e);
    expect($ordem('falha-alta@x.com'))->toBeLessThan($ordem('falha-baixa@x.com'))
        ->and($ordem('falha-baixa@x.com'))->toBeLessThan($ordem('nunca@x.com'));
});

it('a ficha abre pelo link do WhatsApp e mostra a mensagem e os tres botoes', function () {
    $p = parecerParaDecidir();

    $this->actingAs($this->admin)->get("/app/admin/analista/{$p->user_id}")->assertOk()
        ->assertSee('Oi, tudo bem?')->assertSee('Aprovar')->assertSee('Recusar')->assertSee('Aprovar com a mensagem editada');
});

it('o item aparece na navegacao do console', function () {
    $achou = collect(\App\Support\AdminNav::grupos()['comercial']['filhos'])->contains(fn ($f) => $f[1] === '/app/admin/analista' && $f[0] === 'Analista de uso');
    expect($achou)->toBeTrue();
});
