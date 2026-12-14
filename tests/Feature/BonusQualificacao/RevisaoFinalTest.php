<?php

use App\Models\ConsultaLote;
use App\Models\MercadoPagoPayment;
use App\Models\User;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(fn () => \Illuminate\Support\Facades\Queue::fake());

// Compatibilidade do saldo já concedido antes de09/10/2026; não é a configuração vigente.
beforeEach(fn () => config(['trial.aprovacao_manual' => false]));

function loteRevisaoBonus(User $u, string $tab): ConsultaLote
{
    return ConsultaLote::create([
        'user_id' => $u->id, 'status' => 'finalizado', 'fontes_selecionadas' => ['cadastro'],
        'total_participantes' => 1, 'creditos_cobrados' => 20, 'tab_id' => $tab,
    ]);
}

// Revisão final #2: estorno de consulta paga com dinheiro do Mercado Pago não pode virar saldo
// promocional — o balde expira, e saldo pago nunca expira.
it('estorno de consumo pago não entra no balde do bônus', function () {
    $saldo = app(SaldoService::class);
    $u = User::factory()->create(['credits' => 0]);

    $saldo->concederBonusQualificacao($u, 10, 'Formulário');
    $saldo->debitar($u->fresh(), 10, 'consulta_lote', 'Consulta A', loteRevisaoBonus($u, 'a'));

    $pagamento = MercadoPagoPayment::create([
        'user_id' => $u->id, 'tipo' => 'avulso', 'pacote' => 'custom', 'status' => 'approved',
        'valor' => 100.0, 'creditos' => 100.0, 'idempotency_key' => 'k-revisao-bonus',
    ]);
    $saldo->add($u->fresh(), 100, 'purchase', 'Compra', $pagamento);

    $loteB = loteRevisaoBonus($u, 'b');
    $saldo->debitar($u->fresh(), 20, 'consulta_lote', 'Consulta B', $loteB);
    $saldo->add($u->fresh(), 20, 'consulta_refund', 'Estorno B', $loteB);

    expect((float) $u->fresh()->trial_credits_remaining)->toBe(0.0)
        ->and($u->fresh()->credits)->toBe(100.0);
});

// Revisão final #1: nenhuma copy pública diz que a conta NASCE com saldo.
it('o FAQ não diz que a conta nasce com saldo', function () {
    // /duvidas virou as perguntas da home (10/12/2026).
    $this->get('/')->assertOk()
        ->assertDontSee('nasce com', false);
});

// A aprovação começa o período em UTC; a interface exibe horário de São Paulo.
it('a validade do trial aprovado sai no fuso de São Paulo', function () {
    $this->travelTo(Carbon::parse('2026-10-10 02:30:00', 'UTC'));
    $u = User::factory()->create(['credits' => 0, 'email_verified_at' => now()]);
    $service = app(\App\Services\Comercial\BonusQualificacaoService::class);
    $pedido = $service->enviar($u, ['resolver_agora' => 'Monitoramento de partes']);
    $service->concluir($pedido, User::factory()->create(['is_admin' => true]));
    $this->actingAs($u->fresh())->get('/app/ganhe-saldo')->assertOk()
        ->assertSee('16/10/2026 23:30')->assertDontSee('17/10/2026 02:30');
    expect((float) $u->fresh()->credits)->toBe(0.0);
});
