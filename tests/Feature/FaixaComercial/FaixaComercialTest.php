<?php

use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

it('a rota /app/faixa-comercial renderiza e a antiga /app/plano não existe', function () {
    $user = User::factory()->create();
    actingAs($user);

    // /app/faixa-comercial agora é a página "Saldo e extrato" (faixas de volume foram eliminadas);
    // a antiga /app/plano não existe.
    get('/app/faixa-comercial')->assertOk();
    get('/app/plano')->assertNotFound();
});

it('a página de saldo mostra saldo e extrato (sem faixa)', function () {
    $user = User::factory()->create();
    actingAs($user);

    $html = get('/app/faixa-comercial')->assertOk()->getContent();

    expect($html)->toContain('Saldo atual');
    expect($html)->not->toContain('Custo por consulta em cada faixa');
    expect($html)->not->toContain('Como funciona a faixa comercial');
});

it('soma o consumo do LEDGER, não o bruto de consulta_lotes', function () {
    $user = User::factory()->create(['credits' => 100.00]);
    actingAs($user);

    // O lote grava o BRUTO da abertura; o ledger é quem sabe o que ficou pago.
    \App\Models\SaldoTransacao::create([
        'user_id' => $user->id, 'amount' => -10.00, 'balance_after' => 90.00,
        'type' => 'consulta_lote', 'description' => 'Consulta Compliance · 2 alvo(s)',
    ]);
    \App\Models\SaldoTransacao::create([
        'user_id' => $user->id, 'amount' => 4.00, 'balance_after' => 94.00,
        'type' => 'consulta_refund', 'description' => 'Estorno de R$ 4,00',
    ]);
    \App\Models\SaldoTransacao::create([
        'user_id' => $user->id, 'amount' => -3.00, 'balance_after' => 91.00,
        'type' => 'clearance_lote', 'description' => 'Clearance em lote',
    ]);

    $servico = new \App\Services\Financeiro\ExtratoConsumoService;
    $periodo = $servico->resolverPeriodo('6m');
    $resumo = $servico->resumo($user, $periodo['inicio'], $periodo['fim']);

    // 13 cobrados − 4 estornados
    expect($resumo['consumo'])->toBe(9.0)
        ->and($resumo['bruto'])->toBe(13.0)
        ->and($resumo['estornado'])->toBe(4.0)
        ->and($resumo['consultas'])->toBe(1);

    $rateio = collect($servico->porProduto($user, $periodo['inicio'], $periodo['fim']))->keyBy('chave');

    // Estorno abate o grupo que o gerou: consulta cai para 6, clearance fica inteiro.
    expect($rateio['consultas']['liquido'])->toBe(6.0)
        ->and($rateio['clearance']['liquido'])->toBe(3.0);
});

it('o filtro de período recorta os totais e aceita mês na URL', function () {
    $user = User::factory()->create();
    actingAs($user);

    \App\Models\SaldoTransacao::create([
        'user_id' => $user->id, 'amount' => -7.00, 'balance_after' => 0,
        'type' => 'consulta_lote', 'description' => 'Consulta deste mês',
    ]);
    \App\Models\SaldoTransacao::create([
        'user_id' => $user->id, 'amount' => -50.00, 'balance_after' => 0,
        'type' => 'consulta_lote', 'description' => 'Consulta de 3 meses atrás',
    ])->forceFill(['created_at' => now()->subMonths(3)])->save();

    $servico = new \App\Services\Financeiro\ExtratoConsumoService;

    $mes = $servico->resolverPeriodo('mes');
    expect($servico->resumo($user, $mes['inicio'], $mes['fim'])['consumo'])->toBe(7.0);

    $seisMeses = $servico->resolverPeriodo('6m');
    expect($servico->resumo($user, $seisMeses['inicio'], $seisMeses['fim'])['consumo'])->toBe(57.0);

    $antigo = now()->subMonths(3)->format('Y-m');
    $resolvido = $servico->resolverPeriodo($antigo);
    expect($resolvido['chave'])->toBe($antigo)
        ->and($servico->resumo($user, $resolvido['inicio'], $resolvido['fim'])['consumo'])->toBe(50.0);

    get('/app/faixa-comercial?periodo='.$antigo)->assertOk()->assertSee('Consulta de 3 meses atrás');
});

it('período inválido cai no padrão de 6 meses em vez de estourar', function () {
    $user = User::factory()->create();
    actingAs($user);

    $servico = new \App\Services\Financeiro\ExtratoConsumoService;

    foreach (['', 'lixo', '2026-13', '9999-99', '2099-01'] as $entrada) {
        expect($servico->resolverPeriodo($entrada)['chave'])->toBe('6m');
    }

    get('/app/faixa-comercial?periodo=lixo')->assertOk();
});

it('a tela mostra o produto que consumiu o saldo, não só consultas', function () {
    $user = User::factory()->create();
    actingAs($user);

    \App\Models\SaldoTransacao::create([
        'user_id' => $user->id, 'amount' => -11.25, 'balance_after' => 0,
        'type' => 'monitoramento_processo', 'description' => 'Monitoramento do processo 1045383-47.2025.8.26.0506',
    ]);

    $html = get('/app/faixa-comercial')->assertOk()->getContent();

    expect($html)->toContain('Monitoramento processual')
        ->toContain('Monitoramento do processo 1045383-47.2025.8.26.0506')
        // Rótulo vem do TipoSaldo — nunca o nome cru da coluna.
        ->not->toContain('Monitoramento_processo');
});

it('a faixa do plano estima a economia e aponta o próximo tier com desconto', function () {
    $user = User::factory()->create();
    actingAs($user);

    $faixa = (new \App\Services\Financeiro\FaixaComercialService)->doPlano($user, 100.00);

    // Sem assinatura o usuário é Free: 0% de desconto e nenhuma economia inventada.
    expect($faixa['desconto_pct'])->toBe(0.0)
        ->and($faixa['economia'])->toBe(0.0)
        ->and($faixa['elegivel'])->toBe(100.00);

    // Existe tier ativo com desconto maior — o incentivo é medido no consumo real.
    expect($faixa['proximo'])->not->toBeNull()
        ->and($faixa['proximo']['economia_extra'])->toBeGreaterThan(0);
});

it('sem processo monitorado a faixa de volume não aparece', function () {
    $user = User::factory()->create();

    expect((new \App\Services\Financeiro\FaixaComercialService)->doMonitoramento($user))->toBeNull();
});
