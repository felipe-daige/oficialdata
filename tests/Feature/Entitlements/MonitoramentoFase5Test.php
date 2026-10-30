<?php

use App\Models\AccountSubscription;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(SubscriptionPlanSeeder::class);
});

function fase5Assinar(User $user, string $codigo, array $overrides = []): void
{
    $plano = SubscriptionPlan::where('codigo', $codigo)->first();
    AccountSubscription::create(array_merge([
        'user_id' => $user->id,
        'subscription_plan_id' => $plano->id,
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ], $overrides));
}

/** Escreve um teto de cadência na capability do plano — nenhum plano pago do seeder tem um. */
function fase5TetoDeCadencia(string $codigo, int $dias): void
{
    $plano = SubscriptionPlan::where('codigo', $codigo)->firstOrFail();
    $plano->update(['capabilities' => array_merge(
        $plano->capabilities ?? [],
        ['frequencia_minima_dias' => $dias],
    )]);
}

function fase5Participante(User $user, string $doc = '11222333000181'): Participante
{
    return Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => $doc, 'razao_social' => 'ACME',
    ]);
}

// ---- Freio de consumo (§6.2) ----

it('soma o consumo do auto-monitor no ciclo e detecta o cap estourado', function () {
    $user = User::factory()->create();
    fase5Assinar($user, 'essencial', ['ultimo_grant_em' => now()->subDay(), 'limite_consumo_automatico' => 5]);

    // consumo de monitor DENTRO do ciclo (conta)
    DB::table('credit_transactions')->insert([
        'user_id' => $user->id, 'amount' => -5, 'balance_after' => 0,
        'type' => 'monitoramento_assinatura', 'created_at' => now(), 'updated_at' => now(),
    ]);
    // consumo de monitor ANTES do ciclo (não conta)
    DB::table('credit_transactions')->insert([
        'user_id' => $user->id, 'amount' => -50, 'balance_after' => 0,
        'type' => 'monitoramento_assinatura', 'created_at' => now()->subDays(10), 'updated_at' => now(),
    ]);
    // dedução de outro tipo no ciclo (não conta)
    DB::table('credit_transactions')->insert([
        'user_id' => $user->id, 'amount' => -99, 'balance_after' => 0,
        'type' => 'consulta_lote', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $svc = app(EntitlementService::class);

    expect($svc->consumoMonitoramentoNoCiclo($user))->toBe(5.0);
    expect($svc->monitoramentoCapEstourado($user, 1))->toBeTrue();   // 5+1 > 5
    expect($svc->monitoramentoCapEstourado($user, 0))->toBeFalse();  // 5+0 > 5 = false
});

it('sem assinatura ativa não há teto derivado: o saldo é o limite', function () {
    $user = User::factory()->create(); // pré-pago puro: sem mensalidade de onde derivar
    $svc = app(EntitlementService::class);

    expect($svc->consumptionCap($user))->toBe(0.0);
    expect($svc->monitoramentoCapEstourado($user, 10))->toBeFalse();
    expect($svc->monitoramentoCapEstourado($user, 9999))->toBeFalse();
});

it('o motor ADIA a assinatura sem pausar ao estourar o cap de consumo', function () {
    Bus::fake();
    $user = User::factory()->create(['credits' => 100]); // saldo sobrando — não é o saldo que segura
    fase5Assinar($user, 'essencial', ['ultimo_grant_em' => now()->subDay(), 'limite_consumo_automatico' => 5]);
    DB::table('credit_transactions')->insert([
        'user_id' => $user->id, 'amount' => -5, 'balance_after' => 95,
        'type' => 'monitoramento_assinatura', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $p = fase5Participante($user);
    $a = MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $p->id,
        'plano_id' => MonitoramentoPlano::porCodigo('licitacao')->id, // custo 20
        'status' => 'ativo', 'frequencia_dias' => 30, 'proxima_execucao_em' => now()->subDay(),
    ]);

    $this->artisan('monitoramento:executar-pendentes')->assertSuccessful();

    expect($a->fresh()->status)->toBe('ativo')
        ->and($a->fresh()->proxima_execucao_em->isPast())->toBeTrue()
        ->and(MonitoramentoConsulta::where('assinatura_id', $a->id)->count())->toBe(0);
});

// ---- Gating de CNPJs monitorados ----

it('não bloqueia produto pago por quantidade de CNPJs do tier', function () {
    $user = User::factory()->create();
    fase5Assinar($user, 'free');

    // já tem 1 ativo (criado direto, fora do gate)
    $p1 = fase5Participante($user, '11222333000181');
    MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $p1->id,
        'plano_id' => MonitoramentoPlano::porCodigo('licitacao')->id,
        'status' => 'ativo', 'frequencia_dias' => 30, 'proxima_execucao_em' => now()->addDay(),
    ]);

    $p2 = fase5Participante($user, '11444777000161');
    actingAs($user)->postJson(route('app.monitoramento.assinatura.criar'), [
        'participante_id' => $p2->id,
        'plano_id' => MonitoramentoPlano::porCodigo('licitacao')->id,
        'frequencia' => 'mensal',
    ])->assertOk();

    expect(MonitoramentoAssinatura::where('participante_id', $p2->id)->count())->toBe(1);
});

it('limita somente o automonitoramento cadastral gratuito a um CNPJ mensal', function () {
    $user = User::factory()->create();
    $gratis = MonitoramentoPlano::porCodigo('gratuito');
    $p1 = fase5Participante($user, '11222333000181');
    MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $p1->id,
        'plano_id' => $gratis->id,
        'status' => 'ativo', 'frequencia_dias' => 30, 'proxima_execucao_em' => now()->addDay(),
    ]);

    $p2 = fase5Participante($user, '11444777000161');
    actingAs($user)->postJson(route('app.monitoramento.assinatura.criar'), [
        'participante_id' => $p2->id,
        'plano_id' => $gratis->id,
        'frequencia' => 'mensal',
    ])->assertStatus(403);
});

it('trial ativo não tem teto de CNPJs monitorados', function () {
    $user = User::factory()->create([
        'trial_used' => true,
        'trial_expires_at' => now()->addDays(10),
        'trial_credits_remaining' => 50,
    ]);
    $svc = app(EntitlementService::class);

    expect($svc->limiteCnpjsMonitorados($user))->toBeNull();
    expect($svc->podeMonitorarMaisCnpj($user, 999))->toBeTrue();
});

// ---- Edição do cap pelo contador ----

it('o contador define o cap de consumo na assinatura', function () {
    $user = User::factory()->create();
    fase5Assinar($user, 'essencial');

    actingAs($user)->postJson(route('app.monitoramento.limite-consumo'), ['limite' => 20])
        ->assertOk()
        ->assertJson([
            'success' => true,
            'limite_consumo_automatico' => 20,
            'cap_efetivo' => 20,
        ]);

    expect((int) $user->subscription()->first()->limite_consumo_automatico)->toBe(20);
});

it('o contador limpa o teto personalizado e recebe o cap padrão para atualizar a tela', function () {
    $user = User::factory()->create();
    fase5Assinar($user, 'essencial', ['limite_consumo_automatico' => 42]);
    $capPadrao = 150; // Essencial R$ 49: 3x = 147, abaixo do piso de R$ 150

    actingAs($user)->postJson(route('app.monitoramento.limite-consumo'), ['limite' => null])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('limite_consumo_automatico', null)
        ->assertJsonPath('cap_efetivo', $capPadrao);

    expect($user->subscription()->first()->limite_consumo_automatico)->toBeNull();
});

it('definir cap sem assinatura retorna 409', function () {
    $user = User::factory()->create();

    actingAs($user)->postJson(route('app.monitoramento.limite-consumo'), ['limite' => 20])
        ->assertStatus(409);
});

// ---- Fase 5.2: UI do freio — card migrou pro painel (consolidação 2026-07-04);
// a rota antiga "clientes" virou redirect 301 pro painel ----

it('rota antiga do hub redireciona pro painel', function () {
    $user = User::factory()->create();

    actingAs($user)->get(route('app.monitoramento.clientes'))
        ->assertRedirect(route('app.monitoramento.painel'));
});

it('painel mostra o card de freio para quem tem assinatura', function () {
    $user = User::factory()->create();
    fase5Assinar($user, 'essencial', ['limite_consumo_automatico' => 42]);

    actingAs($user)->get(route('app.monitoramento.painel'))
        ->assertOk()
        ->assertSee('<details id="painel-trava"', false)
        ->assertSee('data-consumo-toggle', false)
        ->assertSee('Ajustar limite')
        ->assertSee('Limite de gastos automáticos')
        ->assertSee('Teto personalizado (R$)');
});

it('painel mostra versão informativa do freio para usuário sem assinatura', function () {
    $user = User::factory()->create(); // Free puro, sem assinatura da conta

    actingAs($user)->get(route('app.monitoramento.painel'))
        ->assertOk()
        ->assertSee('<details id="painel-trava"', false)
        ->assertSee('Como funciona')
        ->assertSee('Limite de gastos automáticos')                        // cabeçalho sempre visível
        ->assertSee('Disponível com uma assinatura de monitoramento')      // a condição, não um número
        ->assertDontSee('Sua conta usa o limite padrão')                   // não há padrão sem mensalidade
        ->assertDontSee('Padrão da conta')
        ->assertDontSee('Teto personalizado (R$)');                        // sem o campo editável
});

// ---- Fase 5.1: gating de frequência e profundidade ----

it('a CADÊNCIA lê o teto do plano; a profundidade não (remedido em 2026-10-30)', function () {
    // Este teste afirmava mínimo SEMANAL no Essencial (decisão de 2026-08-20), e a afirmação
    // nunca saiu do papel: `frequencia_minima_dias` vale 1 em TODO plano pago do seeder, então
    // o teste passava por engano nenhum — ele falhava. Medido em 2026-10-29: a varredura custa
    // R$ 0,0185 e é cobrada por unidade (R$ 1,00 no Essencial), logo travar em semanal corta
    // RECEITA nossa em vez de proteger margem, e a exposição era zero (nenhuma conta ativa no
    // Essencial, nenhuma assinatura com `frequencia_dias < 7`). A regra foi retirada: plano pago
    // escolhe a cadência que paga. O teto do Gratuito (30) fica, porque ali não há receita.
    $user = User::factory()->create();
    fase5Assinar($user, 'essencial');
    $svc = app(EntitlementService::class);

    expect($svc->frequenciaMinimaMonitoramento($user))->toBe(1);
    expect($svc->permiteFrequenciaMonitoramento($user, 1))->toBeTrue();
    expect($svc->permiteFrequenciaMonitoramento($user, 30))->toBeTrue();

    // O MECANISMO do teto continua de pé — é só o Essencial que não o usa mais. Plano com a
    // capability escrita obedece a ela, e o usuário nasce depois da escrita porque `planFor()`
    // memoiza por id.
    fase5TetoDeCadencia('essencial', 7);
    $travado = User::factory()->create();
    fase5Assinar($travado, 'essencial');

    expect($svc->frequenciaMinimaMonitoramento($travado))->toBe(7);
    expect($svc->permiteFrequenciaMonitoramento($travado, 7))->toBeTrue();
    expect($svc->permiteFrequenciaMonitoramento($travado, 1))->toBeFalse();

    expect($svc->profundidadeMaximaMonitoramento($user))->toBe('due_diligence');
    expect($svc->permiteProfundidadeMonitoramento($user, 'licitacao'))->toBeTrue();
    expect($svc->permiteProfundidadeMonitoramento($user, 'compliance'))->toBeTrue();

    $trial = User::factory()->create([
        'trial_used' => true, 'trial_expires_at' => now()->addDays(10), 'trial_credits_remaining' => 50,
    ]);
    expect($svc->frequenciaMinimaMonitoramento($trial))->toBe(1);
    expect($svc->permiteProfundidadeMonitoramento($trial, 'compliance'))->toBeTrue();
});

it('o teto de cadência do plano vale também no POST direto de assinatura', function () {
    // A tela desabilita o radio, mas este endpoint é chamável direto — sem a trava aqui, um teto
    // de plano viraria débito recorrente mais frequente do que o plano vendeu. Nenhum plano do
    // seeder tem teto hoje (ver o teste de cadência acima), então o teto é escrito aqui: o que
    // está sob prova é a GUARDA do endpoint, não a tabela comercial.
    fase5TetoDeCadencia('essencial', 7);
    $user = User::factory()->create();
    fase5Assinar($user, 'essencial');
    $p = fase5Participante($user);

    actingAs($user)->postJson(route('app.monitoramento.assinatura.criar'), [
        'participante_id' => $p->id,
        'plano_id' => MonitoramentoPlano::porCodigo('licitacao')->id,
        'frequencia' => 'diario',
    ])->assertForbidden();

    expect(MonitoramentoAssinatura::where('participante_id', $p->id)->count())->toBe(0);

    actingAs($user)->postJson(route('app.monitoramento.assinatura.criar'), [
        'participante_id' => $p->id,
        'plano_id' => MonitoramentoPlano::porCodigo('licitacao')->id,
        'frequencia' => 'semanal',
    ])->assertOk();

    expect(MonitoramentoAssinatura::where('participante_id', $p->id)->count())->toBe(1);
});

it('permite Compliance em qualquer tier quando o produto está ativo', function () {
    $user = User::factory()->create();
    fase5Assinar($user, 'essencial');
    $p = fase5Participante($user);

    actingAs($user)->postJson(route('app.monitoramento.assinatura.criar'), [
        'participante_id' => $p->id,
        'plano_id' => MonitoramentoPlano::porCodigo('compliance')->id,
        'frequencia' => 'mensal',
    ])->assertOk();

    expect(MonitoramentoAssinatura::where('participante_id', $p->id)->count())->toBe(1);
});

it('barra fonte sensível (LGPD art. 11) no monitoramento à la carte recorrente', function () {
    // Safeguard: dado criminal sensível não pode ser monitorado em lote automático — o safeguard
    // de finalidade do executarFontes não existe no disparo agendado. Deve devolver 422.
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'x');
    config()->set('advocacia.fontes_sensiveis', ['mandado_prisao' => true]);
    config()->set('advocacia.fontes_publicas_liberadas', ['mandado_prisao']);

    $user = User::factory()->create();
    $p = fase5Participante($user, '52998224725'); // CPF (PF)

    actingAs($user)->postJson(route('app.monitoramento.assinatura.criar'), [
        'participante_id' => $p->id,
        'fontes' => ['mandado_prisao'],
        'frequencia' => 'mensal',
    ])->assertStatus(422)->assertJsonFragment(['success' => false]);

    expect(MonitoramentoAssinatura::where('participante_id', $p->id)->count())->toBe(0);
});
