<?php

use App\Models\AccountSubscription;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use App\Services\Entitlements\EntitlementService;
use App\Services\SaldoService;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(SubscriptionPlanSeeder::class);
    $this->usuario = User::factory()->create(['credits' => 0]);
    app(SaldoService::class)->grantTrial($this->usuario, config('trial.saldo_reais'), now()->addDays(30));
    $this->usuario->refresh();
    $this->permissoes = app(EntitlementService::class);
});

it('oferece limites e preços do Corporativo com apenas o saldo inicial, sem assinatura', function () {
    $plano = $this->permissoes->planFor($this->usuario);
    expect($plano->codigo)->toBe('enterprise')
        ->and($this->permissoes->can($this->usuario, 'api_tokens'))->toBeTrue()
        ->and($plano->assentos_inclusos)->toBe(25)
        ->and($this->permissoes->planoAoCusto($this->usuario))->toBeTrue()
        ->and($this->usuario->fresh()->credits)->toBe(20.0)
        ->and(AccountSubscription::count())->toBe(0);

    app(SaldoService::class)->grantTrial($this->usuario->fresh(), 20, now()->addDays(30));
    expect($this->usuario->fresh()->credits)->toBe(20.0);
});

it('mantém benefícios sem saldo e encerra exatamente no vencimento', function () {
    $this->usuario->forceFill(['credits' => 0, 'trial_credits_remaining' => 0])->save();
    expect($this->usuario->hasActiveTrial())->toBeTrue()
        ->and($this->permissoes->planFor($this->usuario)->codigo)->toBe('enterprise');
    $this->travelTo($this->usuario->trial_expires_at);
    expect($this->permissoes->planFor($this->usuario)->codigo)->toBe('free')
        ->and($this->permissoes->can($this->usuario, 'api_tokens'))->toBeFalse();
});

it('preserva a assinatura contratada ao terminar o trial', function () {
    assinarPlanoTeste($this->usuario, 'essencial');
    expect($this->permissoes->planFor($this->usuario->fresh())->codigo)->toBe('enterprise');
    $this->travelTo($this->usuario->trial_expires_at);
    expect($this->permissoes->planFor($this->usuario->fresh())->codigo)->toBe('essencial');
});

it('admin estende por anos sem conceder saldo novamente', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $this->usuario->forceFill(['credits' => 0, 'trial_credits_remaining' => 0, 'trial_expires_at' => now()->subDay()])->save();
    $fim = now()->addYears(5)->startOfMinute();
    $dados = array_merge($this->usuario->only([
        'trial_used', 'trial_started_at', 'trial_credits_granted', 'trial_credits_remaining', 'trial_credits_expired', 'trial_source',
    ]), ['trial_expires_at' => $fim->toDateTimeString(), 'motivo' => 'Extensão administrativa do trial']);
    $this->actingAs($admin)->post('/app/admin/usuarios/'.$this->usuario->id.'/trial', $dados)
        ->assertSessionHasNoErrors()->assertRedirect();
    $u = $this->usuario->fresh();
    expect($u->trial_expires_at->equalTo($fim))->toBeTrue()
        ->and($u->credits)->toBe(0.0)
        ->and($this->permissoes->planFor($u)->codigo)->toBe('enterprise');
    $this->assertDatabaseHas('admin_action_logs', ['target_user_id' => $u->id, 'acao' => 'trial_editar']);
});

it('permite criar e usar API durante trial liberado e bloqueia token ao vencer', function () {
    $conta = app(AccountService::class)->ensureForOwner($this->usuario)->account;
    liberarApiTeste($this->usuario);
    $emitido = app(TokenApiService::class)->emitir($conta->fresh(), $this->usuario, 'ERP', ['consultas:pesquisa-previa-bens']);
    $this->actingAs($this->usuario)->get('/app/apis/tokens')->assertOk();
    $this->get('/app/planos')->assertOk()->assertSee('Trial Corporativo até')->assertSee('saldo inicial');
    $this->withToken($emitido['texto'])->getJson('/v1/token')->assertOk();
    $this->travelTo($this->usuario->trial_expires_at);
    $this->withToken($emitido['texto'])->getJson('/v1/token')->assertForbidden();
    expect($conta->tokens()->count())->toBe(1);
});
