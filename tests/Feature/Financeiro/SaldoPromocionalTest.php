<?php

use App\Models\ConsultaLote;
use App\Models\MercadoPagoPayment;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Compatibilidade do saldo já concedido antes de09/10/2026; não é a configuração vigente.
beforeEach(fn () => config(['trial.aprovacao_manual' => false]));

/**
 * O ledger grava, em cada lançamento, quanto é saldo promocional. É o que deixa a trilha admin
 * separar receita (Mercado Pago) de bônus (trial, ajuste, saldo do plano) na margem.
 */
it('grava a fatia promocional em cada lançamento, gastando o bônus primeiro', function () {
    $saldo = app(SaldoService::class);
    $user = User::factory()->create(['credits' => 0]);

    $saldo->grantTrial($user, 20.0, now()->addDays(30));
    $pagamento = MercadoPagoPayment::create([
        'user_id' => $user->id, 'tipo' => 'avulso', 'pacote' => 'custom', 'status' => 'approved',
        'valor' => 100.0, 'creditos' => 100.0, 'idempotency_key' => 'k-promo-1',
    ]);
    $saldo->add($user, 100.0, 'purchase', 'Compra', $pagamento);

    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => 'finalizado', 'fontes_selecionadas' => ['cadastro'],
        'total_participantes' => 1, 'creditos_cobrados' => 30, 'tab_id' => 'promo',
    ]);
    $saldo->debitar($user, 30.0, 'consulta_lote', 'Consulta', $lote);
    $saldo->add($user, 15.0, 'consulta_refund', 'Estorno', $lote);

    $linhas = SaldoTransacao::where('user_id', $user->id)->orderBy('id')->get()
        ->map(fn ($t) => [$t->type, (float) $t->valor_promocional, (float) $t->saldo_promocional_apos])->all();

    expect($linhas)->toBe([
        ['trial_bonus', 20.0, 20.0],
        ['purchase', 0.0, 20.0],
        // 30 = 20 do trial + 10 pagos
        ['consulta_lote', -20.0, 0.0],
        // metade do débito volta, na mesma proporção (2/3 bônus)
        ['consulta_refund', 10.0, 10.0],
    ]);
});

it('o comando reproduz o histórico com a MESMA regra do lançamento ao vivo', function () {
    $saldo = app(SaldoService::class);
    $user = User::factory()->create(['credits' => 0]);
    $saldo->grantTrial($user, 20.0, now()->addDays(30));
    $pagamento = MercadoPagoPayment::create([
        'user_id' => $user->id, 'tipo' => 'avulso', 'pacote' => 'custom', 'status' => 'approved',
        'valor' => 50.0, 'creditos' => 50.0, 'idempotency_key' => 'k-promo-2',
    ]);
    $saldo->add($user, 50.0, 'purchase', 'Compra', $pagamento);
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => 'finalizado', 'fontes_selecionadas' => ['cadastro'],
        'total_participantes' => 1, 'creditos_cobrados' => 26, 'tab_id' => 'promo-2',
    ]);
    $saldo->debitar($user, 26.0, 'consulta_lote', 'Consulta', $lote);
    $saldo->add($user, 13.0, 'consulta_refund', 'Estorno', $lote);
    $saldo->debitar($user, 4.0, 'consulta_lote', 'Outra');

    $ao_vivo = fn () => SaldoTransacao::where('user_id', $user->id)->orderBy('id')
        ->get(['valor_promocional', 'saldo_promocional_apos'])->toArray();
    $esperado = $ao_vivo();

    SaldoTransacao::where('user_id', $user->id)->update(['valor_promocional' => null, 'saldo_promocional_apos' => null]);
    $this->artisan('saldo:ratear-promocional', ['--user' => $user->id])->assertSuccessful();

    expect($ao_vivo())->toBe($esperado);
});
