<?php

use App\Models\Account;
use App\Models\Processo;
use App\Services\Monitoramento\PrecoMonitoramento;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * 🔴 Cota de processos cobra só o EXCEDENTE (bug de 2026-10-01).
 *
 * A franquia decidia pela conta inteira (`usado < limite`): com 19 monitorados num plano de 18,
 * TODAS as 19 varreduras pagavam — e com exatamente 18 também, porque 18 < 18 é falso.
 *
 * 🔴 A cota do Pro é 15 desde 2026-10-31, e até então esta suíte estava VERMELHA por outro motivo:
 * `EscadaPlanos::capabilities()` zerava `processos_monitorados_inclusos` em `array_replace`, por
 * cima do que o seeder declarava. Com cota 0 não havia incluso nenhum e todo processo pagava.
 * Regra certa: os N monitorados mais ANTIGOS (`monitorado_desde`, depois `id`) são os inclusos; só
 * quem passou do teto paga. Sem processo em mãos (cotar um processo NOVO), vale "o próximo cabe?".
 *
 * E a franquia vem ANTES da escada por fonte (`advocacia.precos_por_plano`): toda fonte de robô
 * próprio tem degrau no Pro (R$ 0,50), e com a escada na frente a cota não valia em tribunal nenhum.
 */
beforeEach(function () {
    (new SubscriptionPlanSeeder)->run();
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau']);
});

function contaProComProcessos(int $quantos): array
{
    $user = usuarioNoPlano('profissional');
    Account::create(['owner_user_id' => $user->id, 'nome' => 'Conta '.$user->id]);

    $processos = [];
    foreach (range(1, $quantos) as $i) {
        $processos[] = Processo::create([
            'user_id' => $user->id,
            // Número TJSP de verdade no formato: a franquia vale para a fonte que o roteador escolhe.
            'numero_cnj' => str_pad((string) $i, 7, '0', STR_PAD_LEFT).'0020268260100',
            'monitorado' => true,
            'monitorado_desde' => now()->subDays(100 - $i),
            'frequencia_dias' => 1,
        ]);
    }

    return [$user->fresh(), $processos];
}

test('com 16 monitorados no Pro (15), só o mais novo paga', function () {
    [$user, $processos] = contaProComProcessos(16);
    $precos = app(PrecoMonitoramento::class);

    expect($precos->porVarreduraDe($user, 'tjsp_esaj_primeiro_grau', $processos[0]))->toBe(0.0)
        ->and($precos->porVarreduraDe($user, 'tjsp_esaj_primeiro_grau', $processos[14]))->toBe(0.0)
        // Fora da cota vale a escada do Pro para a fonte.
        ->and($precos->porVarreduraDe($user, 'tjsp_esaj_primeiro_grau', $processos[15]))->toBe(0.5);
});

test('com exatamente 15 monitorados nenhum paga', function () {
    [$user, $processos] = contaProComProcessos(15);

    expect(app(PrecoMonitoramento::class)->porVarreduraDe($user, 'tjsp_esaj_primeiro_grau', $processos[14]))->toBe(0.0);
});

test('cotar um processo NOVO com a cota cheia mostra preço', function () {
    [$user] = contaProComProcessos(15);

    expect(app(PrecoMonitoramento::class)->porVarreduraDe($user, 'tjsp_esaj_primeiro_grau'))->toBeGreaterThan(0.0);
});

test('a estimativa mensal cobra só o excedente', function () {
    [$user, $processos] = contaProComProcessos(16);
    $precos = app(PrecoMonitoramento::class);

    expect($precos->chaveFonteDe($processos[15]->numero_cnj, 1))->toBe('tjsp_esaj_primeiro_grau');

    // Só o 16º entra na conta; os 15 inclusos não somam nada.
    //
    // 🔴 A unidade mudou em 2026-10-31: a projeção é o EXCEDENTE × mensalidade do plano
    // (R$ 0,95 no Pro), não mais verificações × preço unitário. Multiplicar por
    // `varredurasPorMes()` aqui mostraria R$ 15,00 por um processo que custa R$ 0,95 no mês.
    expect($precos->mensalEstimadoDe($user))->toBe(0.95);
});
