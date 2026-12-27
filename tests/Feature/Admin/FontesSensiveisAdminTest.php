<?php

use App\Models\Account;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * A tela: liberar fonte sensível na ficha do usuário, em `/app/admin/usuarios/{id}`.
 *
 * Mesmo lugar e mesma forma da liberação da API — motivo obrigatório, escrita no dono da conta,
 * trilha em `admin_action_logs`.
 */
function fichaAdmin(): array
{
    config()->set('advocacia.fontes_liberacao_por_conta', ['investigativa_cpf', 'titular_telefone']);

    $admin = User::factory()->create(['is_admin' => true]);
    $dono = User::factory()->create(['is_admin' => false]);
    $conta = Account::create(['owner_user_id' => $dono->id, 'nome' => 'Escritório']);

    return [$admin, $dono, $conta];
}

it('grava as fontes marcadas no formulário da ficha', function () {
    [$admin, $dono, $conta] = fichaAdmin();

    $this->actingAs($admin)
        ->post("/app/admin/usuarios/{$dono->id}/fontes-sensiveis", [
            'fontes' => ['investigativa_cpf'],
            'motivo' => 'Escritório assinou o termo de responsabilidade.',
        ])
        ->assertRedirect(route('app.admin.cliente', $dono->id));

    expect(array_keys($conta->fresh()->fontes_sensiveis_liberadas ?? []))->toBe(['investigativa_cpf']);
});

it('revoga quando o formulário volta sem nenhuma fonte marcada', function () {
    [$admin, $dono, $conta] = fichaAdmin();
    $conta->forceFill(['fontes_sensiveis_liberadas' => ['investigativa_cpf' => ['em' => now()->toIso8601String(), 'por' => $admin->id]]])->save();

    $this->actingAs($admin)
        ->post("/app/admin/usuarios/{$dono->id}/fontes-sensiveis", ['motivo' => 'Contrato encerrado.'])
        ->assertRedirect(route('app.admin.cliente', $dono->id));

    expect($conta->fresh()->fontes_sensiveis_liberadas ?? [])->toBe([]);
});

it('exige motivo', function () {
    [$admin, $dono, $conta] = fichaAdmin();

    $this->actingAs($admin)
        ->post("/app/admin/usuarios/{$dono->id}/fontes-sensiveis", ['fontes' => ['investigativa_cpf']])
        ->assertSessionHasErrors('motivo');

    expect($conta->fresh()->fontes_sensiveis_liberadas ?? [])->toBe([]);
});

it('recusa chave que não é fonte sensível sem derrubar a tela', function () {
    [$admin, $dono, $conta] = fichaAdmin();

    $this->actingAs($admin)
        ->post("/app/admin/usuarios/{$dono->id}/fontes-sensiveis", [
            'fontes' => ['cadastro'],
            'motivo' => 'Tentativa.',
        ])
        ->assertSessionHasErrors('motivo');

    expect($conta->fresh()->fontes_sensiveis_liberadas ?? [])->toBe([]);
});

it('barra quem não é admin', function () {
    [$admin, $dono, $conta] = fichaAdmin();
    $qualquer = User::factory()->create(['is_admin' => false]);

    $this->actingAs($qualquer)
        ->post("/app/admin/usuarios/{$dono->id}/fontes-sensiveis", [
            'fontes' => ['investigativa_cpf'],
            'motivo' => 'Tentativa.',
        ])
        ->assertForbidden();

    expect($conta->fresh()->fontes_sensiveis_liberadas ?? [])->toBe([]);
});

it('mostra as caixas das fontes sensíveis na ficha', function () {
    [$admin, $dono, $conta] = fichaAdmin();
    $conta->forceFill(['fontes_sensiveis_liberadas' => ['investigativa_cpf' => ['em' => now()->toIso8601String(), 'por' => $admin->id]]])->save();

    $this->actingAs($admin)
        ->get(route('app.admin.cliente', $dono))
        ->assertOk()
        ->assertSee('investigativa_cpf')
        ->assertSee('titular_telefone');
});
