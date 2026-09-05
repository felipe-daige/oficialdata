<?php

use App\Models\ProvedorCusto;
use App\Models\ProvedorSaldo;
use App\Services\Provedores\RegistroCustoProvedor;
use App\Services\Provedores\SaldoProvedorService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * O emolumento do cartório no ledger de custo do provedor.
 *
 * 🔴 Sem isto o saldo DERIVADO do RI Digital fica parado no último marco para sempre: o
 * `provedor_custos` só via o que a InfoSimples fatura (sob o provedor `infosimples`), e o
 * emolumento sai de outro caixa. Medido em 2026-08-31: o derivado dizia R$ 130,34 e o portal
 * tinha R$ 81,30 — e o alerta de caixa baixo nunca dispararia.
 */
it('registra o emolumento sob o provedor do PORTAL, não sob o do transporte', function () {
    app(RegistroCustoProvedor::class)->registrarEmolumento(
        SaldoProvedorService::RIDIGITAL,
        'registradores_certidao',
        76.98,
    );

    $linha = ProvedorCusto::where('provedor', 'ridigital')->first();

    expect($linha)->not->toBeNull();
    expect((float) $linha->custo_reais)->toBe(76.98);
    // Nomeado para a tela de custos não misturar emolumento com chamada de API na mesma linha.
    expect($linha->slug)->toBe('emolumento/registradores_certidao');
    expect($linha->billable)->toBeTrue();
});

it('não registra emolumento zero — zero é DESCONHECIDO, nunca grátis', function () {
    // O MA devolve emolumento R$ 0,00. Gravar zero afundaria a média e faria o derivado mentir
    // para mais, que é o defeito que este método existe para corrigir.
    app(RegistroCustoProvedor::class)->registrarEmolumento(SaldoProvedorService::RIDIGITAL, 'x', 0.0);

    expect(ProvedorCusto::where('provedor', 'ridigital')->count())->toBe(0);
});

it('o emolumento DESCONTA do saldo derivado — era o furo', function () {
    ProvedorSaldo::create([
        'provedor' => 'ridigital',
        'saldo_reais' => 130.34,
        'tipo' => ProvedorSaldo::TIPO_CONFERENCIA,
        'referencia_em' => now()->subDays(2),
    ]);

    $servico = app(SaldoProvedorService::class);
    expect($servico->situacao('ridigital')['saldo'])->toBe(130.34);

    app(RegistroCustoProvedor::class)->registrarEmolumento(
        SaldoProvedorService::RIDIGITAL,
        'registradores_certidao',
        76.98,
    );

    // Antes da correção este número não se movia: `gasto_desde_marco` era sempre 0.
    $depois = $servico->situacao('ridigital');
    expect(round((float) $depois['saldo'], 2))->toBe(53.36);
    expect($depois['gasto_desde_marco'])->toBe(76.98);
});

it('o alerta de caixa baixo passa a disparar depois de emolumentos', function () {
    ProvedorSaldo::create([
        'provedor' => 'ridigital',
        'saldo_reais' => 130.34,
        'tipo' => ProvedorSaldo::TIPO_CONFERENCIA,
        'referencia_em' => now()->subDays(2),
    ]);

    $servico = app(SaldoProvedorService::class);
    expect($servico->situacao('ridigital')['baixo'])->toBeFalse();

    // Duas certidões de inteiro teor: R$ 153,96. É o cenário real — o saldo de R$ 81,30 medido em
    // produção cobre UMA certidão e acaba.
    foreach ([76.98, 76.98] as $valor) {
        app(RegistroCustoProvedor::class)->registrarEmolumento(SaldoProvedorService::RIDIGITAL, 'registradores_certidao', $valor);
    }

    $depois = $servico->situacao('ridigital');
    expect((float) $depois['saldo'])->toBeLessThan(0.0);
    expect($depois['baixo'])->toBeTrue();
});
