<?php

use App\Models\SubscriptionPlan;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * A escada comercial de 2026-09-14 (D2, D3, D6, D9, D13, D16, D17, D21), como tabela.
 *
 * 🔴 Um teste de TABELA e não seis testes soltos: a cascata é uma afirmação sobre a escada
 * inteira, e conferir tier por tier deixa passar exatamente o erro que a cascata pode causar —
 * dois degraus com o mesmo valor, ou o valor certo no tier errado.
 *
 * ⚠️ `codigo` não é o nome exibido, e três tiers estão deslocados um degrau:
 * `escritorio` = "Equipe" (R$ 799), `corporativo` = "Escritório" (R$ 1.200),
 * `enterprise` = "Corporativo" (R$ 3.000).
 *
 * ℹ️ A coluna `avulsa` é a escada real de preço por fonte do D21 (Task 1), não a cascata do D2: a
 * escada 1,00/0,80/0,60 que existia antes estava DORMENTE, sobreposta pelo piso de R$ 1,00. Em
 * `corporativo` e `enterprise` o valor é fallback inalcançável — os dois estão em
 * `advocacia.planos_ao_custo`, que vence.
 */
beforeEach(fn () => (new SubscriptionPlanSeeder)->run());

dataset('escada', [
    //                codigo, saldo, assentos, desconto, onr, avulsa, varredura, armazenamento_mb
    'free' => ['free', 0.0, 1, 0, 25, 1.00, 1.00, 250],
    'essencial' => ['essencial', 20.0, 2, 5, 25, 0.80, 1.00, 20 * 1024],
    'profissional' => ['profissional', 50.0, 5, 12, 15, 0.60, 0.80, 60 * 1024],
    'escritorio' => ['escritorio', 100.0, 12, 18, 10, 0.40, 0.60, 150 * 1024],
    'corporativo' => ['corporativo', 200.0, 25, 25, 5, 0.40, 0.40, 500 * 1024],
    'enterprise' => ['enterprise', 400.0, 9999, 25, 0, 0.40, 0.00, 1024 * 1024],
]);

test('a escada bate, tier por tier', function (
    string $codigo, float $saldo, int $assentos, int $desconto,
    int $onr, float $avulsa, float $varredura, int $armazenamento,
) {
    $plano = SubscriptionPlan::where('codigo', $codigo)->firstOrFail();

    expect((float) $plano->creditos_inclusos)->toBe($saldo)
        ->and((int) $plano->assentos_inclusos)->toBe($assentos)
        ->and((int) $plano->capability('desconto_pct'))->toBe($desconto)
        ->and((int) $plano->capability('margem_onr_pct'))->toBe($onr)
        ->and((float) $plano->capability('preco_avulsa_infosimples'))->toBe($avulsa)
        ->and((float) $plano->capability('preco_varredura_processo'))->toBe($varredura)
        ->and((int) $plano->capability('armazenamento_mb'))->toBe($armazenamento);
})->with('escada');

test('o Gratuito nao se mexe (D3)', function () {
    $free = SubscriptionPlan::where('codigo', 'free')->firstOrFail();

    expect($free->capability('bi'))->toBe('basico')
        ->and($free->capability('export'))->toBe([])
        ->and($free->capability('api_tokens'))->toBeFalse()
        ->and($free->capability('clearance_full'))->toBeFalse()
        ->and($free->capability('score_historico'))->toBeFalse()
        ->and((int) $free->capability('retencao_meses'))->toBe(6)
        ->and((int) $free->capability('frequencia_minima_dias'))->toBe(30)
        ->and($free->capability('agenda_ics'))->toBeFalse();
});

test('as vantagens desceram um degrau (D2)', function () {
    $essencial = SubscriptionPlan::where('codigo', 'essencial')->firstOrFail();
    $profissional = SubscriptionPlan::where('codigo', 'profissional')->firstOrFail();

    // Essencial herdou o Pro de antes: BI completo, XLSX, score, retenção ilimitada, diário.
    expect($essencial->capability('bi'))->toBe('completo')
        ->and($essencial->capability('export'))->toBe(['csv', 'excel'])
        ->and($essencial->capability('score_historico'))->toBeTrue()
        ->and($essencial->capability('retencao_meses'))->toBeNull()
        ->and((int) $essencial->capability('frequencia_minima_dias'))->toBe(1)
        ->and((int) $essencial->frequencia_padrao_dias)->toBe(1)
        ->and($essencial->capability('agenda_ics'))->toBeTrue()
        ->and($essencial->capability('clearance_full'))->toBeFalse();

    // Pro herdou o Equipe de antes: clearance completo e export por API.
    expect($profissional->capability('clearance_full'))->toBeTrue()
        ->and($profissional->capability('export'))->toBe(['csv', 'excel', 'api']);
});

test('so o topo declara franquia (D13, D16)', function () {
    $topo = SubscriptionPlan::where('codigo', 'enterprise')->firstOrFail();

    expect((int) $topo->capability('consultas_inclusas_mes'))->toBe(3000)
        ->and((int) $topo->capability('processos_monitorados_inclusos'))->toBe(100);

    foreach (['free', 'essencial', 'profissional', 'escritorio', 'corporativo'] as $codigo) {
        $plano = SubscriptionPlan::where('codigo', $codigo)->firstOrFail();

        expect($plano->capability('consultas_inclusas_mes'))->toBeNull()
            ->and($plano->capability('processos_monitorados_inclusos'))->toBeNull();
    }
});

test('o 0% de margem ONR fica exclusivo do topo (D6)', function () {
    // A cascata literal poria o 1.200 em 0% e o eixo colapsaria em dois tiers iguais — não existe
    // degrau abaixo de zero sem pagar o cartório do nosso bolso.
    $onr = SubscriptionPlan::orderBy('ordem')
        ->pluck('capabilities')
        ->map(fn ($caps) => (int) ($caps['margem_onr_pct'] ?? -1))
        ->all();

    expect($onr)->toBe([25, 25, 15, 10, 5, 0]);
});

test('fontes_inclusas desceu para o 1.200 e o topo nao a declara', function () {
    $mil200 = SubscriptionPlan::where('codigo', 'corporativo')->firstOrFail();
    $topo = SubscriptionPlan::where('codigo', 'enterprise')->firstOrFail();

    expect($mil200->capability('fontes_inclusas'))->toContain('participacao_societaria')
        ->and($mil200->capability('fontes_inclusas'))->toContain('cnd_federal')
        // 🔴 O topo não declara a capability: a gratuidade dele vem da CORTESIA, não de lista.
        // `fontesInclusas()` exige custo ZERO, e fonte InfoSimples custa mais — listá-las seria
        // código morto aparentando entregar a gratuidade.
        ->and($topo->capability('fontes_inclusas'))->toBeNull();
});

test('acessores devolvem a franquia e nulo quando ausente (nunca ilimitado)', function () {
    $ent = app(\App\Services\Entitlements\EntitlementService::class);

    $topo = usuarioNoPlano('enterprise');
    $mil200 = usuarioNoPlano('corporativo');

    expect($ent->consultasInclusasMes($topo))->toBe(3000)
        ->and($ent->processosMonitoradosInclusos($topo))->toBe(100)
        ->and($ent->consultasInclusasMes($mil200))->toBeNull()
        ->and($ent->processosMonitoradosInclusos($mil200))->toBeNull();
});
