<?php

use App\Jobs\BackfillOabDjenJob;
use App\Jobs\BuscarCarteiraOabJob;
use App\Models\OabMonitorada;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Djen\CarteiraTribunalOab;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Support\Facades\Bus;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

// Gratuito com 1 OAB "só alertas" (Felipe, 2026-10-08): intimações do DJEN (API pública, R$ 0),
// sem a busca da carteira nos tribunais — que é o que gasta captcha. A carteira é dos planos pagos.

beforeEach(function () {
    (new SubscriptionPlanSeeder)->run();
    config()->set('monitoramento_oab.publico', true);
});

test('o Gratuito declara 1 OAB só de alertas', function () {
    $caps = SubscriptionPlan::where('codigo', 'free')->first()->capabilities;

    expect($caps['oabs_monitoradas'])->toBe(1)
        ->and($caps['oab_somente_alertas'])->toBeTrue();
});

test('no Gratuito, cadastrar a OAB busca as intimações e NÃO a carteira', function () {
    Bus::fake();
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/app/oab', ['oab' => 'MS9117'])->assertOk()->assertJson(['ok' => true]);

    Bus::assertDispatched(BackfillOabDjenJob::class);
    Bus::assertNotDispatched(BuscarCarteiraOabJob::class);
});

test('no Gratuito, a segunda OAB pede assinatura', function () {
    Bus::fake();
    $user = User::factory()->create();
    OabMonitorada::create(['user_id' => $user->id, 'numero' => '11555', 'uf' => 'SP', 'estados' => ['SP'], 'status' => 'ativa']);

    $this->actingAs($user)->postJson('/app/oab', ['oab' => 'MS9117'])
        ->assertStatus(422)->assertJson(['ok' => false, 'upgrade' => true]);
});

test('no Gratuito, escolher tribunais para a carteira pede assinatura', function () {
    Bus::fake();
    $user = User::factory()->create();
    $oab = OabMonitorada::create(['user_id' => $user->id, 'numero' => '9117', 'uf' => 'MS', 'estados' => ['MS'], 'status' => 'ativa']);

    $this->actingAs($user)->patchJson("/app/oab/{$oab->id}/estados", ['estados' => ['MS', 'SP']])
        ->assertStatus(422)->assertJson(['ok' => false, 'upgrade' => true]);

    Bus::assertNotDispatched(BuscarCarteiraOabJob::class);
    expect($oab->fresh()->estados)->toBe(['MS']);
});

test('🔴 o job da carteira não busca nada para conta só de alertas (cobre a rebusca semanal)', function () {
    $user = User::factory()->create();
    $oab = OabMonitorada::create(['user_id' => $user->id, 'numero' => '9117', 'uf' => 'MS', 'estados' => ['MS'], 'status' => 'ativa']);

    $this->mock(CarteiraTribunalOab::class)->shouldNotReceive('buscar');

    (new BuscarCarteiraOabJob($oab->id))->handle(app(CarteiraTribunalOab::class));
});

test('plano pago continua buscando a carteira', function () {
    Bus::fake();
    $user = usuarioNoPlano('essencial');

    $this->actingAs($user)->postJson('/app/oab', ['oab' => 'MS9117'])->assertOk();

    Bus::assertDispatched(BuscarCarteiraOabJob::class);
});

test('🔴 o cartão de progresso conclui quando o histórico chega — não espera carteira que não vem', function () {
    $user = User::factory()->create();
    $oab = OabMonitorada::create(['user_id' => $user->id, 'numero' => '9117', 'uf' => 'MS', 'estados' => ['MS'],
        'status' => 'ativa', 'backfill_concluido_em' => now()]);

    $estado = app(App\Services\Djen\ProgressoOab::class)->estado($oab);

    expect($estado['concluido'])->toBeTrue()
        ->and($estado['cartao']['frase'])->toBe('Alertas ativos')
        ->and($estado['cartao']['detalhe'])->toContain('planos pagos');
});

test('a tela do Gratuito avisa que são só alertas e não oferece a escolha de tribunais', function () {
    $user = User::factory()->create();
    OabMonitorada::create(['user_id' => $user->id, 'numero' => '9117', 'uf' => 'MS', 'estados' => ['MS'], 'status' => 'ativa']);

    $html = $this->actingAs($user)->get('/app/oab', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();

    expect($html)->toContain('data-oab-somente-alertas')->not->toContain('data-estados-oab=');
});

test('a tela de plano pago mantém a escolha de tribunais', function () {
    $user = usuarioNoPlano('essencial');
    OabMonitorada::create(['user_id' => $user->id, 'numero' => '9117', 'uf' => 'MS', 'estados' => ['MS'], 'status' => 'ativa']);

    $html = $this->actingAs($user)->get('/app/oab', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();

    expect($html)->toContain('data-estados-oab=')->not->toContain('data-oab-somente-alertas');
});
