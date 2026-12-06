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
    // Trial LEGADO (anterior a 30/09/2026): o grantTrial não concede mais saldo, mas quem já tinha
    // conserva saldo e vencimento originais. O estado é gravado direto, como ficou no banco.
    $this->usuario = User::factory()->create(['credits' => 20.0]);
    $this->usuario->forceFill([
        'trial_used' => true, 'trial_started_at' => now(), 'trial_expires_at' => now()->addDays(30),
        'trial_credits_granted' => 20.0, 'trial_credits_remaining' => 20.0, 'trial_credits_expired' => 0,
        'trial_source' => 'landing_signup',
    ])->save();
    $this->usuario->refresh();
    $this->permissoes = app(EntitlementService::class);
});

it('oferece limites e preços do Corporativo com apenas o saldo inicial, sem assinatura', function () {
    $plano = $this->permissoes->planFor($this->usuario);
    expect($plano->codigo)->toBe('enterprise')
        ->and($this->permissoes->can($this->usuario, 'api_tokens'))->toBeTrue()
        ->and($plano->assentos_inclusos)->toBe(9999)
        ->and($this->permissoes->planoAoCusto($this->usuario))->toBeFalse()
        ->and($this->usuario->fresh()->credits)->toBe(20.0)
        ->and(AccountSubscription::count())->toBe(0);

    // Conceder de novo é recusado: trial com saldo só existe para quem já tinha.
    expect(fn () => app(SaldoService::class)->grantTrial($this->usuario->fresh(), 20, now()->addDays(30)))
        ->toThrow(\LogicException::class);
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
    // Trial ainda vigente: REABRIR um trial vencido exige o formulário aprovado em Pedidos de trial
    // (AdminAcaoService::atualizarTrial); estender o vigente, não.
    $this->usuario->forceFill(['credits' => 0, 'trial_credits_remaining' => 0])->save();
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

it('permite criar e usar API durante trial liberado, e o token sobrevive ao fim do trial', function () {
    $conta = app(AccountService::class)->ensureForOwner($this->usuario)->account;
    liberarApiTeste($this->usuario);
    $emitido = app(TokenApiService::class)->emitir($conta->fresh(), $this->usuario, 'ERP', ['consultas:pesquisa-previa-bens']);
    $this->actingAs($this->usuario)->get('/app/apis/tokens')->assertOk();
    $this->get('/app/planos')->assertOk()->assertSee('Período de teste até')->assertSee('Benefícios do trial vigente até a data indicada');
    $this->withToken($emitido['texto'])->getJson('/v1/token')->assertOk();
    // Desde 16/10/2026 a API abre SÓ pela liberação manual da conta, com ou sem plano: o fim do
    // trial não derruba o token; retirar a liberação, sim.
    $this->travelTo($this->usuario->trial_expires_at);
    $this->withToken($emitido['texto'])->getJson('/v1/token')->assertOk();
    expect($conta->tokens()->count())->toBe(1);
});

it('não vende repasse de cartório ao custo durante o trial', function () {
    // Lote 789 (2026-09-28): trial saiu com margem ONR 0% do Corporativo — matrícula de R$ 23,70
    // pelo emolumento puro, quando sem assinatura o preço era R$ 29,63.
    $alvo = ['user_id' => $this->usuario->id, '_fonte_acordo' => 'registradores_matricula'];

    expect(\App\Support\Consultas\MargemOnrResolver::paraAlvo($alvo))->toBe(25.0);

    assinarPlanoTeste($this->usuario, 'escritorio');
    expect(\App\Support\Consultas\MargemOnrResolver::paraAlvo($alvo))->toBe(10.0);

    assinarPlanoTeste($this->usuario, 'enterprise');
    expect(\App\Support\Consultas\MargemOnrResolver::paraAlvo($alvo))->toBe(0.0);
});

it('não vende nada ao custo nem de graça pelo Corporativo emprestado do trial', function () {
    // Trial ganha os RECURSOS do Corporativo; preço de custo e R$ 0 são da assinatura paga.
    $id = $this->usuario->id;
    $varredura = app(\App\Services\Monitoramento\PrecoMonitoramento::class);

    expect($this->permissoes->planoAoCusto($this->usuario))->toBeFalse()
        ->and($this->permissoes->fontesInclusas($this->usuario))->toBe([])
        ->and($this->permissoes->precoVarreduraProcesso($this->usuario))->toBeGreaterThan(0.0)
        ->and($this->permissoes->consultasInclusasMes($this->usuario))->toBeNull()
        ->and($this->permissoes->processosMonitoradosInclusos($this->usuario))->toBeNull()
        ->and(\App\Support\Consultas\PrecoFontePorPlanoResolver::paraUsuario('tjmg_pje_processos', $id))->toBeNull()
        ->and($varredura->porVarreduraDaFonte($this->usuario, 'tjmg_pje_processos'))->toBeGreaterThan(0.0);

    assinarPlanoTeste($this->usuario, 'escritorio');
    $u = $this->usuario->fresh();
    // A varredura do próximo processo cabe na franquia de processos do Escritório (por processo desde 01/10/2026).
    expect(\App\Support\Consultas\PrecoFontePorPlanoResolver::paraUsuario('tjmg_pje_processos', $id))->toBe(0.3)
        ->and($varredura->porVarreduraDaFonte($u, 'tjmg_pje_processos'))->toBe(0.0);

    assinarPlanoTeste($this->usuario, 'enterprise');
    $u = $this->usuario->fresh();
    expect($this->permissoes->planoAoCusto($u))->toBeTrue()
        ->and(\App\Support\Consultas\PrecoFontePorPlanoResolver::paraUsuario('tjmg_pje_processos', $id))->toBe(0.0);
});
