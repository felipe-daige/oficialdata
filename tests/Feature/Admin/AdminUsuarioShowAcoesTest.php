<?php

// tests/Feature/Admin/AdminUsuarioShowAcoesTest.php
use App\Models\AdminActionLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

it('show mostra os cards de ação e a trilha do alvo', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $alvo = User::factory()->create();
    AdminActionLog::create([
        'admin_user_id' => $admin->id, 'target_user_id' => $alvo->id,
        'acao' => 'creditar', 'motivo' => 'log do alvo', 'created_at' => now(),
    ]);

    actingAs($admin)->get(route('app.admin.cliente', $alvo))
        ->assertOk()
        ->assertSee('Creditar')
        ->assertSee('Ações do admin')
        ->assertSee('log do alvo');
});

it('show sinaliza ações bloqueadas quando o alvo é o próprio admin', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    actingAs($admin)->get(route('app.admin.cliente', $admin))
        ->assertOk()
        ->assertSee('Você não pode bloquear a própria conta')
        ->assertSee('Você não pode mudar a própria permissão')
        ->assertSee('Não dá para entrar como a própria conta.');
});
