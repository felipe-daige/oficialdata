<?php

use App\Models\ProvedorCusto;
use App\Models\ProvedorSaldo;
use App\Models\User;
use App\Notifications\FechamentoPosPagoAdmin;
use App\Services\Accounts\AccountService;
use App\Services\Provedores\PosPagoProvedorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

/**
 * Provedor pós-pago (Sollos): competência = mês civil em São Paulo, fecha no dia 1, valor a pagar
 * = faturamento da própria Sollos, nosso ledger ao lado para conferência.
 */
function posPagoAdmin(): User
{
    $u = User::factory()->create(['is_admin' => true]);
    app(AccountService::class)->ensureForOwner($u);

    return $u;
}

function posPagoFaturamento(float $total, int $qtd = 3): void
{
    Http::fake(['sollos.test/consultas/faturamento*' => Http::response([
        'total' => $total, 'queries_realizadas' => $qtd, 'nao_cobradas' => ['com_erro' => 1, 'reembolsadas' => 0],
        'detalhes' => [['query_id' => 217, 'query_display_name' => 'PROTESTO NACIONAL COMPLETO + DATA', 'quantidade' => $qtd, 'subtotal' => $total]],
    ])]);
}

beforeEach(function () {
    config()->set('consultas.providers.sollos.token', 'sk_teste');
    config()->set('consultas.providers.sollos.base_url', 'https://sollos.test');
    config()->set('provedores.pos_pago', ['sollos' => ['rotulo' => 'Sollos Consultas', 'dia_fechamento' => 1]]);
    Carbon::setTestNow(Carbon::parse('2026-11-01 12:00:00', 'America/Sao_Paulo')->utc());
});

afterEach(fn () => Carbon::setTestNow());

it('o mês fechado fica a pagar com o valor da origem e o ledger ao lado', function () {
    posPagoFaturamento(5.40);
    ProvedorCusto::create(['provedor' => 'sollos', 'slug' => '217', 'custo_reais' => 3.60, 'billable' => true,
        'created_at' => Carbon::parse('2026-10-15 10:00:00', 'America/Sao_Paulo')->utc()]);

    $s = app(PosPagoProvedorService::class)->situacao('sollos', lerOrigem: true);

    expect($s['anterior']['competencia'])->toBe('2026-10')
        ->and($s['anterior']['rotulo'])->toBe('outubro/2026')
        ->and($s['anterior']['estado'])->toBe(PosPagoProvedorService::ESTADO_A_PAGAR)
        ->and($s['anterior']['origem_total'])->toBe(5.4)
        ->and($s['anterior']['ledger_total'])->toBe(3.6)
        ->and($s['atual']['competencia'])->toBe('2026-11')
        ->and($s['proximo_fechamento']->format('d/m/Y'))->toBe('01/12/2026');
    Http::assertSent(fn ($r) => str_contains($r->url(), 'start_date=2026-10-01') && str_contains($r->url(), 'end_date=2026-10-31')
        && $r->hasHeader('x-access-token', 'sk_teste'));
});

// ⚠️ Competência em São Paulo: 23h do dia 31 em SP já é dia 1 em UTC.
it('a chamada das 23h do último dia conta no mês dela, em São Paulo', function () {
    posPagoFaturamento(0, 0);
    ProvedorCusto::create(['provedor' => 'sollos', 'slug' => '40', 'custo_reais' => 0.28, 'billable' => true,
        'created_at' => Carbon::parse('2026-10-31 23:30:00', 'America/Sao_Paulo')->utc()]);

    $s = app(PosPagoProvedorService::class)->situacao('sollos');

    expect($s['anterior']['ledger_total'])->toBe(0.28)->and($s['atual']['ledger_total'])->toBe(0.0);
});

it('registrar o pagamento quita a competência e não vira marco de saldo', function () {
    posPagoFaturamento(5.40);
    $svc = app(PosPagoProvedorService::class);

    $svc->registrarAcerto('sollos', '2026-10', 5.40, now(), null, 'Pix');
    $s = $svc->situacao('sollos', lerOrigem: true);

    expect($s['anterior']['estado'])->toBe(PosPagoProvedorService::ESTADO_PAGA)
        ->and((float) $s['anterior']['acerto']->saldo_reais)->toBe(5.4)
        ->and(ProvedorSaldo::ultimoDe('sollos'))->toBeNull();
});

it('mês sem consumo não fica a pagar', function () {
    posPagoFaturamento(0, 0);

    expect(app(PosPagoProvedorService::class)->situacao('sollos', lerOrigem: true)['anterior']['estado'])
        ->toBe(PosPagoProvedorService::ESTADO_SEM_CONSUMO);
});

it('origem fora do ar: o valor cai no nosso registro', function () {
    Http::fake(['sollos.test/*' => Http::response(['message' => 'erro'], 500)]);
    ProvedorCusto::create(['provedor' => 'sollos', 'slug' => '217', 'custo_reais' => 1.80, 'billable' => true,
        'created_at' => Carbon::parse('2026-10-10 10:00:00', 'America/Sao_Paulo')->utc()]);

    $mes = app(PosPagoProvedorService::class)->situacao('sollos', lerOrigem: true)['anterior'];

    expect($mes['origem_total'])->toBeNull()->and($mes['ledger_total'])->toBe(1.8)->and($mes['estado'])->toBe('a_pagar');
});

it('no dia do fechamento avisa os admins uma vez só por competência', function () {
    Notification::fake();
    posPagoFaturamento(5.40);
    $admin = posPagoAdmin();
    $svc = app(PosPagoProvedorService::class);

    expect($svc->avisarFechamento())->toBe(1)->and($svc->avisarFechamento())->toBe(0);
    Notification::assertSentTo($admin, FechamentoPosPagoAdmin::class, fn ($n) => $n->competencia === 'outubro/2026' && $n->valorOrigem === 5.4);
});

it('antes do dia de fechamento não avisa', function () {
    Notification::fake();
    posPagoFaturamento(5.40);
    posPagoAdmin();
    config()->set('provedores.pos_pago.sollos.dia_fechamento', 5);

    expect(app(PosPagoProvedorService::class)->avisarFechamento())->toBe(0);
    Notification::assertNothingSent();
});

it('o painel mostra o card e o admin registra o pagamento', function () {
    posPagoFaturamento(5.40);
    $admin = posPagoAdmin();

    $this->actingAs($admin)->get(route('app.admin.dinheiro', ['gaveta' => 'custos']))
        ->assertOk()->assertSee('Sollos Consultas')->assertSee('Pós-pago')->assertSee('a pagar')->assertSee('5,40');

    $this->actingAs($admin)->post('/app/admin/provedores/pos-pago', [
        'provedor' => 'sollos', 'competencia' => '2026-10', 'valor_reais' => '5.40', 'pago_em' => '2026-11-01', 'observacao' => 'Pix',
    ])->assertRedirect('/app/admin/provedores');

    expect(ProvedorSaldo::where('tipo', ProvedorSaldo::TIPO_ACERTO_POS_PAGO)->count())->toBe(1);
});

it('quem não é admin não registra pagamento', function () {
    $comum = User::factory()->create(['is_admin' => false]);
    app(AccountService::class)->ensureForOwner($comum);

    $this->actingAs($comum)->post('/app/admin/provedores/pos-pago', [
        'provedor' => 'sollos', 'competencia' => '2026-10', 'valor_reais' => '5.40', 'pago_em' => '2026-11-01',
    ])->assertForbidden();
});
