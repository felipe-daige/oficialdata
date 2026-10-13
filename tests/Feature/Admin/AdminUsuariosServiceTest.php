<?php

use App\Models\AccountMember;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Admin\AdminUsuariosService;
use App\Support\VinculoAssento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('lista usuários com contagens derivadas e busca', function () {
    $a = User::factory()->create(['name' => 'Alpha', 'email' => 'alpha@x.com', 'empresa' => 'AlphaCorp', 'credits' => 10]);
    User::factory()->create(['name' => 'Beta', 'email' => 'beta@x.com']);

    DB::table('consulta_lotes')->insert(['user_id' => $a->id, 'status' => 'finalizado', 'total_participantes' => 1, 'creditos_cobrados' => 1, 'tab_id' => 't', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('efd_importacoes')->insert(['user_id' => $a->id, 'tipo_efd' => 'EFD ICMS/IPI', 'filename' => 'f', 'status' => 'concluido', 'iniciado_em' => now(), 'created_at' => now(), 'updated_at' => now()]);

    $svc = app(AdminUsuariosService::class);

    $todos = $svc->lista([], 20, 1);
    expect($todos->total())->toBe(2);
    $alpha = collect($todos->items())->firstWhere('id', $a->id);
    expect((int) $alpha->qtd_consultas)->toBe(1);
    expect((int) $alpha->qtd_importacoes)->toBe(1);

    $busca = $svc->lista(['q' => 'AlphaCorp'], 20, 1);
    expect($busca->total())->toBe(1);
    expect($busca->items()[0]->id)->toBe($a->id);
});

it('kpis do usuário somam consumo e pagamentos', function () {
    $u = User::factory()->create();
    DB::table('credit_transactions')->insert(['user_id' => $u->id, 'amount' => -7, 'balance_after' => 0, 'type' => 'consulta_lote', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('mercado_pago_payments')->insert(['user_id' => $u->id, 'status' => 'approved', 'valor' => 50.0, 'creditos' => 0, 'pacote' => 'licitacao', 'idempotency_key' => 'k-50', 'created_at' => now(), 'updated_at' => now()]);

    $k = app(AdminUsuariosService::class)->kpis($u->id);
    expect($k['creditos_consumidos'])->toBe(7.0);
    expect($k['total_pago'])->toBe(50.0);
});

it('detalhe consolida conta, financeiro e uso do usuário', function () {
    $u = User::factory()->trialAtivo()->create(['credits' => 25]);

    DB::table('clientes')->insert([
        'user_id' => $u->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '12345678000190',
        'razao_social' => 'Cliente A',
        'ativo' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('participantes')->insert([
        'cliente_id' => donoTeste($u->id),
        'user_id' => $u->id,
        'documento' => '11111111000191',
        'razao_social' => 'Fornecedor A',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('consulta_lotes')->insert([
        'user_id' => $u->id,
        'status' => 'concluido',
        'total_participantes' => 2,
        'creditos_cobrados' => 3,
        'tab_id' => 'det',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('efd_importacoes')->insert([
        'user_id' => $u->id,
        'tipo_efd' => 'EFD ICMS/IPI',
        'filename' => 'efd.txt',
        'status' => 'erro',
        'iniciado_em' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('xml_importacoes')->insert([
        'user_id' => $u->id,
        'tipo_documento' => 'NFE',
        'filename' => 'nota.xml',
        'status' => 'concluido',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('nfe_consultas')->insert([
        'user_id' => $u->id,
        'chave_acesso' => str_repeat('1', 44),
        'status' => 'autorizada',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('credit_transactions')->insert([
        ['user_id' => $u->id, 'amount' => 30, 'balance_after' => 55, 'type' => 'purchase', 'description' => 'compra', 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $u->id, 'amount' => -5, 'balance_after' => 50, 'type' => 'consulta_lote', 'description' => 'uso', 'created_at' => now(), 'updated_at' => now()],
    ]);
    DB::table('mercado_pago_payments')->insert([
        'user_id' => $u->id,
        'status' => 'approved',
        'valor' => 30.0,
        'creditos' => 30,
        'pacote' => 'avulso',
        'idempotency_key' => 'detalhe-admin',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $detalhe = app(AdminUsuariosService::class)->detalhe($u->fresh());

    expect($detalhe['conta']['trial_ativo'])->toBeTrue();
    expect($detalhe['conta']['tem_compra_confirmada'])->toBeTrue();
    expect($detalhe['financeiro']['total_pago'])->toBe(30.0);
    expect($detalhe['financeiro']['creditos_consumidos'])->toBe(5.0);
    expect($detalhe['uso']['clientes_total'])->toBe(1);
    expect($detalhe['uso']['participantes_total'])->toBe(1);
    expect($detalhe['uso']['consultas_por_status']['concluido'])->toBe(1);
    expect($detalhe['uso']['importacoes_por_status'])->toMatchArray(['concluido' => 1, 'erro' => 1]);
    expect($detalhe['uso']['clearance_por_status']['autorizada'])->toBe(1);
});

it('ultimaSessao retorna a sessão mais recente do usuário', function () {
    $u = User::factory()->create();
    DB::table('sessions')->insert([
        ['id' => 's1', 'user_id' => $u->id, 'ip_address' => '1.1.1.1', 'user_agent' => 'UA', 'payload' => '', 'last_activity' => now()->subHour()->timestamp],
        ['id' => 's2', 'user_id' => $u->id, 'ip_address' => '2.2.2.2', 'user_agent' => 'UA', 'payload' => '', 'last_activity' => now()->timestamp],
    ]);

    $s = app(AdminUsuariosService::class)->ultimaSessao($u->id);
    expect($s->ip_address)->toBe('2.2.2.2');
});

it('timeline lista atividades do usuário ordenadas desc e cobre os tipos', function () {
    $u = User::factory()->create();
    DB::table('consulta_lotes')->insert(['user_id' => $u->id, 'status' => 'finalizado', 'total_participantes' => 3, 'creditos_cobrados' => 1, 'tab_id' => 't', 'created_at' => now()->subDays(2), 'updated_at' => now()]);
    DB::table('mercado_pago_payments')->insert(['user_id' => $u->id, 'status' => 'approved', 'valor' => 20.0, 'creditos' => 0, 'pacote' => 'licitacao', 'idempotency_key' => 'k-tl', 'created_at' => now(), 'updated_at' => now()]);

    $tl = app(AdminUsuariosService::class)->timeline($u->id);

    expect($tl)->toHaveCount(2);
    expect($tl->first()['tipo'])->toBe('pagamento');   // mais recente primeiro
    expect($tl->pluck('tipo')->all())->toContain('consulta');
});

it('lista aponta o caixa do dono e a cota de quem entra como assento', function () {
    // O assento nunca tem carteira: `users.credits` dele fica 0,00 e o console precisa dizer
    // de QUEM é o dinheiro, senão o suporte lê "sem saldo" em quem está trabalhando.
    $dono = User::factory()->create(['name' => 'Dona', 'email' => 'dona@x.com', 'credits' => 300]);
    $conta = app(AccountService::class)->ensureForOwner($dono)->account;

    $assento = User::factory()->create(['email' => 'operador@x.com', 'credits' => 0]);
    AccountMember::create([
        'account_id' => $conta->id,
        'user_id' => $assento->id,
        'papel' => AccountMember::PAPEL_OPERADOR,
        'cota_reais' => 50,
        'cota_definida_em' => now()->subDay(),
        'entrou_em' => now(),
    ]);

    // Consumo da cota é derivado do ledger pelo ator — o débito sai do caixa do DONO.
    DB::table('credit_transactions')->insert([
        'user_id' => $dono->id, 'actor_user_id' => $assento->id, 'amount' => -12,
        'balance_after' => 288, 'type' => 'consulta_lote', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $itens = collect(app(AdminUsuariosService::class)->lista([], 20, 1)->items());

    $vinculo = VinculoAssento::daLinhaAdmin($itens->firstWhere('id', $assento->id));
    expect($vinculo->ehAssento())->toBeTrue();
    expect($vinculo->donoId())->toBe($dono->id);
    expect($vinculo->donoEmail())->toBe('dona@x.com');
    expect($vinculo->caixaDono())->toBe(300.0);
    expect($vinculo->cotaTeto())->toBe(50.0);
    expect($vinculo->cotaConsumida())->toBe(12.0);
    expect($vinculo->cotaDisponivel())->toBe(38.0);

    // O dono não é assento de ninguém: a célula dele continua sendo o próprio saldo.
    expect(VinculoAssento::daLinhaAdmin($itens->firstWhere('id', $dono->id))->ehAssento())->toBeFalse();

    // No detalhe, "consumo" do assento sai do ator — `credit_transactions.user_id` dele é
    // sempre vazio, porque o débito saiu do caixa do dono.
    expect(VinculoAssento::doUsuario($assento->fresh())->consumoComoAtor())->toBe(12.0);
    expect(VinculoAssento::doUsuario($dono->fresh())->consumoComoAtor())->toBe(0.0);
});

it('assento sem cota definida aparece como sem teto, nao como zero', function () {
    // `cota_reais = null` é o padrão e significa "gasta o caixa livre". Confundir com 0,00
    // inverteria a leitura: zero é o teto mais apertado que existe.
    $dono = User::factory()->create(['credits' => 100]);
    $conta = app(AccountService::class)->ensureForOwner($dono)->account;
    $assento = User::factory()->create(['credits' => 0]);
    AccountMember::create([
        'account_id' => $conta->id,
        'user_id' => $assento->id,
        'papel' => AccountMember::PAPEL_LEITURA,
        'entrou_em' => now(),
    ]);

    $itens = collect(app(AdminUsuariosService::class)->lista([], 20, 1)->items());
    $vinculo = VinculoAssento::daLinhaAdmin($itens->firstWhere('id', $assento->id));

    expect($vinculo->cotaTeto())->toBeNull();
    expect($vinculo->cotaDisponivel())->toBeNull();
    expect($vinculo->rotuloCota())->toBe('sem teto de gasto');
});

/**
 * REGRESSÃO de 2026-09-11: a coluna Plano saía de uma subquery em `s.user_id = users.id`, e a
 * assinatura mora no DONO da conta. Os 10 assentos de um escritório em acordo de cortesia
 * apareciam como **Gratuito** no console — o operador concluiria que a concessão não pegou —, e o
 * dono aparecia como "Personalizado" em vez do nome negociado do acordo.
 */
it('o assento exibe o plano da conta, com o nome negociado do acordo', function () {
    $this->seed([
        \Database\Seeders\SubscriptionPlanSeeder::class,
        \Database\Seeders\PlanoPersonalizadoSeeder::class,
    ]);

    $dono = User::factory()->create(['email' => 'dono@escritorio.com']);
    app(AccountService::class)->ensureForOwner($dono);
    \App\Models\AccountSubscription::create([
        'user_id' => $dono->id,
        'subscription_plan_id' => \App\Models\SubscriptionPlan::where('codigo', 'personalizado')->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
        'iniciada_em' => now()->subDay(),
        'acordo_personalizado' => [
            'rotulo' => 'Escritório Piloto',
            'modo_consultas' => 'cortesia',
            'termina_em' => now()->addDays(20)->toIso8601String(),
        ],
    ]);

    $assento = User::factory()->create(['email' => 'assento@escritorio.com']);
    AccountMember::create([
        'account_id' => \App\Models\Account::where('owner_user_id', $dono->id)->value('id'),
        'user_id' => $assento->id,
        'papel' => AccountMember::PAPEL_OPERADOR,
    ]);

    $linhas = collect(app(AdminUsuariosService::class)->lista(['q' => 'escritorio.com'], 20, 1)->items())
        ->keyBy('id');

    expect($linhas[$dono->id]->plano_da_conta)->toBe('Escritório Piloto')
        ->and($linhas[$dono->id]->plano_herdado)->toBeFalse()
        ->and($linhas[$assento->id]->plano_da_conta)->toBe('Escritório Piloto')
        ->and($linhas[$assento->id]->plano_herdado)->toBeTrue()
        // A coluna crua segue existindo, e segue vazia no assento: ela alimenta o modal que
        // edita a assinatura DELE, não a da conta.
        ->and($linhas[$assento->id]->plano_nome)->toBeNull()
        // A data de morte do acordo vale para a conta inteira: o assento herda a mesma.
        ->and($linhas[$dono->id]->plano_expira_rotulo)->toBe('expira')
        ->and($linhas[$dono->id]->plano_expira_em?->toDateString())->toBe(now()->addDays(20)->toDateString())
        ->and($linhas[$assento->id]->plano_expira_em?->toDateString())->toBe(now()->addDays(20)->toDateString());
});

it('trial ativo mostra a data em que expira', function () {
    $this->seed([\Database\Seeders\SubscriptionPlanSeeder::class]);
    $trial = User::factory()->create([
        'email' => 'trial@x.com',
        'trial_used' => true,
        'trial_started_at' => now()->subDays(5),
        'trial_expires_at' => now()->addDays(25),
    ]);

    $linha = collect(app(AdminUsuariosService::class)->lista(['q' => 'trial@x.com'], 20, 1)->items())->first();

    expect($linha->plano_em_trial)->toBeTrue()
        ->and($linha->plano_expira_rotulo)->toBe('expira')
        ->and($linha->plano_expira_em?->equalTo($trial->trial_expires_at))->toBeTrue();
});

it('assinatura paga mostra a renovação, e Gratuito não mostra data', function () {
    $this->seed([\Database\Seeders\SubscriptionPlanSeeder::class]);
    $pago = User::factory()->create(['email' => 'pago@x.com']);
    $renova = now()->addDays(12)->startOfSecond();
    \App\Models\AccountSubscription::create([
        'user_id' => $pago->id,
        'subscription_plan_id' => \App\Models\SubscriptionPlan::where('codigo', 'escritorio')->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
        'iniciada_em' => now()->subDays(18),
        'renova_em' => $renova,
    ]);
    User::factory()->create(['email' => 'free@x.com']);

    $linhas = collect(app(AdminUsuariosService::class)->lista(['q' => '@x.com'], 20, 1)->items())->keyBy('email');

    expect($linhas['pago@x.com']->plano_expira_rotulo)->toBe('renova')
        ->and($linhas['pago@x.com']->plano_expira_em?->equalTo($renova))->toBeTrue()
        ->and($linhas['free@x.com']->plano_expira_em)->toBeNull();
});

it('quem não tem assinatura nem conta continua caindo no Gratuito', function () {
    $this->seed([\Database\Seeders\SubscriptionPlanSeeder::class]);
    $sozinho = User::factory()->create(['email' => 'sozinho@x.com']);

    $linha = collect(app(AdminUsuariosService::class)->lista(['q' => 'sozinho@x.com'], 20, 1)->items())->first();

    expect($linha->plano_da_conta)->toBe('Gratuito')
        ->and($linha->plano_herdado)->toBeFalse()
        ->and($linha->plano_em_trial)->toBeFalse();
});
