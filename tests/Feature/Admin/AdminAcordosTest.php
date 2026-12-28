<?php

use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Entitlements\EntitlementService;
use Database\Seeders\PlanoPersonalizadoSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([SubscriptionPlanSeeder::class, PlanoPersonalizadoSeeder::class]);
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->dono = User::factory()->create(['empresa' => 'Escritório Piloto']);
    app(AccountService::class)->ensureForOwner($this->dono);
    $this->planoId = SubscriptionPlan::where('codigo', SubscriptionPlan::CODIGO_PERSONALIZADO)->value('id');
});

it('encaminha a lista e a concessão antigas de acordos para Clientes', function () {
    $this->actingAs($this->admin)->get('/app/admin/acordos')
        ->assertRedirect(route('app.admin.clientes', ['segmento' => 'acordo']));
    $this->get('/app/admin/acordos/'.$this->dono->id.'/editar')
        ->assertRedirect(route('app.admin.cliente', ['user' => $this->dono->id, 'acordo' => 1]));

    $this->get(route('app.admin.clientes', ['segmento' => 'acordo']))
        ->assertOk()->assertDontSee('Escritório Piloto');
    $this->get(route('app.admin.cliente', ['user' => $this->dono->id, 'acordo' => 1]))
        ->assertOk()->assertSee('Escritório Piloto')->assertSee('Sem Acordo Personalizado')
        ->assertSee('Nome do Acordo')->assertSee('Exceções de Cobrança por Fonte');
});

it('grava o acordo pela tela e ele aparece na lista com o nome negociado', function () {
    $this->actingAs($this->admin)->post('/app/admin/usuarios/'.$this->dono->id.'/assinatura', [
        'subscription_plan_id' => $this->planoId,
        'status' => 'ativa', 'ciclo' => 'mensal',
        'iniciada_em' => now()->subDay()->toDateTimeString(),
        'termina_em' => now()->addDays(29)->toDateTimeString(),
        'motivo' => 'Piloto comercial de 30 dias',
        'condicoes' => [
            'rotulo' => 'Brasil Salomão',
            'modo_consultas' => 'cortesia',
            'cenprot_liberado' => true,
        ],
    ])->assertSessionHasNoErrors();

    $sub = AccountSubscription::where('user_id', $this->dono->id)->firstOrFail();
    expect($sub->acordo_personalizado['rotulo'])->toBe('Brasil Salomão')
        ->and($sub->acordo_personalizado['modo_consultas'])->toBe('cortesia')
        ->and(app(EntitlementService::class)->planFor($this->dono->fresh())->nome)->toBe('Brasil Salomão');

    $this->get(route('app.admin.clientes', ['segmento' => 'acordo']))
        ->assertOk()->assertSee('Brasil Salomão');

    // Reabrir a edição traz o que foi gravado, e salvar de novo não perde o nome.
    $this->get(route('app.admin.cliente', ['user' => $this->dono->id, 'acordo' => 1]))
        ->assertOk()
        ->assertSee('Editar acordo')->assertSee('Vigente')
        ->assertSee('value="cortesia" selected', false)
        ->assertSee('Brasil Salomão', false);
});

it('manda o membro para a conta responsável, que é onde o acordo mora', function () {
    $membro = User::factory()->create();
    app(AccountService::class)->ensureForOwner($this->dono);
    \App\Models\AccountMember::create([
        'account_id' => $this->dono->account_id ?? \App\Models\Account::where('owner_user_id', $this->dono->id)->value('id'),
        'user_id' => $membro->id,
        'papel' => \App\Models\AccountMember::PAPEL_OPERADOR,
    ]);

    $this->actingAs($this->admin)->get('/app/admin/acordos/'.$membro->id.'/editar')
        ->assertRedirect(route('app.admin.cliente', ['user' => $membro->id, 'acordo' => 1]));
    $this->get(route('app.admin.cliente', ['user' => $membro->id, 'acordo' => 1]))
        ->assertRedirect(route('app.admin.cliente', ['user' => $this->dono->id, 'acordo' => 1]).'#equipe');
});

it('é tela de operador — usuário comum não entra', function () {
    $this->actingAs($this->dono)->get('/app/admin/acordos')->assertForbidden();
    $this->actingAs($this->dono)->get('/app/admin/acordos/'.$this->dono->id.'/editar')->assertForbidden();
});
