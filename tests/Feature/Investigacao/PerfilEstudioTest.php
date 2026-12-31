<?php

use App\Models\User;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Support\AccountContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

/** Perfil `estudio`: abre só o Estúdio, sem ser admin. */
uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->pessoa = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_ESTUDIO]);
});

it('abre o Estúdio e o Estúdio de Processos, e entra nele no login', function () {
    expect(AccountContext::rotaInicialParaUsuario($this->pessoa))->toBe('/app/investigacao/estudio');

    $this->actingAs($this->pessoa)->get('/app/investigacao/estudio')->assertOk();
    $this->get('/app/investigacao/estudio/inicio', ['Accept' => 'application/json'])->assertOk();
    $this->get('/app/processos/studio')->assertOk();
});

it('não abre o admin', function () {
    $this->actingAs($this->pessoa)->get('/app/admin')->assertForbidden();
    $this->get('/app/admin/usuarios')->assertStatus(403);
});

it('leva a tela antiga ao Estúdio e deixa passar o que o Estúdio usa', function () {
    // Aberto a todos em produção; o padrão do config é só admin.
    config(['relatorios.liberado_para' => 'todos']);
    $this->actingAs($this->pessoa);
    foreach (['/app/dashboard', '/app/consultas', '/app/processos', '/app/relatorios', '/app/saldo'] as $url) {
        $this->get($url)->assertRedirect('/app/investigacao/estudio');
    }
    foreach (['/app/tarefas', '/app/arquivos', '/app/relatorios/historico', '/app/perfil/equipe', '/app/monitoramento', '/app/planos'] as $url) {
        $this->get($url.'?estudio=1')->assertOk();
    }
});

it('vê e orça o Conhecer com o portão padrão, e o cliente comum não', function () {
    config(['relatorios.liberado_para' => 'todos']);
    expect(config('relatorios.conhecer.liberado_para'))->toBe('estudio');
    $cliente = User::factory()->create(['is_admin' => false]);

    expect(RelatorioPedidoService::conhecerLiberado($this->pessoa))->toBeTrue()
        ->and(RelatorioPedidoService::conhecerLiberado($cliente))->toBeFalse();
    $this->actingAs($this->pessoa)->get('/app/relatorios/historico?estudio=1')->assertOk()->assertSee('Conhecer Empresa');
    $this->actingAs($cliente)->get('/app/relatorios/historico?estudio=1')->assertDontSee('Conhecer Empresa');
});

it('não muda nada para o cliente comum', function () {
    $this->actingAs(User::factory()->create(['is_admin' => false]));

    $this->get('/app/investigacao/estudio')->assertForbidden();
    $this->get('/app/processos/studio')->assertForbidden();
    $this->get('/app/dashboard')->assertOk();
});
