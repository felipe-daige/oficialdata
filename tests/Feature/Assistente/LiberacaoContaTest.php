<?php

use App\Models\Account;
use App\Models\AccountMember;
use App\Models\AdminActionLog;
use App\Models\User;
use App\Services\Assistente\AcessoAssistente;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;

uses(DatabaseTransactions::class);

// Lista de piloto da Clara (18/11/2026): conta liberada pelo admin na ficha; dono e membros entram.

beforeEach(function () {
    Http::preventStrayRequests();
    // Os testes da lista de piloto rodam com a abertura geral desligada (o caminho de volta);
    // os da abertura (fim do arquivo) religam.
    config(['assistente.aberto_para_todos' => false]);
});

function liberacaoConta(bool $liberada): array
{
    $dono = User::factory()->create(['is_admin' => false]);
    $conta = Account::firstOrCreate(['owner_user_id' => $dono->id], ['nome' => 'Conta piloto']);
    $conta->forceFill(['assistente_liberado_em' => $liberada ? now() : null])->save();

    return [$dono->fresh(), $conta];
}

it('libera dono e membro de conta liberada, e segue barrando conta fechada e impersonacao', function () {
    [$dono, $conta] = liberacaoConta(true);
    $membro = User::factory()->create(['is_admin' => false]);
    AccountMember::create(['account_id' => $conta->id, 'user_id' => $membro->id, 'papel' => AccountMember::PAPEL_OPERADOR,
        'permissoes' => AccountMember::permissoesPadrao(AccountMember::PAPEL_OPERADOR), 'entrou_em' => now()]);
    [$fechado] = liberacaoConta(false);

    expect(AcessoAssistente::permitidoPara($dono, $dono, false))->toBeTrue()
        ->and(AcessoAssistente::permitidoPara($membro, $dono, false))->toBeTrue()
        ->and(AcessoAssistente::permitidoPara($dono, $dono, true))->toBeFalse()
        ->and(AcessoAssistente::permitidoPara($fechado, $fechado, false))->toBeFalse();
});

it('cliente de conta liberada abre o chat e nao ve o atalho de uso do admin', function () {
    [$dono] = liberacaoConta(true);

    $this->actingAs($dono)->get('/app/assistente')->assertOk()
        ->assertSee('data-assistente', false)->assertDontSee('data-uso-admin', false);
});

it('admin libera e retira pela ficha com motivo, e cada ato vai para a trilha', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    [$dono, $conta] = liberacaoConta(false);

    $this->actingAs($dono)->get('/app/assistente')->assertForbidden();

    $this->actingAs($admin)->post("/app/admin/usuarios/{$dono->id}/acesso-assistente", ['motivo' => 'piloto com cliente'])
        ->assertRedirect(route('app.admin.cliente', $dono->id));
    expect($conta->fresh()->assistente_liberado_em)->not->toBeNull()
        ->and($conta->fresh()->assistente_liberado_por)->toBe($admin->id);
    $this->actingAs($dono->fresh())->get('/app/assistente')->assertOk();

    $this->actingAs($admin)->post("/app/admin/usuarios/{$dono->id}/acesso-assistente", ['motivo' => 'fim do piloto']);
    expect($conta->fresh()->assistente_liberado_em)->toBeNull();
    $this->actingAs($dono->fresh())->get('/app/assistente')->assertForbidden();

    expect(AdminActionLog::where('target_user_id', $dono->id)->whereIn('acao', ['liberar_assistente', 'revogar_assistente'])
        ->orderBy('id')->pluck('acao')->all())->toBe(['liberar_assistente', 'revogar_assistente']);
});

it('so admin libera a Clara', function () {
    [$dono, $conta] = liberacaoConta(false);
    $outro = User::factory()->create(['is_admin' => false]);

    $this->actingAs($outro)->post("/app/admin/usuarios/{$dono->id}/acesso-assistente", ['motivo' => 'tentativa'])->assertForbidden();
    expect($conta->fresh()->assistente_liberado_em)->toBeNull();
});

it('mostra o controle da Clara na ficha do usuario', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    [$dono] = liberacaoConta(false);

    $this->actingAs($admin)->get(route('app.admin.cliente', $dono))->assertOk()
        ->assertSee('data-acesso-assistente', false)->assertSee('Liberar a Clara');
});

// Abertura geral (21/11/2026): toda pessoa autenticada conversa; o freio é o limite por plano.

it('a configuracao padrao abre a Clara a todos e liga o limite por plano', function () {
    $padrao = require config_path('assistente.php');

    expect($padrao['aberto_para_todos'])->toBeTrue()
        ->and($padrao['limites_por_plano_ativo'])->toBeTrue()
        ->and($padrao['limites_por_plano']['free'])->toBe(['mensagens' => 10, 'tokens' => 200000])
        ->and($padrao['limites_por_plano']['*'])->toBe(['mensagens' => 100, 'tokens' => 1500000]);
});

it('aberta a todos, conta sem liberacao e membro conversam, e impersonacao segue barrada', function () {
    config(['assistente.aberto_para_todos' => true]);
    [$dono, $conta] = liberacaoConta(false);
    $membro = User::factory()->create(['is_admin' => false]);
    AccountMember::create(['account_id' => $conta->id, 'user_id' => $membro->id, 'papel' => AccountMember::PAPEL_OPERADOR,
        'permissoes' => AccountMember::permissoesPadrao(AccountMember::PAPEL_OPERADOR), 'entrou_em' => now()]);

    expect(AcessoAssistente::permitidoPara($dono, $dono, false))->toBeTrue()
        ->and(AcessoAssistente::permitidoPara($membro, $dono, false))->toBeTrue()
        ->and(AcessoAssistente::permitidoPara($dono, $dono, true))->toBeFalse()
        ->and(AcessoAssistente::permitidoPara(null, $dono, false))->toBeFalse();

    // Revogar a lista não fecha nada na abertura: a coluna só vale no piloto.
    $this->actingAs($dono)->get('/app/assistente')->assertOk()
        ->assertSee('data-assistente', false)->assertDontSee('data-uso-admin', false)
        ->assertSee('Beta')->assertDontSee('Piloto privado');
    $this->actingAs($dono)->get('/app/dashboard')->assertOk()
        ->assertSee('id="inicio-assistente-pedido"', false)->assertSee('var(--ui-surface-raised)">Beta</span>', false);
});

it('aberta a todos, o Gratuito ve e cumpre o teto de 10 mensagens', function () {
    config(['assistente.aberto_para_todos' => true, 'assistente.limites_por_plano_ativo' => true,
        'assistente.limites_por_plano' => ['free' => ['mensagens' => 10, 'tokens' => 200000], '*' => ['mensagens' => 100, 'tokens' => 1500000]],
        'cache.default' => 'array', 'services.openai.key' => 'fake-test-key']);
    \Illuminate\Support\Facades\Queue::fake();
    [$dono] = liberacaoConta(false);
    $chave = \App\Services\Assistente\PoliticaUso::chaveMensagens($dono->id);
    \Illuminate\Support\Facades\RateLimiter::clear($chave);

    $this->actingAs($dono)->get('/app/assistente')->assertOk()->assertSee('0 de 10 mensagens hoje');

    for ($i = 0; $i < 10; $i++) {
        \Illuminate\Support\Facades\RateLimiter::hit($chave, 3600);
    }
    $this->actingAs($dono)->postJson('/app/assistente/mensagem', ['mensagem' => 'oi'])
        ->assertStatus(429)->assertJsonFragment(['message' => 'Limite diário de mensagens atingido.']);
    \Illuminate\Support\Facades\Queue::assertNothingPushed();
});
