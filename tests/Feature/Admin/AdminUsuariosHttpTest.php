<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

it('lista usuários para o admin e filtra por busca', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $alvo = User::factory()->create(['name' => 'Zezinho', 'email' => 'ze@x.com', 'empresa' => 'ZeLtda']);
    app(\App\Services\Accounts\AccountService::class)->ensureForOwner($alvo);

    actingAs($admin)->get(route('app.admin.clientes'))->assertOk()
        ->assertSee('ZeLtda')->assertSee(route('app.admin.cliente', $alvo), false);
    $this->get(route('app.admin.cliente', $alvo))->assertSee('Zezinho');

    actingAs($admin)->get('/app/admin/usuarios?q=ZeLtda')->assertRedirect(route('app.admin.clientes', ['q' => 'ZeLtda']));
    $this->get(route('app.admin.clientes', ['q' => 'ZeLtda']))->assertRedirect(route('app.admin.cliente', $alvo));
});

it('mostra o detalhe de um usuário com KPIs', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $alvo = User::factory()->create(['name' => 'Fulano', 'email' => 'fulano@x.com']);

    actingAs($admin)->get(route('app.admin.cliente', $alvo))
        ->assertOk()
        ->assertSee('Fulano')
        ->assertSee('Acesso')
        ->assertSee('Últimas Consultas')
        ->assertSee('Saldo')
        ->assertSee('Ações do Admin');
});

it('detalhe de usuário inexistente dá 404', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    actingAs($admin)->get('/app/admin/usuarios/99999')->assertRedirect(route('app.admin.cliente', 99999));
    $this->get(route('app.admin.cliente', 99999))->assertNotFound();
});

it('não-admin não acessa a lista', function () {
    $u = User::factory()->create(['is_admin' => false]);
    actingAs($u)->get('/app/admin/usuarios')->assertStatus(403);
});
