<?php

use App\Models\User;
use App\Services\Admin\AdminArmazenamentoService;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

it('bloqueia visitante no admin (redirect login)', function () {
    $this->get('/app/admin')->assertRedirect(route('login'));
});

it('bloqueia usuário não-admin com 403', function () {
    $u = User::factory()->create(['is_admin' => false]);
    actingAs($u)->get('/app/admin')->assertStatus(403);
});

it('a visão geral de Sistema mostra o uso e a capacidade do disco', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $this->mock(AdminArmazenamentoService::class)
        ->shouldReceive('medirDisco')
        ->once()
        ->andReturn([
            'disponivel' => true,
            'total_formatado' => '100 GB',
            'usado_formatado' => '60 GB',
            'livre_formatado' => '40 GB',
            'percentual' => 60.0,
            'status' => 'saudavel',
            'status_label' => 'Saudável',
            'status_cor' => '#047857',
        ]);

    actingAs($admin)->get(route('app.admin.sistema'))->assertOk()
        ->assertSee('60 GB de 100 GB')->assertSee('Armazenamento')
        ->assertSee(route('app.admin.sistema', ['gaveta' => 'armazenamento']), false)
        ->assertDontSee('apexcharts.min.js');
});

it('abre a auditoria de receita de Dinheiro pelo endereço da antiga Central', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    actingAs($admin)->get('/app/admin/central?periodo=7')
        ->assertRedirect(route('app.admin.dinheiro', ['periodo' => 7, 'gaveta' => 'receita']));
});

it('encaminha para a mesma auditoria a requisição vinda do SPA', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    actingAs($admin)
        ->withHeader('X-Requested-With', 'XMLHttpRequest')
        ->get('/app/admin/central')
        ->assertRedirect(route('app.admin.dinheiro', ['gaveta' => 'receita']));
});
