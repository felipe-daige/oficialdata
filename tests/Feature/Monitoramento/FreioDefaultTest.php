<?php

use App\Models\AccountMember;
use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function usuarioComPlanoMensalidade(float $mensalidade, ?float $limite, mixed $acordo = null): User
{
    $user = User::factory()->create();

    $plano = SubscriptionPlan::create([
        'codigo' => 'freio_'.uniqid(),
        'nome' => 'Plano freio',
        'preco_mensal_centavos' => (int) round($mensalidade * 100),
        'preco_anual_centavos' => 0,
        'creditos_inclusos' => 0,
        'faixa_slug' => 'free',
        'is_active' => true,
        'ordem' => 99,
    ]);

    AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => $plano->id,
        'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal',
        'limite_consumo_automatico' => $limite,
        'acordo_personalizado' => $acordo,
    ]);

    return $user;
}

function gastoDeMonitoramento(User $user, float $rs): void
{
    DB::table('credit_transactions')->insert([
        'user_id' => $user->id,
        'amount' => -$rs,
        'balance_after' => 0,
        'type' => 'monitoramento_assinatura',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('deriva o teto de 3x a mensalidade quando o campo e null', function () {
    // plano de R$ 109 => 3 x 109 = 327.00
    $user = usuarioComPlanoMensalidade(109.00, limite: null);

    expect(app(EntitlementService::class)->consumptionCap($user))->toBe(327.00);
});

it('mantem 0 explicito como SEM TETO, nao como bloqueio total', function () {
    $user = usuarioComPlanoMensalidade(109.00, limite: 0.0);
    $svc = app(EntitlementService::class);

    expect($svc->consumptionCap($user))->toBe(0.0)
        ->and($svc->monitoramentoCapEstourado($user, 9999.00))->toBeFalse();
});

it('respeita o teto explicito da conta acima do default', function () {
    $user = usuarioComPlanoMensalidade(109.00, limite: 1000.00);

    expect(app(EntitlementService::class)->consumptionCap($user))->toBe(1000.00);
});

it('nao poe teto em conta sem assinatura ativa: nao ha mensalidade de onde derivar nem tela para mudar', function () {
    $user = User::factory()->create(); // sem AccountSubscription ativa
    $svc = app(EntitlementService::class);

    expect($svc->consumptionCap($user))->toBe(0.0)
        ->and($svc->tetoPadraoDoFreio($user))->toBe(0.0)
        ->and($svc->monitoramentoCapEstourado($user, 9999.00))->toBeFalse();
});

it('usa o piso quando a mensalidade do plano e zero', function () {
    $user = usuarioComPlanoMensalidade(0.00, limite: null);

    expect(app(EntitlementService::class)->consumptionCap($user))->toBe(150.00);
});

it('nao adia o ciclo que empata exatamente com o teto', function () {
    $user = usuarioComPlanoMensalidade(109.00, limite: 300.00);
    gastoDeMonitoramento($user, 250.00);

    // 250 + 50 == 300 => passa; 250 + 50.01 > 300 => adia
    $svc = app(EntitlementService::class);
    expect($svc->monitoramentoCapEstourado($user, 50.00))->toBeFalse()
        ->and($svc->monitoramentoCapEstourado($user, 50.01))->toBeTrue();
});

it('membro sem assinatura propria herda o teto derivado do dono, e o gasto e contado no dono', function () {
    $dono = usuarioComPlanoMensalidade(1299.00, limite: null);
    $membro = User::factory()->create();
    AccountMember::create([
        'account_id' => app(AccountService::class)->ensureForOwner($dono)->account_id,
        'user_id' => $membro->id,
        'papel' => AccountMember::PAPEL_OPERADOR,
        'permissoes' => array_fill_keys(AccountMember::MODULOS, false),
        'entrou_em' => now(),
    ]);
    $svc = app(EntitlementService::class);

    // 3 x 1299 = 3897, nao o piso de 150
    expect($svc->consumptionCap($membro->fresh()))->toBe(3897.00);

    // o debito do monitor cai no dono (SaldoService): o membro enxerga o consumo da conta
    gastoDeMonitoramento($dono, 3890.00);
    expect($svc->monitoramentoCapEstourado($membro->fresh(), 7.00))->toBeFalse()
        ->and($svc->monitoramentoCapEstourado($membro->fresh(), 7.01))->toBeTrue();
});

it('plano de preco 0 com mensalidade negociada no acordo deriva do acordo', function () {
    $user = usuarioComPlanoMensalidade(0.00, limite: null, acordo: ['mensalidade_centavos' => 69900]);

    expect(app(EntitlementService::class)->consumptionCap($user))->toBe(2097.00);
});

it('plano de preco 0 sem valor util no acordo cai no piso e nao quebra', function (mixed $acordo) {
    $user = usuarioComPlanoMensalidade(0.00, limite: null, acordo: $acordo);

    expect(app(EntitlementService::class)->consumptionCap($user))->toBe(150.00);
})->with([
    'sem acordo' => [null],
    'acordo sem a chave' => [['rotulo' => 'X']],
    'mensalidade zero' => [['mensalidade_centavos' => 0]],
    'mensalidade null' => [['mensalidade_centavos' => null]],
    'mensalidade nao numerica' => [['mensalidade_centavos' => 'abc']],
]);

it('plano com preco e acordo sem mensalidade segue derivando do plano', function () {
    $user = usuarioComPlanoMensalidade(109.00, limite: null, acordo: ['rotulo' => 'X']);

    expect(app(EntitlementService::class)->consumptionCap($user))->toBe(327.00);
});

it('avaliar o freio de varias assinaturas da mesma conta nao repete as consultas de dono, assinatura e plano', function () {
    $user = usuarioComPlanoMensalidade(109.00, limite: null);
    $svc = app(EntitlementService::class);

    // Cada chamada nova parte de um User "frio" (como a assinatura->user do scheduler).
    $contar = function () use ($user, $svc): int {
        $frio = User::find($user->id);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $svc->monitoramentoCapEstourado($frio, 1.00);
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };

    // Conta: account_members (dono) + subscription ativa + plano + SUM do extrato = 4 consultas.
    // Antes da correcao eram ~3 lookups de dono + 2 de assinatura + plano, em cada chamada.
    expect($contar())->toBe(4)
        ->and($contar())->toBe(4); // a 2a avaliacao nao cresce
});
