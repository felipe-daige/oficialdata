<?php

use App\Models\Account;
use App\Models\User;
use App\Services\Admin\AdminUsuariosService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * O selo de fonte sensível na LISTA `/app/admin/usuarios`.
 *
 * Sem ele, saber se uma conta está liberada exige abrir a ficha uma a uma — e o operador que
 * acabou de liberar não tem como conferir o resultado sem 20 cliques.
 *
 * O selo é da CONTA do assento (`accounts.fontes_sensiveis_liberadas`), a mesma fonte que o gate
 * lê: membro de conta liberada aparece liberado, porque ele de fato consulta.
 */
function listaAdminCom(array $liberadas): array
{
    config()->set('advocacia.fontes_liberacao_por_conta', ['investigativa_cpf', 'titular_telefone']);

    $admin = User::factory()->create(['is_admin' => true]);
    $dono = User::factory()->create(['is_admin' => false]);
    $conta = Account::create(['owner_user_id' => $dono->id, 'nome' => 'Escritório']);
    $conta->members()->create(['user_id' => $dono->id, 'papel' => 'owner']);

    if ($liberadas !== []) {
        $mapa = [];
        foreach ($liberadas as $chave) {
            $mapa[$chave] = ['em' => now()->toIso8601String(), 'por' => $admin->id];
        }
        $conta->forceFill(['fontes_sensiveis_liberadas' => $mapa])->save();
    }

    return [$admin, $dono, $conta];
}

function linhaDe(int $userId): ?object
{
    foreach (app(AdminUsuariosService::class)->lista([], 100, 1)->items() as $linha) {
        if ((int) $linha->id === $userId) {
            return $linha;
        }
    }

    return null;
}

it('conta as fontes sensíveis liberadas da conta do assento', function () {
    [$admin, $dono] = listaAdminCom(['investigativa_cpf']);

    expect((int) linhaDe($dono->id)->sensiveis_liberadas)->toBe(1);
});

it('devolve zero para a conta sem liberação', function () {
    [$admin, $dono] = listaAdminCom([]);

    expect((int) linhaDe($dono->id)->sensiveis_liberadas)->toBe(0);
});

it('conta as duas quando as duas foram liberadas', function () {
    [$admin, $dono] = listaAdminCom(['investigativa_cpf', 'titular_telefone']);

    expect((int) linhaDe($dono->id)->sensiveis_liberadas)->toBe(2);
});

it('mostra o selo de liberado na ficha da conta', function () {
    [$admin, $dono] = listaAdminCom(['investigativa_cpf']);

    $this->actingAs($admin)->get(route('app.admin.cliente', $dono))->assertOk()->assertSee('1 Liberada')->assertSee('Fontes Sensíveis Desta Conta');
});

it('mostra o selo de gated na ficha da conta', function () {
    [$admin, $dono] = listaAdminCom([]);

    $this->actingAs($admin)->get(route('app.admin.cliente', $dono))->assertOk()->assertSee('Nenhuma Liberada')->assertSee('Fontes Sensíveis Desta Conta');
});
