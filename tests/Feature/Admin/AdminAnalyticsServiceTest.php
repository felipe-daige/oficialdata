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

it('compara períodos completos sem duplicar compradores e renderiza a visão executiva', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-26 14:00:00', 'UTC'));
    $cliente = User::factory()->create();
    foreach (['2026-11-19 02:59:59', '2026-11-19 03:00:00', '2026-11-26 02:59:59', '2026-11-26 03:00:00'] as $data) {
        pagamentoAnalytics($cliente, 'approved', 25);
        DB::table('mercado_pago_payments')->where('user_id', $cliente->id)->where('created_at', now())->update(['created_at' => $data]);
    }
    $dados = app(AdminAnalyticsService::class)->executivo(7);
    expect($dados['periodos'][0]['receita'])->toBe(50.0)
        ->and($dados['periodos'][0]['compradores'])->toBe(1)
        ->and($dados['periodos'][1]['receita'])->toBe(25.0);
    $this->actingAs($cliente)->get('/app/admin/analytics')->assertForbidden();
    $admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin)->get('/app/admin/analytics?periodo=7', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee('R$ 50,00')->assertSee('19/11/2026');
});

it('agrupa receita e cadastros por dia no horário de Brasília, separando assinatura de saldo', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-26 14:00:00', 'UTC'));
    $contas = app(\App\Services\Accounts\AccountService::class);
    $cliente = User::factory()->create(['created_at' => '2026-11-19 03:00:00']);
    $contas->ensureForOwner($cliente);
    $admin = User::factory()->create(['is_admin' => true, 'created_at' => '2026-11-20 12:00:00']);
    $contas->ensureForOwner($admin);
    $pagar = fn (string $data, float $valor, string $tipo) => DB::table('mercado_pago_payments')->insert([
        'user_id' => $cliente->id, 'pacote' => 'custom', 'status' => 'approved', 'valor' => $valor, 'creditos' => $valor,
        'tipo' => $tipo, 'idempotency_key' => (string) \Illuminate\Support\Str::uuid(), 'created_at' => $data, 'updated_at' => $data,
    ]);
    $pagar('2026-11-19 02:59:59', 999, 'avulso');       // 18/11 em Brasília: fora da janela
    $pagar('2026-11-19 03:00:00', 30, 'avulso');        // 19/11 00:00
    $pagar('2026-11-19 20:00:00', 49, 'subscription');  // 19/11
    $pagar('2026-11-26 02:59:59', 20, 'auto_topup');    // 25/11 23:59:59
    $pagar('2026-11-26 03:00:00', 999, 'avulso');       // 26/11: hoje, fora

    $dados = app(AdminAnalyticsService::class)->executivo(7, 'dia');
    $baldes = $dados['serie']['baldes'];

    expect($dados['agrupar'])->toBe('dia')
        ->and($baldes)->toHaveCount(7)
        ->and($baldes[0]['inicio'])->toBe('2026-11-19')
        ->and($baldes[0]['assinaturas'])->toBe(49.0)
        ->and($baldes[0]['saldo'])->toBe(30.0)
        ->and($baldes[0]['receita'])->toBe(79.0)
        ->and($baldes[0]['pagamentos'])->toBe(2)
        ->and($baldes[0]['cadastros'])->toBe(1)
        ->and($baldes[1]['cadastros'])->toBe(0) // operador não é titular de cliente
        ->and($baldes[6]['inicio'])->toBe('2026-11-25')
        ->and($baldes[6]['saldo'])->toBe(20.0)
        ->and(array_sum(array_column($baldes, 'receita')))->toBe($dados['periodos'][0]['receita']);
});

it('agrupa por semana de segunda a domingo e marca as pontas parciais', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-26 14:00:00', 'UTC'));

    $dados = app(AdminAnalyticsService::class)->executivo(30, 'semana');
    $baldes = $dados['serie']['baldes'];

    // Janela 27/10 (terça) a 25/11 (quarta): 6 + 7 + 7 + 7 + 3 dias.
    expect(array_column($baldes, 'inicio'))->toBe(['2026-10-27', '2026-11-02', '2026-11-09', '2026-11-16', '2026-11-23'])
        ->and(array_column($baldes, 'dias'))->toBe([6, 7, 7, 7, 3])
        ->and(array_column($baldes, 'parcial'))->toBe([true, false, false, false, true]);
});

it('escolhe o agrupamento pelo período e recusa semana em 7 dias', function () {
    $servico = app(AdminAnalyticsService::class);

    expect($servico->executivo(7, 'semana')['agrupar'])->toBe('dia')
        ->and($servico->executivo(7)['agrupamentos'])->toBe(['dia'])
        ->and($servico->executivo(30)['agrupar'])->toBe('dia')
        ->and($servico->executivo(90)['agrupar'])->toBe('semana')
        ->and($servico->executivo(90, 'dia')['agrupar'])->toBe('dia')
        ->and($servico->executivo(30, 'mes')['agrupar'])->toBe('dia');
});

it('renderiza os gráficos com a tabela de dados por semana', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-26 14:00:00', 'UTC'));
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)->get('/app/admin/analytics?periodo=30&agrupar=semana', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->assertSee('Receita aprovada por semana')
        ->assertSee('Novos titulares por semana')
        ->assertSee('Semana de 23/11 a 25/11/2026')
        ->assertSee('parcial', false)
        ->assertSee('agrupar=dia', false);
});
