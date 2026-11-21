<?php

use App\Models\Account;
use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Services\Consultas\FranquiaCota;
use App\Support\Consultas\EixoFranquia;
use App\Support\Consultas\FranquiaConsumo;
use App\Support\Planos\MatrizPlanos;
use Database\Seeders\PlanoPersonalizadoSeeder;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

// Repasse da escada 2026-10 (Felipe, 2026-10-08): cotas menores, terceira cesta "Protesto e dívida
// ativa" (Sollos resumo + CADIN) e desconto acima da cota 10/20/40/80%.

beforeEach(fn () => (new SubscriptionPlanSeeder)->run());

test('as cotas e o desconto de cada plano seguem o repasse', function () {
    // Repasse de 2026-10-08 reajustado pela escada de 2026-10-14 (consultas 15 · 35 · 100 · 320,
    // desconto 15 · 30 · 50 · 80). Os números de 10-08 (20/40/120/250 e 10/20/40/80) ficaram no
    // teste depois de a escada mudar.
    $esperado = [
        'essencial' => [15, 0, 0, 15],
        'profissional' => [35, 0, 0, 30],
        'escritorio' => [100, 0, 0, 50],
        'corporativo' => [320, 0, 0, 80],
    ];

    foreach ($esperado as $codigo => [$consultas, $certidoes, $protesto, $desconto]) {
        $caps = SubscriptionPlan::where('codigo', $codigo)->first()->capabilities;
        expect([$caps['consultas_inclusas_mes'], $caps['certidoes_inclusas_mes'], $caps['protesto_divida_inclusas_mes'], $caps['margem_avulsa']])
            ->toBe([$consultas, $certidoes, $protesto, ['tipo' => 'desconto', 'valor' => $desconto]]);
    }

    expect(SubscriptionPlan::where('codigo', 'free')->first()->capabilities)->not->toHaveKey('protesto_divida_inclusas_mes');

    // OAB acompanha os usuários (2026-10-08): 1 · 3 · 5 · 10.
    expect(SubscriptionPlan::whereIn('codigo', ['essencial', 'profissional', 'escritorio', 'corporativo'])->orderBy('ordem')->get()
        ->map(fn ($p) => $p->capabilities['oabs_monitoradas'])->all())->toBe([1, 3, 5, 10]);
});

test('protesto resumo e CADIN caem na cesta própria, contando 1; protesto com datas e crédito não', function () {
    expect(EixoFranquia::de('protestos_resumo'))->toBe(EixoFranquia::PROTESTO_DIVIDA)
        ->and(EixoFranquia::unidades('protestos_resumo'))->toBe(1)
        ->and(EixoFranquia::de('cadin_nacional'))->toBe(EixoFranquia::PROTESTO_DIVIDA)
        ->and(EixoFranquia::unidades('cadin_nacional'))->toBe(1)
        ->and(EixoFranquia::de('protestos'))->toBe(EixoFranquia::CONSULTAS)
        ->and(EixoFranquia::de('credito_score_pf'))->toBeNull();
});

test('a cesta cobre até o limite do plano sem gastar a cota de consultas', function () {
    $user = usuarioNoPlano('profissional');
    $user->subscription->plan->update(['capabilities' => array_replace($user->subscription->plan->capabilities, ['escada_ordinarias' => false, 'consultas_inclusas_mes' => 20, 'protesto_divida_inclusas_mes' => 10])]);
    $user = $user->fresh();
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);

    $celulas = [];
    for ($i = 1; $i <= 11; $i++) {
        $celulas[] = ['alvo' => "a{$i}", 'fonte' => $i % 2 ? 'protestos_resumo' : 'cadin_nacional'];
    }
    $celulas[] = ['alvo' => 'a1', 'fonte' => 'sintegra'];

    $cobertas = app(FranquiaCota::class)->alocar($user, $celulas);

    expect(collect($cobertas)->filter()->count())->toBe(11)
        ->and($cobertas['a11|protestos_resumo'])->toBeFalse()
        ->and($cobertas['a1|sintegra'])->toBeTrue();

    app(FranquiaCota::class)->reservar($user, 0, array_values(array_filter($celulas, fn ($c) => $cobertas[$c['alvo'].'|'.$c['fonte']])));
    $franquia = FranquiaConsumo::paraUsuario($user->id);

    expect($franquia['protesto_divida']['usado'])->toBe(10)
        ->and($franquia['protesto_divida']['limite'])->toBe(10)
        ->and($franquia['consultas']['usado'])->toBe(3);
});

test('o acordo personalizado acompanha a cesta do Comercial', function () {
    $this->seed(PlanoPersonalizadoSeeder::class);
    $user = usuarioNoPlano('free');
    AccountSubscription::where('user_id', $user->id)->update([
        'subscription_plan_id' => SubscriptionPlan::where('codigo', 'personalizado')->value('id'),
        'acordo_personalizado' => json_encode(['modo_consultas' => 'custo', 'custo_com_impostos' => true]),
    ]);

    expect(app(App\Services\Entitlements\EntitlementService::class)->protestoDividaInclusoMes($user->fresh()))->toBe(100);
});

test('o card anuncia a cota ordinária compartilhada e as combinações de partes', function () {
    $cols = MatrizPlanos::colunas(SubscriptionPlan::allActive());
    expect($cols['profissional']['resumo'])->toContain('35 consultas ordinárias/mês, incluindo certidões')
        ->and($cols['profissional']['resumo'])->toContain('2 combinações de partes com verificação semanal')
        ->and($cols['corporativo']['valores']['protesto_divida'])->toBe('0/mês');
});

test('🔴 o card do Gratuito não promete monitoramento ilimitado pela OAB só de alertas', function () {
    $free = MatrizPlanos::colunas(SubscriptionPlan::allActive())['free'];

    expect(implode(' | ', $free['resumo']))->not->toContain('ilimitado')
        ->and($free['resumo'])->toContain('Alertas de intimação da sua OAB · 1 OAB')
        // R$ 1,10 desde 2026-10-31 (era 4,90), e o Gratuito é o único sem cota de processos — por
        // isso a frase segue "Processo monitorado por", sem o "a mais" dos planos pagos.
        ->and($free['resumo'])->toContain('Processo monitorado por R$ 1,10/mês')
        ->and($free['valores']['oabs'])->toBe('Só alertas · 1 OAB');
});
