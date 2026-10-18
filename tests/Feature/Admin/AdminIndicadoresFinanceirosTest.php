<?php

use App\Models\Account;
use App\Models\AccountMember;
use App\Models\MercadoPagoPayment;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Admin\AdminAnalyticsService;
use App\Services\Admin\AuditoriaReceitaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function pagamentoIndicador(User $user, string $status, float $valor, string $tipo = 'avulso', ?int $assinatura = null): MercadoPagoPayment
{
    return MercadoPagoPayment::create([
        'user_id' => $user->id, 'status' => $status, 'valor' => $valor, 'creditos' => $tipo === 'avulso' ? $valor : 0,
        'tipo' => $tipo, 'gateway' => 'asaas', 'pacote' => $assinatura ? $user->subscription->plan->codigo : 'custom',
        'account_subscription_id' => $assinatura, 'idempotency_key' => (string) Illuminate\Support\Str::uuid(),
    ]);
}

it('não transforma trial nem mensalidade gerada de 699 em MRR ou receita', function () {
    $trial = User::factory()->create();
    assinarPlanoTeste($trial, 'escritorio');
    pagamentoIndicador($trial, 'pending', 699, 'subscription', $trial->subscription->id);
    pagamentoIndicador($trial, 'approved', 100);
    $r = app(AdminAnalyticsService::class)->resumo(['periodo' => 'tudo']);
    expect($r['receita']['mrr'])->toBe(0.0)->and($r['receita']['aprovada_total'])->toBe(100.0);
    expect(app(AuditoriaReceitaService::class)->mrr()['grupos']['sem_pagamento']['linhas'])->toHaveCount(1);
});

it('usa o pagamento efetivo de 297 sem somar cobrança pendente nem preço de tabela', function () {
    $user = User::factory()->create();
    assinarPlanoTeste($user, 'escritorio');
    pagamentoIndicador($user, 'approved', 297, 'subscription', $user->subscription->id);
    pagamentoIndicador($user, 'pending', 699, 'subscription', $user->subscription->id);
    $r = app(AdminAnalyticsService::class)->resumo();
    expect($r['receita']['mrr'])->toBe(297.0)->and($r['receita']['mrr_contagem'])->toBe(1)
        ->and($r['receita']['aprovada_total'])->toBe(297.0);
});

it('normaliza pagamento anual por doze sem usar o preço anual atual', function () {
    $user = User::factory()->create();
    assinarPlanoTeste($user, 'escritorio');
    $user->subscription->update(['ciclo' => 'anual']);
    pagamentoIndicador($user, 'approved', 2400, 'subscription', $user->subscription->id);
    expect(app(AuditoriaReceitaService::class)->mrr()['total'])->toBe(200.0);
});

it('exclui admins e não chama concessões de 250 e 750 de venda', function () {
    $user = User::factory()->create();
    $admin = User::factory()->create(['is_admin' => true, 'credits' => 10000]);
    assinarPlanoTeste($admin, 'escritorio');
    pagamentoIndicador($admin, 'approved', 699, 'subscription', $admin->subscription->id);
    pagamentoIndicador($admin, 'approved', 900);
    pagamentoIndicador($user, 'approved', 1950);
    pagamentoIndicador($user, 'cancelled', 400);
    foreach ([250, 750] as $value) {
        DB::table('credit_transactions')->insert(['user_id' => $user->id, 'amount' => $value, 'balance_after' => $value, 'type' => 'purchase', 'created_at' => now(), 'updated_at' => now()]);
    }
    $r = app(AdminAnalyticsService::class)->resumo(['periodo' => 'tudo']);
    expect($r['creditos']['vendidos'])->toBe(1950.0)->and($r['receita']['aprovada_total'])->toBe(1950.0)
        ->and($r['receita']['mrr'])->toBe(0.0)->and($r['creditos']['saldo_base'])->toBe(0.0);
    expect(app(AuditoriaReceitaService::class)->receitaAprovada(null)['total'])->toBe(1950.0);
});

it('soma caixa do titular uma vez excluindo admins e cópias em assentos com conta antiga', function () {
    $owner = User::factory()->create(['credits' => 123.45]);
    $account = app(AccountService::class)->ensureForOwner($owner)->account;
    foreach (range(1, 3) as $i) {
        $seat = User::factory()->create(['credits' => 123.45]);
        Account::create(['owner_user_id' => $seat->id, 'nome' => 'Conta antiga']);
        AccountMember::create(['user_id' => $seat->id, 'account_id' => $account->id, 'papel' => 'operador']);
    }
    $admin = User::factory()->create(['credits' => 999, 'is_admin' => true]);
    app(AccountService::class)->ensureForOwner($admin);
    expect(app(AdminAnalyticsService::class)->resumo()['creditos']['saldo_base'])->toBe(123.45);
});

it('não inclui assinatura vencida, reembolsada ou em trial mesmo com pagamento', function () {
    foreach (['vencida', 'refunded', 'trial'] as $case) {
        $user = User::factory()->create();
        assinarPlanoTeste($user, 'escritorio');
        pagamentoIndicador($user, $case === 'refunded' ? 'refunded' : 'approved', 297, 'subscription', $user->subscription->id);
        if ($case === 'vencida') {
            $user->subscription->update(['renova_em' => now()->subDay()]);
        }
        if ($case === 'trial') {
            $user->update(['trial_expires_at' => now()->addDays(7)]);
        }
    }
    expect(app(AuditoriaReceitaService::class)->mrr()['total'])->toBe(0.0);
});
