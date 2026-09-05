<?php

use App\Models\Cliente;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

function clienteEdicao(User $user): Cliente
{
    return Cliente::create([
        'user_id' => $user->id, 'documento' => '11444777000161', 'tipo_pessoa' => 'PJ',
        'razao_social' => 'Cli', 'ativo' => true, 'is_empresa_propria' => false,
    ]);
}

// A tela de edição montava a URL no plural ('/app/clientes/{id}'), que não existe:
// salvar devolvia "The route app/clientes/421 could not be found". A rota é singular.
it('monta a url de salvar na rota singular que existe', function () {
    $user = User::factory()->create();
    $cliente = clienteEdicao($user);

    $html = actingAs($user)->get("/app/cliente/{$cliente->id}/editar", [
        'X-Requested-With' => 'XMLHttpRequest',
    ])->assertOk()->getContent();

    expect($html)->toContain("'/app/cliente/' + clienteId")
        ->and($html)->not->toContain("'/app/clientes/' + clienteId");
});

it('salva o nome do cliente pelo PUT da rota singular', function () {
    $user = User::factory()->create();
    $cliente = clienteEdicao($user);

    actingAs($user)->putJson("/app/cliente/{$cliente->id}", [
        'documento' => '11444777000161',
        'tipo_pessoa' => 'PJ',
        'razao_social' => 'Nome Novo',
        'nome_fantasia' => 'Fantasia Nova',
    ])->assertOk()->assertJson(['success' => true]);

    expect($cliente->fresh()->razao_social)->toBe('Nome Novo');
});
