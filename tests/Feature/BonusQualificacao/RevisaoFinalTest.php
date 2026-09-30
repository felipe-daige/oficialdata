<?php

use App\Models\ConsultaLote;
use App\Models\MercadoPagoPayment;
use App\Models\User;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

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
    $this->get('/duvidas')->assertOk()
        ->assertDontSee('nasce com', false);
});

// Revisão final #5: a validade exibida é a data de São Paulo, não a de UTC.
it('a validade do bônus sai no fuso de São Paulo', function () {
    // 23h30 em SP = 02h30 UTC do dia seguinte.
    $this->travelTo(Carbon::parse('2026-10-10 02:30:00', 'UTC'));
    $u = User::factory()->create(['credits' => 0, 'email_verified_at' => now()]);
    app(\App\Services\Accounts\AccountService::class)->ensureForOwner($u);
    app(\App\Services\Comercial\BonusQualificacaoService::class)->enviar($u, [
        'ferramenta_atual' => 'jusbrasil', 'gasto_mensal' => 'zero', 'tamanho_operacao' => 'ate_10',
        'usuarios' => 'so_eu', 'consultas_prioritarias' => ['certidoes'], 'decisor' => 'eu',
        'prazo_decisao' => 'este_mes', 'como_conheceu' => 'google', 'resolver_agora' => 'x',
        'disponibilidade' => ['seg_manha'],
    ]);

    // Válido até 08/11 23h30 de SP — nunca "09/11".
    $this->actingAs($u->fresh())->get('/app/ganhe-saldo')->assertOk()
        ->assertSee('08/11/2026')->assertDontSee('09/11/2026');
    expect(\App\Models\SaldoTransacao::where('user_id', $u->id)->latest('id')->value('description'))
        ->toContain('08/11/2026');
});
