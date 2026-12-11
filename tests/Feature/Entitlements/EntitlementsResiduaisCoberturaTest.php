<?php

use App\Models\AccountSubscription;
use App\Models\ConsultaLote;
use App\Models\MonitoramentoPlano;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Database\Seeders\MonitoramentoPlanoSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(SubscriptionPlanSeeder::class);
});

function coberturaComPlano(User $user, string $codigo): User
{
    $plano = SubscriptionPlan::where('codigo', $codigo)->first();
    AccountSubscription::create([
        'user_id' => $user->id, 'subscription_plan_id' => $plano->id,
        'status' => 'ativa', 'ciclo' => 'mensal',
    ]);

    return $user;
}

function coberturaTrialExpirado(User $user): User
{
    $user->forceFill([
        'trial_used' => true,
        'trial_started_at' => now()->subDays(90),
        'trial_expires_at' => now()->subDay(),
        'trial_credits_remaining' => 10,
    ])->save();

    return $user;
}

// ---- Trial EXPIRADO volta a valer o plano (Free puro) ----

it('trial expirado se comporta como Free: sem bi_completo, sem export, retenção 6m', function () {
    $svc = app(EntitlementService::class);
    $user = coberturaTrialExpirado(User::factory()->create());

    expect($svc->permits($user, 'bi_completo'))->toBeFalse()
        ->and($svc->permits($user, 'export'))->toBeFalse()
        ->and($svc->permitsExportFormat($user, 'csv'))->toBeFalse()
        ->and($svc->retencaoMeses($user))->toBe(6);
});

// ---- Matriz completa da capability export por plano ----

it('formats por plano batem com o seeder (free → enterprise)', function () {
    $svc = app(EntitlementService::class);

    expect($svc->exportFormats(User::factory()->create()))->toBe([])
        // Escada de 14/10/2026: o Essencial já exporta Excel; a API entra do Profissional para cima.
        ->and($svc->exportFormats(coberturaComPlano(User::factory()->create(), 'essencial')))->toBe(['csv', 'excel'])
        ->and($svc->exportFormats(coberturaComPlano(User::factory()->create(), 'profissional')))->toBe(['csv', 'excel', 'api'])
        ->and($svc->exportFormats(coberturaComPlano(User::factory()->create(), 'escritorio')))->toBe(['csv', 'excel', 'api'])
        ->and($svc->exportFormats(coberturaComPlano(User::factory()->create(), 'corporativo')))->toBe(['csv', 'excel', 'api'])
        ->and($svc->exportFormats(coberturaComPlano(User::factory()->create(), 'enterprise')))->toBe(['csv', 'excel', 'api']);
});

it('formato desconhecido nunca é permitido (nem no Enterprise)', function () {
    $svc = app(EntitlementService::class);

    expect($svc->permitsExportFormat(coberturaComPlano(User::factory()->create(), 'enterprise'), 'xml'))->toBeFalse();
});

// ---- Gate fino aplicado em TODAS as rotas de export XLSX (não só BI) ----

// Desde 14/10/2026 nenhum plano pago da escada fica sem Excel: quem não exporta é o Gratuito.
it('Gratuito (sem excel) recebe 403 em toda rota de export XLSX', function (string $metodo, string $rota) {
    $user = User::factory()->create();

    $resp = $metodo === 'post'
        ? actingAs($user)->post($rota)
        : actingAs($user)->get($rota);

    $resp->assertStatus(403);
})->with([
    ['get', '/app/alertas/exportar-xlsx'],
    ['post', '/app/clientes/exportar-xlsx'],
    ['post', '/app/participantes/exportar-xlsx'],
]);

it('Free puro recebe 403 nas rotas de export por FORMATO (CSV/XLSX)', function (string $metodo, string $rota) {
    $user = User::factory()->create();

    $resp = $metodo === 'post'
        ? actingAs($user)->post($rota)
        : actingAs($user)->get($rota);

    $resp->assertStatus(403);
})->with([
    ['get', '/app/alertas/exportar-csv'],
    ['post', '/app/clientes/exportar-csv'],
    ['post', '/app/participantes/exportar-csv'],
]);

// PDF (export sem formato) é universal — Free recebe com marca d'água, vira canal de aquisição.
it('Free puro NÃO é barrado no PDF (recebe com marca d\'água)', function (string $metodo, string $rota) {
    $user = User::factory()->create();

    $status = ($metodo === 'post'
        ? actingAs($user)->post($rota)
        : actingAs($user)->get($rota))->getStatusCode();

    expect($status)->not->toBe(403);
})->with([
    ['get', '/app/alertas/exportar-pdf'],
    ['post', '/app/clientes/exportar-pdf'],
    ['post', '/app/participantes/exportar-pdf'],
]);

it('Profissional passa pelo gate nas rotas XLSX (não-403)', function (string $metodo, string $rota) {
    $user = coberturaComPlano(User::factory()->create(), 'profissional');

    $resp = $metodo === 'post'
        ? actingAs($user)->post($rota)
        : actingAs($user)->get($rota);

    expect($resp->getStatusCode())->not->toBe(403);
})->with([
    ['get', '/app/alertas/exportar-xlsx'],
    ['post', '/app/clientes/exportar-xlsx'],
    ['post', '/app/participantes/exportar-xlsx'],
]);

it('Essencial passa pelo gate nas rotas CSV (não-403)', function (string $metodo, string $rota) {
    $user = coberturaComPlano(User::factory()->create(), 'essencial');

    $resp = $metodo === 'post'
        ? actingAs($user)->post($rota)
        : actingAs($user)->get($rota);

    expect($resp->getStatusCode())->not->toBe(403);
})->with([
    ['get', '/app/alertas/exportar-csv'],
    ['post', '/app/clientes/exportar-csv'],
    ['post', '/app/participantes/exportar-csv'],
]);

// ---- bi_completo: POSTs de alerta do catálogo-itens + Enterprise ----

it('Enterprise tem bi_completo', function () {
    $svc = app(EntitlementService::class);

    expect($svc->permits(coberturaComPlano(User::factory()->create(), 'enterprise'), 'bi_completo'))->toBeTrue();
});

// ---- Retenção: bordas e KPIs ----

function coberturaCriarLote(User $user, \Illuminate\Support\Carbon $criadoEm): ConsultaLote
{
    $plano = MonitoramentoPlano::porCodigo('gratuito') ?? MonitoramentoPlano::firstOrFail();

    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => $plano->id,
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => 'tab-cobertura-'.uniqid(),
    ]);

    $lote->timestamps = false;
    $lote->forceFill(['created_at' => $criadoEm])->save();

    return $lote;
}

it('borda da retenção: dentro de 6 meses aparece, além não', function () {
    $this->seed(MonitoramentoPlanoSeeder::class);

    $user = User::factory()->create();
    $dentroDaJanela = coberturaCriarLote($user, now()->subMonths(6)->addDay());
    $foraDaJanela = coberturaCriarLote($user, now()->subMonths(6)->subDay());

    $resp = actingAs($user)->get('/app/consulta/historico')->assertOk();

    $ids = collect($resp->viewData('lotes')->items())->pluck('id');
    expect($ids)->toContain($dentroDaJanela->id)
        ->and($ids)->not->toContain($foraDaJanela->id);
});

it('o total do histórico também exclui lotes fora da retenção', function () {
    $this->seed(MonitoramentoPlanoSeeder::class);

    $user = User::factory()->create();
    coberturaCriarLote($user, now()->subMonths(8));
    coberturaCriarLote($user, now()->subDays(3));

    $resp = actingAs($user)->get('/app/consulta/historico')->assertOk();

    expect($resp->viewData('lotes')->total())->toBe(1);
});

it('retenção convive com filtro de data do usuário (interseção)', function () {
    $this->seed(MonitoramentoPlanoSeeder::class);

    $user = User::factory()->create();
    coberturaCriarLote($user, now()->subMonths(8));
    $recente = coberturaCriarLote($user, now()->subDays(3));

    $resp = actingAs($user)
        ->get('/app/consulta/historico?data_inicio='.now()->subYear()->toDateString())
        ->assertOk();

    $ids = collect($resp->viewData('lotes')->items())->pluck('id')->all();
    expect($ids)->toBe([$recente->id]);
});

it('banner de retenção aparece para Free e não aparece para plano pago', function () {
    $this->seed(MonitoramentoPlanoSeeder::class);

    actingAs(User::factory()->create())
        ->get('/app/consulta/historico')
        ->assertOk()
        ->assertSee('últimos <strong>6 meses</strong>', false);

    actingAs(coberturaComPlano(User::factory()->create(), 'essencial'))
        ->get('/app/consulta/historico')
        ->assertOk()
        ->assertDontSee('últimos <strong>6 meses</strong>', false);
});

// ---- UI do BI: abas trancadas pro Free, livres pro pago ----

// ---- bi_completo estendido: Resumo Fiscal analítico (núcleo livre) ----

it('sidebar mantém links reais pro Free, sem cadeado no menu', function () {
    $resp = actingAs(User::factory()->create())->get('/app/dashboard')->assertOk();

    $resp->assertSee('href="/app/consulta/historico"', false);
    $resp->assertDontSee('href="/app/bi/catalogo-itens"', false);
    $resp->assertDontSee('href="/app/bi/cruzamentos"', false);
    $resp->assertDontSee('data-lock-pill', false);
});

it('sidebar sem cadeado pro plano pago', function () {
    $resp = actingAs(coberturaComPlano(User::factory()->create(), 'profissional'))
        ->get('/app/dashboard')->assertOk();

    $resp->assertSee('href="/app/consulta/historico"', false);
    $resp->assertDontSee('href="/app/bi/catalogo-itens"', false);
    $resp->assertDontSee('data-lock-pill', false);
});

