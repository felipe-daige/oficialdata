<?php

use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\SaldoService;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => \Illuminate\Support\Facades\Queue::fake());

// Compatibilidade do saldo já concedido antes de09/10/2026; não é a configuração vigente.
beforeEach(fn () => config(['trial.aprovacao_manual' => false]));

beforeEach(function () {
    $this->seed(SubscriptionPlanSeeder::class);
    $this->saldo = app(SaldoService::class);
});

function loteBonusTeste(User $u): ConsultaLote
{
    return ConsultaLote::create([
        'user_id' => $u->id, 'status' => 'finalizado', 'fontes_selecionadas' => ['cadastro'],
        'total_participantes' => 1, 'creditos_cobrados' => 4, 'tab_id' => 'bonus',
    ]);
}

it('credita no balde promocional sem ligar o trial', function () {
    $u = User::factory()->create(['credits' => 0]);

    $concedido = $this->saldo->concederBonusQualificacao($u, 10, 'Bônus do formulário');

    $u->refresh();
    expect($concedido)->toBe(10.0)
        ->and($u->credits)->toBe(10.0)
        ->and((float) $u->trial_credits_remaining)->toBe(10.0)
        ->and($u->trial_used)->toBeFalse()
        ->and($u->trial_expires_at)->toBeNull()
        ->and($u->bonus_expira_em->isSameDay(now()->addDays(30)))->toBeTrue()
        ->and(app(EntitlementService::class)->planFor($u)->codigo)->toBe('free');

    $linha = SaldoTransacao::where('user_id', $u->id)->latest('id')->first();
    expect($linha->type)->toBe('bonus_qualificacao')
        ->and((float) $linha->valor_promocional)->toBe(10.0);
});

it('segunda concessão renova a validade do balde inteiro', function () {
    $u = User::factory()->create(['credits' => 0]);
    $this->saldo->concederBonusQualificacao($u, 10, 'Formulário');
    $this->travel(20)->days();

    $this->saldo->concederBonusQualificacao($u->fresh(), 40, 'Atendimento');

    $u->refresh();
    expect($u->credits)->toBe(50.0)
        ->and($u->bonus_expira_em->isSameDay(now()->addDays(30)))->toBeTrue();
});

it('ignora valor zero ou negativo', function () {
    $u = User::factory()->create(['credits' => 0]);

    expect($this->saldo->concederBonusQualificacao($u, 0, 'x'))->toBe(0.0)
        ->and(SaldoTransacao::where('user_id', $u->id)->count())->toBe(0);
});

it('estorno de consumo volta ao balde do bônus vigente', function () {
    $u = User::factory()->create(['credits' => 0]);
    $this->saldo->concederBonusQualificacao($u, 10, 'Formulário');
    $lote = loteBonusTeste($u);
    $this->saldo->debitar($u->fresh(), 4, 'consulta_lote', 'Consulta', $lote);

    $this->saldo->add($u->fresh(), 4, 'consulta_refund', 'Estorno', $lote);

    expect((float) $u->fresh()->trial_credits_remaining)->toBe(10.0);
});

it('expira só o que sobrou do promocional, nunca o saldo pago', function () {
    $u = User::factory()->create(['credits' => 0]);
    $this->saldo->concederBonusQualificacao($u, 10, 'Formulário');
    $this->saldo->add($u->fresh(), 100, 'manual_add', 'Pago de teste');
    $this->saldo->debitar($u->fresh(), 4, 'consulta_lote', 'Consulta', loteBonusTeste($u));

    $this->travel(31)->days();
    $this->artisan('trial:expirar-saldo')->assertSuccessful();

    $u->refresh();
    // 10 bônus − 4 consumidos = 6 expiram; os 100 pagos ficam.
    expect($u->credits)->toBe(100.0)
        ->and((float) $u->trial_credits_remaining)->toBe(0.0)
        ->and(SaldoTransacao::where('user_id', $u->id)->latest('id')->value('type'))->toBe('bonus_expiracao');
});

it('não expira bônus ainda válido', function () {
    $u = User::factory()->create(['credits' => 0]);
    $this->saldo->concederBonusQualificacao($u, 10, 'Formulário');
    $this->travel(29)->days();

    $this->artisan('trial:expirar-saldo')->assertSuccessful();

    expect($u->fresh()->credits)->toBe(10.0);
});

it('continua expirando o trial antigo como antes', function () {
    $u = User::factory()->create(['credits' => 0]);
    $this->saldo->grantTrial($u, 20, now()->addDays(30));
    $this->travel(31)->days();

    $this->artisan('trial:expirar-saldo')->assertSuccessful();

    expect($u->fresh()->credits)->toBe(0.0)
        ->and(SaldoTransacao::where('user_id', $u->id)->latest('id')->value('type'))->toBe('trial_expiration');
});
