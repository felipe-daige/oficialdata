<?php

use App\Models\SubscriptionPlan;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * A escada comercial de 2026-10 (task-1 de `planos-no-ar`), como tabela — sucede a escada de
 * 2026-09-14 (D2, D3, D6, D9, D13, D16, D17, D21) que este arquivo testava antes.
 *
 * 🔴 Um teste de TABELA e não seis testes soltos: a cascata é uma afirmação sobre a escada
 * inteira, e conferir tier por tier deixa passar exatamente o erro que a cascata pode causar —
 * dois degraus com o mesmo valor, ou o valor certo no tier errado.
 *
 * ⚠️ `codigo` não é o nome exibido. Nesta escada só dois tiers ainda divergem por nome:
 * `corporativo` exibe **Comercial** (R$ 899) e `enterprise` (fora da vitrine, plano do trial)
 * exibe **Corporativo** (R$ 3.000) — `essencial`, `profissional` e `escritorio` agora exibem o
 * nome igual ao `codigo` (Essencial/Pro/Escritório).
 *
 * ℹ️ A coluna `avulsa`/`varredura` (preço fixo por fonte e por verificação, D21/2026-08-22) não
 * mudou nesta task — só `creditos_inclusos`, as 4 cotas novas, `api_tokens` e `reunioes` mudaram
 * (ver `global-constraints.md` da task).
 *
 * 🔴 `corporativo` deixou de chegar no ao-custo puro de `advocacia.planos_ao_custo`: a capability
 * nova `margem_avulsa` (custo + 5% para ele, custo + valor fixo nos outros três pagos) intercepta
 * ANTES em `CatalogoFontesAvulsas::regraComercial()`, e é quem vence agora — `enterprise` é o
 * único tier que ainda cai no `advocacia.planos_ao_custo` (fora da vitrine, plano do trial).
 */
beforeEach(fn () => (new SubscriptionPlanSeeder)->run());

dataset('escada', [
    //                codigo, saldo, assentos, desconto, onr, avulsa, varredura, armazenamento_mb
    'free' => ['free', 0.0, 1, 0, 25, 1.00, 1.00, 250],
    'essencial' => ['essencial', 0.0, 1, 5, 25, 0.80, 1.00, 5120],
    'profissional' => ['profissional', 0.0, 3, 12, 15, 0.60, 0.80, 15360],
    'escritorio' => ['escritorio', 0.0, 5, 18, 10, 0.40, 0.60, 51200],
    'corporativo' => ['corporativo', 0.0, 9999, 25, 5, 0.40, 0.40, 204800],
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

test('cotas mensais aparecem nos quatro pagos, não só no topo (escada 2026-10)', function () {
    // Até a escada de 2026-09-14 só o `enterprise` (topo) declarava franquia; a escada 2026-10
    // estende `consultas_inclusas_mes`/`processos_monitorados_inclusos` aos quatro planos pagos —
    // é a cota que substitui o saldo incluso. Só o `free` continua sem franquia nenhuma.
    $topo = SubscriptionPlan::where('codigo', 'enterprise')->firstOrFail();
    expect((int) $topo->capability('consultas_inclusas_mes'))->toBe(3000)
        ->and((int) $topo->capability('processos_monitorados_inclusos'))->toBe(100);

    $esperado = [
        // Cotas vigentes (`planos.escada`): consultas 15 · 35 · 100 · 320 (2026-10-14, eram
        // 10/20/60/200) e processos acompanhados 5 · 15 · 40 · 100 (2026-10-31, quando a cota de
        // processos passou a existir de fato — antes `EscadaPlanos` a zerava).
        'essencial' => [15, 5],
        'profissional' => [35, 15],
        'escritorio' => [100, 40],
        'corporativo' => [320, 100],
    ];
    foreach ($esperado as $codigo => [$consultas, $processos]) {
        $plano = SubscriptionPlan::where('codigo', $codigo)->firstOrFail();

        expect((int) $plano->capability('consultas_inclusas_mes'))->toBe($consultas, $codigo)
            ->and((int) $plano->capability('processos_monitorados_inclusos'))->toBe($processos, $codigo);
    }

    $free = SubscriptionPlan::where('codigo', 'free')->firstOrFail();
    expect($free->capability('consultas_inclusas_mes'))->toBeNull()
        ->and($free->capability('processos_monitorados_inclusos'))->toBeNull();
});

test('o 0% de margem ONR fica exclusivo do topo (D6)', function () {
    // A cascata literal poria o 1.200 em 0% e o eixo colapsaria em dois tiers iguais — não existe
    // degrau abaixo de zero sem pagar o cartório do nosso bolso.
    // Só a escada JURÍDICA: os investigativos (2026-10-14) herdam a margem do Gratuito.
    $onr = SubscriptionPlan::orderBy('ordem')
        ->pluck('capabilities')
        ->filter(fn ($caps) => ($caps['categoria'] ?? 'juridico') === 'juridico')
        ->map(fn ($caps) => (int) ($caps['margem_onr_pct'] ?? -1))
        ->values()
        ->all();

    expect($onr)->toBe([25, 25, 15, 10, 5, 0]);
});

test('a escada de ordinárias zera fontes_inclusas e a lista antiga mora no legado dos acordos', function () {
    $mil200 = SubscriptionPlan::where('codigo', 'corporativo')->firstOrFail();
    $topo = SubscriptionPlan::where('codigo', 'enterprise')->firstOrFail();

    // Desde a escada de 09-12/10/2026 a gratuidade do plano é a cota de ordinárias, não lista de
    // fontes (`EscadaPlanos::capabilities`); a lista antiga só vale para acordo legado.
    expect($mil200->capability('fontes_inclusas'))->toBe([])
        ->and(config('planos.legado_acordos.fontes_inclusas'))->toContain('participacao_societaria', 'cnd_federal')
        // 🔴 O topo não declara a capability: a gratuidade dele vem da CORTESIA, não de lista.
        // `fontesInclusas()` exige custo ZERO, e fonte InfoSimples custa mais — listá-las seria
        // código morto aparentando entregar a gratuidade.
        ->and($topo->capability('fontes_inclusas'))->toBeNull();
});

test('acessores devolvem a franquia por tier, nulo só no Gratuito (escada 2026-10)', function () {
    // Pré-escada-2026-10, só o `enterprise` (topo) declarava franquia e `corporativo` caía no
    // `null` daqui. A escada 2026-10 estendeu a cota aos quatro pagos (ver teste acima) — o
    // acessor passa a devolver o número do `corporativo` também, e só o `free` (sem a capability)
    // continua em `null`.
    $ent = app(\App\Services\Entitlements\EntitlementService::class);

    $topo = usuarioNoPlano('enterprise');
    $mil200 = usuarioNoPlano('corporativo');
    $free = usuarioNoPlano('free');

    expect($ent->consultasInclusasMes($topo))->toBe(3000)
        ->and($ent->processosMonitoradosInclusos($topo))->toBe(100)
        ->and($ent->consultasInclusasMes($mil200))->toBe(320)
        // 100, não 150: a cota de processos passou a sair de `planos.escada.*.processos` em
        // 2026-10-31, e o 150 do seeder era número morto — `EscadaPlanos` zerava a capability.
        ->and($ent->processosMonitoradosInclusos($mil200))->toBe(100)
        ->and($ent->consultasInclusasMes($free))->toBeNull()
        ->and($ent->processosMonitoradosInclusos($free))->toBeNull();
});
