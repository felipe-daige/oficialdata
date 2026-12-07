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

it('separa receita de caixa e margem diária por origem sem multiplicar débitos pelas chamadas', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-07 14:00:00', 'UTC'));
    $cliente = User::factory()->create();
    $interno = User::factory()->create(['is_admin' => true]);
    $lote = fn ($origem, $dono, $tab = null) => DB::table('consulta_lotes')->insertGetId([
        'user_id' => $dono->id, 'status' => 'concluido', 'total_participantes' => 1, 'origem' => $origem, 'tab_id' => $tab,
    ]);
    $movimento = fn ($tipo, $valor, $bonus, $fonte, $id, $em = null) => DB::table('credit_transactions')->insert([
        'user_id' => $cliente->id, 'type' => $tipo, 'amount' => $valor, 'valor_promocional' => $bonus,
        'balance_after' => 200, 'source_type' => $fonte, 'source_id' => $id, 'created_at' => $em ?? now(),
    ]);
    $custo = fn ($origem, $id, $valor, $em = null) => DB::table('provedor_custos')->insert([
        'provedor' => 'teste', 'slug' => 'teste', 'origem' => $origem, 'consulta_lote_id' => $id,
        'custo_reais' => $valor, 'created_at' => $em ?? now(),
    ]);
    pagamentoAnalytics($cliente, 'approved', 100, 'recarga');
    pagamentoAnalytics($cliente, 'approved', 49, 'subscription');
    DB::table('mercado_pago_payments')->where('user_id', $cliente->id)->where('tipo', 'subscription')
        ->update(['created_at' => now()->subDays(3), 'gateway' => 'asaas', 'payload' => json_encode(['paymentDate' => '2026-12-07'])]);
    DB::table('mercado_pago_payments')->where('user_id', $cliente->id)->where('tipo', 'recarga')
        ->update(['created_at' => now()->subDay(), 'credited_at' => now()]);
    pagamentoAnalytics($cliente, 'pending', 777);
    $movimento('purchase', 100, 0, null, null);
    $api = $lote('api', $cliente);
    $movimento('consulta_lote', -20, -5, \App\Models\ConsultaLote::class, $api, '2026-12-07 03:00:00');
    $movimento('consulta_refund', 4, 1, \App\Models\ConsultaLote::class, $api);
    $movimento('consulta_lote', -900, 0, \App\Models\ConsultaLote::class, $api, '2026-12-07 02:59:59');
    $custo('consulta', $api, 2.25);
    $custo('consulta', $api, 1.25);
    $custo('consulta', $api, 100, '2026-12-08 03:00:00');
    $custo('consulta', $lote('api', $interno), 300);
    $custo('manual', null, 200);
    $custo('monitoramento', null, 3);
    $movimento('monitoramento_processo_refund', 2, 0, null, null);
    $movimento('consulta_lote', -10, -10, \App\Models\Investigacao::class, $api);
    $custo('investigacao', null, 1);
    $consulta = $lote('consulta', $cliente);
    $movimento('consulta_lote', -10, 0, \App\Models\ConsultaLote::class, $consulta);

    foreach ([false, true] as $viaApi) {
        $comp = ['medicoes_operacionais' => [['registrado_em' => now()->toIso8601String(), 'ia_texto' => ['custo_reais' => 0.5]]]];
        if ($viaApi) {
            $comp['referencia_parceiro'] = 'parceiro-123';
        }
        $pedido = DB::table('relatorio_pedidos')->insertGetId([
            'user_id' => $cliente->id, 'tipo_pessoa' => 'PF', 'documento' => '123', 'finalidade' => 'teste',
            'composicao' => json_encode($comp), 'updated_at' => now(),
        ]);
        $movimento('relatorio', -8, 0, \App\Models\RelatorioPedido::class, $pedido);
        $custo('consulta', $lote('relatorio', $cliente, "relatorio-$pedido-principal"), 2);
    }

    $hoje = app(AdminAnalyticsService::class)->executivo(90)['hoje'];
    expect($hoje['data'])->toBe('07/12/2026')
        ->and($hoje['planos'])->toBe(49.0)->and($hoje['depositos'])->toBe(100.0)
        ->and($hoje['linhas']['API']['margem'])->toBe(14.0)
        ->and($hoje['linhas']['Investigação']['margem'])->toBe(-1.0)
        ->and($hoje['linhas']['Processos']['margem'])->toBe(-5.0)
        ->and($hoje['linhas']['Relatórios']['margem'])->toBe(5.5)
        ->and($hoje['linhas']['Consultas']['margem'])->toBe(10.0)
        ->and($hoje['total'])->toMatchArray(['consumo' => 36.0, 'custo' => 12.5, 'margem' => 23.5, 'pendencias' => 0]);
});

it('indica apuração parcial quando falta rateio ou custo de chamada faturada', function () {
    $cliente = User::factory()->create();
    $lote = DB::table('consulta_lotes')->insertGetId(['user_id' => $cliente->id, 'status' => 'concluido', 'total_participantes' => 1, 'origem' => 'investigacao']);
    DB::table('credit_transactions')->insert(['user_id' => $cliente->id, 'type' => 'consulta_lote', 'amount' => -80,
        'balance_after' => 20, 'created_at' => now()]);
    DB::table('consulta_resultados')->insert(['consulta_lote_id' => $lote, 'updated_at' => now(),
        'resultado_dados' => json_encode(['_fontes_meta' => ['fonte' => ['billable' => true]]])]);

    $hoje = app(AdminAnalyticsService::class)->executivo(7)['hoje'];
    expect($hoje['total']['consumo'])->toBe(0.0)
        ->and($hoje['total']['pendencias'])->toBe(2)
        ->and($hoje['linhas']['Investigação']['pendencias'])->toBe(1)
        ->and($hoje['linhas']['Origem não identificada']['pendencias'])->toBe(1);
});
