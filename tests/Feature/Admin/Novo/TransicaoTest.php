<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('conserva o destino, os filtros e a autorização nos endereços antigos', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $cliente = User::factory()->create();
    $id = $cliente->id;

    $rotas = [
        ['/app/admin/central?periodo=90', 'dinheiro', ['periodo' => 90, 'gaveta' => 'receita']],
        ['/app/admin/consultas/trilha?aba=processos', 'consultas', ['aba' => 'processos', 'gaveta' => 'trilha']],
        ['/app/admin/usuarios/novo', 'clientes', ['gaveta' => 'criar-conta']],
        ["/app/admin/usuarios/{$id}/editar", 'cliente', ['user' => $id, 'editar' => $id]],
        ["/app/admin/acordos/{$id}/editar", 'cliente', ['user' => $id, 'acordo' => 1]],
        ['/app/admin/qualificacoes?status=todos', 'index', ['status' => 'todos', 'fila' => 'qualificacoes', 'detalhes' => 1]],
        ['/app/admin/pendencias-fontes', 'index', ['fila' => 'pendencias-fontes', 'detalhes' => 1]],
        ['/app/admin/assistente/conversas/123', 'sistema', ['conversa' => 123]],
        ['/app/admin/fontes/cnd_federal/edicao', 'fontes', ['fonte' => 'cnd_federal']],
        ['/app/admin/notas-fiscais/emitir/123', 'dinheiro', ['nota' => 123]],
    ];

    foreach ($rotas as [$antiga, $nova, $parametros]) {
        $this->actingAs($admin)->get($antiga)->assertRedirect(route('app.admin.'.$nova, $parametros));
        $this->actingAs($cliente)->get($antiga)->assertForbidden();
    }
});

it('abre as ações que dependiam das páginas antigas usando a casca do admin', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $cliente = User::factory()->create();

    $this->actingAs($admin)->get(route('app.admin.clientes', ['gaveta' => 'criar-conta']))
        ->assertOk()->assertSee('data-gaveta-aberta="criar-conta"', false)
        ->assertSee('action="'.route('app.admin.usuarios.store').'"', false);
    $this->get(route('app.admin.cliente', ['user' => $cliente->id, 'editar' => $cliente->id]))
        ->assertOk()->assertSee('data-gaveta-aberta="editar-cadastro"', false)
        ->assertSee('action="'.route('app.admin.usuarios.update', $cliente->id).'"', false);
    $this->get(route('app.admin.cliente', ['user' => $cliente->id, 'editar' => $admin->id]))
        ->assertNotFound();
    $this->get(route('app.admin.index', ['fila' => 'pendencias', 'detalhes' => 1]))
        ->assertOk()->assertSee('data-gaveta-aberta="detalhes-fila"', false)
        ->assertSee('action="'.route('app.admin.pendencias.store').'"', false);
});
