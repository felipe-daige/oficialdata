<?php

use App\Models\Account;
use App\Models\Processo;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Monitoramento\PrecoMonitoramento;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function precoPvPrecos(?int $inclusos, ?float $mensal): PrecoMonitoramento
{
    $ent = Mockery::mock(EntitlementService::class);
    $ent->shouldReceive('consumoGratuito')->andReturn(false);
    $ent->shouldReceive('planoContratado')->andReturn(new SubscriptionPlan(['codigo' => 'profissional']));
    $ent->shouldReceive('precoVarreduraProcesso')->andReturn(0.60);
    $ent->shouldReceive('processosMonitoradosInclusos')->andReturn($inclusos);
    $ent->shouldReceive('mensalidadeProcesso')->andReturn($mensal);
    $ent->shouldReceive('planoAoCusto')->andReturn(false);
    config(['advocacia.precos_por_plano.tjsp_primeiro_grau' => ['profissional' => 0.50]]);

    return new PrecoMonitoramento($ent);
}

function precoPvDonoComMonitorados(int $n): User
{
    $user = User::factory()->create();
    Account::create(['owner_user_id' => $user->id, 'nome' => 'Conta '.$user->id]);
    for ($i = 1; $i <= $n; $i++) {
        Processo::create([
            'user_id' => $user->id,
            'numero_cnj' => str_pad((string) $i, 7, '0', STR_PAD_LEFT).'0020268260100',
            'monitorado' => true,
            'monitorado_desde' => now()->subDays(10 - $i),
            'frequencia_dias' => 1,
        ]);
    }

    return $user->fresh();
}

test('franquia com uma vaga: o primeiro sai de graça, os outros pela escada da fonte', function () {
    $user = precoPvDonoComMonitorados(1);
    $precos = precoPvPrecos(2, null);

    expect($precos->primeirasVerificacoes($user, ['tjsp_primeiro_grau', 'tjsp_primeiro_grau', 'tjsp_primeiro_grau']))
        ->toBe([0.0, 0.5, 0.5]);
});

test('franquia cheia ou limite nulo: ninguém tem vaga', function () {
    $user = precoPvDonoComMonitorados(2);

    expect(precoPvPrecos(2, null)->primeirasVerificacoes($user, ['tjsp_primeiro_grau']))->toBe([0.5])
        ->and(precoPvPrecos(null, null)->primeirasVerificacoes($user, ['tjsp_primeiro_grau']))->toBe([0.5]);
});

test('mensalidade cobra o mês cheio em cada posição', function () {
    $user = precoPvDonoComMonitorados(0);

    expect(precoPvPrecos(null, 9.90)->primeirasVerificacoes($user, ['tjsp_primeiro_grau', null]))->toBe([9.9, 9.9]);
});

test('fonte sem escada cai no preço fixo do plano, nunca em zero', function () {
    $user = precoPvDonoComMonitorados(0);

    expect(precoPvPrecos(null, null)->primeirasVerificacoes($user, ['fonte_sem_escada']))->toBe([0.6]);
});
