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
        ->assertRedirect("/app/admin/usuarios/{$dono->id}");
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

    $this->actingAs($admin)->get("/app/admin/usuarios/{$dono->id}")->assertOk()
        ->assertSee('data-acesso-assistente', false)->assertSee('Liberar a Clara');
});
