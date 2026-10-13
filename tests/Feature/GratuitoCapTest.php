<?php

use App\Models\AccountSubscription;
use App\Models\ConsultaLote;
use App\Models\MonitoramentoPlano;
use App\Models\SaldoTransacao;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\PricingCatalogService;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function criarLoteGratuito(User $user, int $qtd, string $status = ConsultaLote::STATUS_CONCLUIDO): void
{
    $plano = MonitoramentoPlano::where('codigo', 'gratuito')->first();
    ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => $plano->id,
        'status' => $status,
        'total_participantes' => $qtd,
        'creditos_cobrados' => 0,
        'tab_id' => (string) Str::uuid(),
    ]);
}

it('bloqueia 6a gratuita sem compra', function () {
    $user = User::factory()->create();
    criarLoteGratuito($user, 5);

    expect(app(PricingCatalogService::class)->gratuitoCapStatus($user, 1)['bloqueado'])->toBeTrue();
});

it('libera gratuito apos compra', function () {
    $user = User::factory()->create();
    SaldoTransacao::create(['user_id' => $user->id, 'type' => 'purchase', 'amount' => 500, 'balance_after' => 500]);
    criarLoteGratuito($user, 1);
    criarLoteGratuito($user, 1);
    criarLoteGratuito($user, 1);
    criarLoteGratuito($user, 1);
    criarLoteGratuito($user, 1);

    expect(app(PricingCatalogService::class)->gratuitoCapStatus($user, 1)['bloqueado'])->toBeFalse();
});

it('não aplica o cap a admin nem a assinatura paga ativa sem transação de compra', function () {
    $this->seed(SubscriptionPlanSeeder::class);

    $admin = User::factory()->create(['is_admin' => true]);
    criarLoteGratuito($admin, 3);

    $assinante = User::factory()->create();
    AccountSubscription::create([
        'user_id' => $assinante->id,
        'subscription_plan_id' => SubscriptionPlan::where('codigo', 'enterprise')->firstOrFail()->id,
        'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal',
    ]);
    criarLoteGratuito($assinante, 3);

    expect(app(PricingCatalogService::class)->gratuitoCapStatus($admin, 1)['bloqueado'])->toBeFalse()
        ->and(app(PricingCatalogService::class)->gratuitoCapStatus($assinante, 1)['bloqueado'])->toBeFalse();
});

it('retorna limite correto sem compra', function () {
    $user = User::factory()->create();

    $status = app(PricingCatalogService::class)->gratuitoCapStatus($user, 0);

    expect($status['limite'])->toBe(5)
        ->and($status['usados'])->toBe(0)
        ->and($status['restantes'])->toBe(5)
        ->and($status['bloqueado'])->toBeFalse();
});

it('contabiliza participantes consumidos corretamente', function () {
    $user = User::factory()->create();
    criarLoteGratuito($user, 2);

    $status = app(PricingCatalogService::class)->gratuitoCapStatus($user, 0);

    expect($status['usados'])->toBe(2)
        ->and($status['restantes'])->toBe(3)
        ->and($status['bloqueado'])->toBeFalse();
});

it('lotes de erro nao contam no cap gratuito', function () {
    $user = User::factory()->create();
    criarLoteGratuito($user, 10, ConsultaLote::STATUS_ERRO);

    $status = app(PricingCatalogService::class)->gratuitoCapStatus($user, 0);

    expect($status['usados'])->toBe(0)
        ->and($status['bloqueado'])->toBeFalse();
});

it('mostra o uso compartilhado nos cards gratuitos e remove o contador após depósito', function () {
    $user = User::factory()->create();
    criarLoteGratuito($user, 2);
    $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $fontes = collect($catalogo->grupos(null, $user->id))->pluck('fontes')->flatten(1);
    foreach (['cadastro', 'participacao_societaria'] as $chave) {
        $fonte = $fontes->firstWhere('chave', $chave);
        expect($fonte['cap_gratuito']['usados'])->toBe(2)
            ->and($fonte['cap_gratuito']['limite'])->toBe(5)
            ->and($fonte['cap_gratuito']['restantes'])->toBe(3);
    }
    expect($fontes->firstWhere('chave', 'cnd_federal')['cap_gratuito'])->toBeNull();
    $this->actingAs($user)->get('/app/consultas')->assertOk()->assertSee('2 de 5 usadas')->assertSee('3 consultas restantes.');

    SaldoTransacao::create(['user_id' => $user->id, 'type' => 'purchase', 'amount' => 100, 'balance_after' => 100]);
    $this->get('/app/consultas')->assertOk()->assertDontSee('de 5 usadas');
});
