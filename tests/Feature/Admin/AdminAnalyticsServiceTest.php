<?php

use App\Models\User;
use App\Services\Admin\AdminAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function pagamentoAnalytics(User $user, string $status, float $valor, string $tipo = 'avulso', ?int $assinatura = null): void
{
    \App\Models\MercadoPagoPayment::create(['user_id' => $user->id, 'status' => $status, 'valor' => $valor, 'creditos' => $valor, 'tipo' => $tipo,
        'account_subscription_id' => $assinatura, 'pacote' => $assinatura ? $user->subscription->plan->codigo : 'custom',
        'idempotency_key' => (string) \Illuminate\Support\Str::uuid()]);
}

it('agrega crescimento, receita, créditos e uso no período', function () {
    $u1 = User::factory()->create(['created_at' => now()->subDays(2)]);
    app(\App\Services\Accounts\AccountService::class)->ensureForOwner($u1);
    User::factory()->create(['created_at' => now()->subDays(60)]);

    DB::table('mercado_pago_payments')->insert([
        'user_id' => $u1->id, 'pacote' => 'licitacao', 'status' => 'approved', 'valor' => 100.00,
        'creditos' => 500, 'idempotency_key' => 'test-idem-1',
        'created_at' => now()->subDay(), 'updated_at' => now(),
    ]);
    DB::table('credit_transactions')->insert([
        ['user_id' => $u1->id, 'amount' => 500, 'balance_after' => 500, 'type' => 'purchase', 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $u1->id, 'amount' => -10, 'balance_after' => 490, 'type' => 'consulta_lote', 'created_at' => now(), 'updated_at' => now()],
    ]);
    DB::table('consulta_lotes')->insert([
        'user_id' => $u1->id, 'status' => 'finalizado', 'total_participantes' => 1, 'creditos_cobrados' => 10,
        'tab_id' => 't1', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $r = app(AdminAnalyticsService::class)->resumo(['periodo' => '30']);

    expect($r['crescimento']['total_usuarios'])->toBe(2);
    expect($r['crescimento']['novos'])->toBe(1);
    expect($r['receita']['aprovada_total'])->toBe(100.0);
    expect($r['creditos']['vendidos'])->toBe(100.0); // dinheiro recebido, sem multiplicador legado
    expect($r['creditos']['consumidos'])->toBe(10.0);
    expect($r['uso']['consultas'])->toBe(1);
});

it('conta conversão de trial (trial_used + compra)', function () {
    $conv = User::factory()->create(['trial_used' => true]);
    DB::table('credit_transactions')->insert(['user_id' => $conv->id, 'amount' => 100, 'balance_after' => 100, 'type' => 'purchase', 'created_at' => now(), 'updated_at' => now()]);
    pagamentoAnalytics($conv, 'approved', 100);
    User::factory()->create(['trial_used' => true]);

    $r = app(AdminAnalyticsService::class)->resumo();

    expect($r['trial']['convertidos'])->toBe(1)
        ->and($r['trial']['total'])->toBe(2)
        ->and($r['trial']['taxa_conversao'])->toBe(50.0);
});

it('saldo_base não dobra crédito de trial (trial_credits_remaining é subconjunto de credits)', function () {
    // grantTrial soma o trial no credits E espelha em trial_credits_remaining
    $trial = User::factory()->create(['credits' => 100, 'trial_credits_remaining' => 100]);
    $outro = User::factory()->create(['credits' => 30, 'trial_credits_remaining' => 0]);
    app(\App\Services\Accounts\AccountService::class)->ensureForOwner($trial);
    app(\App\Services\Accounts\AccountService::class)->ensureForOwner($outro);

    $r = app(AdminAnalyticsService::class)->resumo();

    expect($r['creditos']['saldo_base'])->toBe(130.0); // não 230
});

it('periodo "tudo" não filtra por data', function () {
    User::factory()->create(['created_at' => now()->subDays(400)]);

    $r = app(AdminAnalyticsService::class)->resumo(['periodo' => 'tudo']);

    expect($r['crescimento']['novos'])->toBe($r['crescimento']['total_usuarios']);
});

it('entrega contrato compacto sem séries destinadas aos gráficos removidos', function () {
    $r = app(AdminAnalyticsService::class)->resumo();

    expect($r['crescimento'])->not->toHaveKey('serie_signups')
        ->and($r['receita'])->not->toHaveKey('serie_receita')
        ->and($r['creditos'])->not->toHaveKey('consumo_por_tipo');
});

it('o MRR do card exclui conta interna e vencida, delegando a regra à auditoria', function () {
    config()->set('app.url', 'https://oficialdata.com.br');

    $cliente = User::factory()->create(['email' => 'pagante@empresa.com.br']);
    assinarPlanoTeste($cliente, 'enterprise');
    pagamentoAnalytics($cliente, 'approved', 297, 'subscription', $cliente->subscription->id);

    $admin = User::factory()->create(['email' => 'op@gmail.com', 'is_admin' => true]);
    assinarPlanoTeste($admin, 'enterprise');

    $vencida = User::factory()->create(['email' => 'vencida@empresa.com.br']);
    assinarPlanoTeste($vencida, 'escritorio');
    $vencida->subscription()->update(['renova_em' => now()->subDay()]);

    $r = app(AdminAnalyticsService::class)->resumo();

    // O card mostrava a soma das 3 (R$ 6.799) e chamava tudo de assinatura ativa.
    expect($r['receita']['mrr'])->toBe(297.00)
        ->and($r['receita']['mrr_contagem'])->toBe(1)
        ->and($r['receita']['assinaturas_ativas'])->toBe(1);
});
