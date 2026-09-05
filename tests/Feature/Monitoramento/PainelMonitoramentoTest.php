<?php

use App\Models\AccountSubscription;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\ParticipanteGrupo;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush(); // guards 1×/ciclo do freio vivem no cache — isolar entre testes
});

/** Assinatura de conta (paga) — como freioAssinar em FreioConsumoV2Test, plano `essencial`. */
function painelAssinar(User $user, array $overrides = []): void
{
    test()->seed(SubscriptionPlanSeeder::class);
    $plano = SubscriptionPlan::where('codigo', 'essencial')->first();
    AccountSubscription::create(array_merge([
        'user_id' => $user->id, 'subscription_plan_id' => $plano->id,
        'status' => 'ativa', 'ciclo' => 'mensal', 'ultimo_grant_em' => now()->subDay(),
    ], $overrides));
}

/** Consumo já registrado no ciclo corrente do freio (deduções type=monitoramento_assinatura). */
function painelConsumoNoCiclo(User $user, int $creditos): void
{
    DB::table('credit_transactions')->insert([
        'user_id' => $user->id, 'amount' => -$creditos, 'balance_after' => 0,
        'type' => 'monitoramento_assinatura', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('painel lista monitorados dos 3 tipos com plano/frequência/custo', function () {
    $user = User::factory()->create();
    $plano = MonitoramentoPlano::porCodigo('licitacao') ?? MonitoramentoPlano::firstOrFail();

    $p = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11222333000181', 'razao_social' => 'Part Monitorado', 'uf' => 'SP']);
    MonitoramentoAssinatura::create(['user_id' => $user->id, 'participante_id' => $p->id, 'plano_id' => $plano->id, 'status' => 'ativo', 'frequencia_dias' => 30]);

    $grupo = ParticipanteGrupo::create(['user_id' => $user->id, 'nome' => 'Grupo Monitorado']);
    $grupo->participantes()->attach($p->id);
    MonitoramentoAssinatura::create(['user_id' => $user->id, 'grupo_id' => $grupo->id, 'plano_id' => $plano->id, 'status' => 'pausado', 'frequencia_dias' => 7]);

    $resp = actingAs($user)->get(route('app.monitoramento.painel'));

    $resp->assertOk();
    $resp->assertSee('Part Monitorado');
    $resp->assertSee('Grupo Monitorado');
    $resp->assertSee('1 membro', false);
    $resp->assertSee('painel-monitorados', false);
    $resp->assertSee('Quem e o que está sendo acompanhado');
    $resp->assertSee('CND Federal (PGFN/RFB)');
    $resp->assertSee('Regularidade do FGTS (CRF)');
    $resp->assertSee('CNDT (débitos trabalhistas)');
    $resp->assertSee('data-monitoramento-ficha=', false);
    $resp->assertSee('painel-grupos', false);
});

it('painel nomeia cada fonte à la carte em vez de mostrar apenas uma contagem', function () {
    $user = User::factory()->create();
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '11222333000181',
        'razao_social' => 'Alvo com Fontes Visíveis',
        'uf' => 'SP',
    ]);
    MonitoramentoAssinatura::create([
        'user_id' => $user->id,
        'participante_id' => $p->id,
        'fontes' => ['cnd_federal', 'crf_fgts', 'cndt'],
        'status' => 'ativo',
        'frequencia_dias' => 1,
        'proxima_execucao_em' => now(),
    ]);

    actingAs($user)->get(route('app.monitoramento.painel'))
        ->assertOk()
        ->assertSee('Alvo com Fontes Visíveis')
        ->assertSee('CND Federal (Receita/PGFN)')
        ->assertSee('CRF FGTS (Caixa)')
        ->assertSee('CNDT (débitos trabalhistas)')
        ->assertSee('3 itens')
        ->assertSee('Diária')
        ->assertSee('Hoje')
        ->assertSee('Próxima verificação')
        ->assertDontSee('3 consulta(s) selecionada(s)');
});

it('painel não vaza assinaturas de outro usuário', function () {
    $dono = User::factory()->create();
    $plano = MonitoramentoPlano::porCodigo('licitacao') ?? MonitoramentoPlano::firstOrFail();
    $p = Participante::create(['cliente_id' => donoTeste($dono->id), 'user_id' => $dono->id, 'documento' => '11222333000181', 'razao_social' => 'Alheio Secreto', 'uf' => 'SP']);
    MonitoramentoAssinatura::create(['user_id' => $dono->id, 'participante_id' => $p->id, 'plano_id' => $plano->id, 'status' => 'ativo', 'frequencia_dias' => 30]);

    actingAs(User::factory()->create())
        ->get(route('app.monitoramento.painel'))
        ->assertOk()
        ->assertDontSee('Alheio Secreto');
});

it('grupos/{id}/participantes devolve JSON de membros pro modal do painel', function () {
    $user = User::factory()->create();
    $grupo = ParticipanteGrupo::create(['user_id' => $user->id, 'nome' => 'Grupo Membros']);
    $p = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11222333000181', 'razao_social' => 'Membro Um', 'uf' => 'SP']);
    $grupo->participantes()->attach($p->id);

    // Membro de outro usuário anexado ao grupo não pode vazar.
    $outro = Participante::create(['cliente_id' => donoTeste(User::factory()->create()->id), 'user_id' => User::factory()->create()->id, 'documento' => '99888777000166', 'razao_social' => 'Alheio', 'uf' => 'SP']);
    $grupo->participantes()->attach($outro->id);

    $resp = actingAs($user)->getJson(route('app.monitoramento.grupos.participantes', ['id' => $grupo->id]));

    $resp->assertOk()
        ->assertJson(['success' => true])
        ->assertJsonCount(1, 'participantes')
        ->assertJsonPath('participantes.0.nome', 'Membro Um');

    // Grupo alheio → 404
    actingAs(User::factory()->create())
        ->getJson(route('app.monitoramento.grupos.participantes', ['id' => $grupo->id]))
        ->assertNotFound();
});

it('/app/monitoramento/grupos redireciona 301 pro painel', function () {
    actingAs(User::factory()->create())
        ->get('/app/monitoramento/grupos')
        ->assertRedirect(route('app.monitoramento.painel'));
});

it('/app/consultas serve o painel e as URIs antigas redirecionam', function () {
    $user = User::factory()->create();
    actingAs($user)->get('/app/consultas')->assertOk();
    // O painel saiu de /app/consulta/painel em 2026-08-01. Link salvo/indexado não pode quebrar,
    // e o 301 tem de preservar a query (?participantes=, ?clientes=, ?fonte= pré-selecionam alvo).
    actingAs($user)->get('/app/consulta/painel')->assertRedirect('/app/consultas');
    actingAs($user)->get('/app/consulta/nova')->assertRedirect('/app/consultas');
    actingAs($user)->get('/app/consulta/painel?participantes=7')->assertRedirect('/app/consultas?participantes=7');
    // Prefixo legado /app/consultas/* aponta DIRETO pro painel — sem encadear dois 301.
    actingAs($user)->get('/app/consultas/nova')->assertRedirect('/app/consultas');
    actingAs($user)->get('/app/consultas/avulso')->assertRedirect('/app/consultas');
});

it('o route name app.consulta.nova resolve para /app/consultas', function () {
    expect(route('app.consulta.nova', absolute: false))->toBe('/app/consultas');
});

it('painel mostra badge do motivo em assinatura pausada por saldo', function () {
    $user = User::factory()->create();
    $plano = MonitoramentoPlano::porCodigo('licitacao') ?? MonitoramentoPlano::firstOrFail();
    $p = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11222333000181', 'razao_social' => 'Part Pausado', 'uf' => 'SP']);
    $assinatura = MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'plano_id' => $plano->id,
        'status' => 'ativo', 'frequencia_dias' => 30,
    ]);
    $assinatura->pausar('saldo');

    $resp = actingAs($user)->get(route('app.monitoramento.painel'));

    $resp->assertOk()->assertSee('sem saldo');
});

it('painel mostra badge aguardando próximo ciclo quando o freio segura a assinatura', function () {
    $user = User::factory()->create(['credits' => 100]);
    painelAssinar($user, ['limite_consumo_automatico' => 5]); // cap 5
    painelConsumoNoCiclo($user, 5); // consumo 5 já feito no ciclo

    $plano = MonitoramentoPlano::porCodigo('licitacao') ?? MonitoramentoPlano::firstOrFail(); // custo 20 > cap 5
    $p = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11222333000181', 'razao_social' => 'Part Aguardando', 'uf' => 'SP']);
    MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'plano_id' => $plano->id,
        'status' => 'ativo', 'frequencia_dias' => 30, 'proxima_execucao_em' => now()->subDay(),
    ]);

    $resp = actingAs($user)->get(route('app.monitoramento.painel'));

    $resp->assertOk()->assertSee('Aguardando próximo ciclo');
});

it('painel renderiza a barra de consumo do ciclo quando há cap', function () {
    $user = User::factory()->create(['credits' => 100]);
    painelAssinar($user, ['limite_consumo_automatico' => 50]);

    $plano = MonitoramentoPlano::porCodigo('licitacao') ?? MonitoramentoPlano::firstOrFail();
    $p = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11222333000181', 'razao_social' => 'Part Barra', 'uf' => 'SP']);
    MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'plano_id' => $plano->id,
        'status' => 'ativo', 'frequencia_dias' => 30, 'proxima_execucao_em' => now()->subDay(),
    ]);

    $resp = actingAs($user)->get(route('app.monitoramento.painel'));

    $resp->assertOk()
        ->assertSee('Consumo do ciclo')
        ->assertSee('Projetado at')
        ->assertSee('id="teto-efetivo-valor"', false)
        ->assertSee('id="consumo-ciclo-percentual"', false)
        ->assertSee('id="consumo-ciclo-barra"', false)
        ->assertSee('id="input-limite-consumo" inputmode="decimal"', false)
        ->assertSee('value="50,00"', false)
        ->assertSee('data-max-unidades="1000000"', false);
});

it('modal novo monitorado expõe o estimador de custo mensal/trimestral', function () {
    $user = User::factory()->create();
    $grupo = ParticipanteGrupo::create(['user_id' => $user->id, 'nome' => 'Grupo Custo']);
    $p = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11222333000181', 'razao_social' => 'Membro', 'uf' => 'SP']);
    $grupo->participantes()->attach($p->id);

    $resp = actingAs($user)->get(route('app.monitoramento.painel'));

    $resp->assertOk()
        // linha do estimador (escondida até ter alvo selecionado)
        ->assertSee('id="mon-custo-estimado"', false)
        // dados que o JS usa pro cálculo: custo em R$ por plano e nº de membros por grupo
        ->assertSee('data-custo="', false)
        ->assertSee('data-membros="1"', false)
        ->assertSee('id="form-monitorar"', false);
});

// ── Frequência dirigida pelo produto, não pelo tier ─────────────────────────

it('modal identifica o produto gratuito mensal e mantém frequências dos pagos disponíveis', function () {
    test()->seed(SubscriptionPlanSeeder::class);
    $user = User::factory()->create(); // sem assinatura → Free (mínimo 30 dias)

    $resp = actingAs($user)->get(route('app.monitoramento.painel'));

    $resp->assertOk()
        ->assertSee('data-gratuito="1"', false)
        ->assertSee('Produtos pagos liberam todas as frequências')
        ->assertSee('value="diario"', false)
        ->assertDontSee('requer plano superior');
});

it('modal não trava frequência por tier profissional', function () {
    test()->seed(SubscriptionPlanSeeder::class);
    $user = User::factory()->create();
    painelAssinar($user, [
        'subscription_plan_id' => SubscriptionPlan::where('codigo', 'profissional')->firstOrFail()->id,
    ]);

    $html = actingAs($user)->get(route('app.monitoramento.painel'))->assertOk()->getContent();

    expect($html)->toContain('value="diario"')
        ->toContain('value="semanal"')
        ->toContain('value="quinzenal"')
        ->not->toContain('requer plano superior');
});

it('modal também libera todas as frequências no trial', function () {
    test()->seed(SubscriptionPlanSeeder::class);
    $user = User::factory()->trialAtivo()->create();

    $html = actingAs($user)->get(route('app.monitoramento.painel'))->assertOk()->getContent();

    expect($html)->not->toContain('requer plano superior')
        ->not->toContain('value="diario" disabled')
        ->toContain('Produtos pagos liberam todas as frequências');
});
