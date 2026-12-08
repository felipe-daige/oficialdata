<?php

use App\Models\SubscriptionPlan;
use Database\Seeders\SubscriptionPlanSeeder;

/*
 * Planos com cota DIÁRIA de consultas (Felipe, 08/12/2026).
 * Spec: docs/superpowers/specs/2026-12-08-planos-cota-diaria-design.md
 *
 * Atrás da flag `planos.cota_diaria.ativa`: desligada, a escada mensal de 14/10/2026 segue intacta.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function capsDoPlano(string $codigo): array
{
    return (array) SubscriptionPlan::where('codigo', $codigo)->first()->capabilities;
}

test('com a flag, o seeder grava a cota diária, o cartório diário e o excedente de cada plano', function (string $codigo, int $consultas, int $cartorio) {
    config(['planos.cota_diaria.ativa' => true]);
    (new SubscriptionPlanSeeder)->run();
    $caps = capsDoPlano($codigo);

    expect($caps['consultas_inclusas_dia'] ?? null)->toBe($consultas)
        ->and($caps['cartorio_inclusos_dia'] ?? null)->toBe($cartorio)
        ->and((float) ($caps['excedente_cota'] ?? 0))->toBe(0.5)
        // A margem segue gravada para relatórios e Ficha; a consulta a ignora (CotaDiariaPrecoTest).
        ->and($caps)->toHaveKey('margem_avulsa')
        ->and($caps['desconto_relatorios_pct'] ?? null)->toBeInt();
})->with([
    ['essencial', 10, 0],
    ['profissional', 25, 0],
    ['escritorio', 75, 3],
    ['corporativo', 175, 8],
]);

test('com a flag, o Comercial custa R$ 599 por mês', function () {
    config(['planos.cota_diaria.ativa' => true]);
    (new SubscriptionPlanSeeder)->run();
    $plano = SubscriptionPlan::where('codigo', 'corporativo')->first();

    expect($plano->preco_mensal_centavos)->toBe(59900)
        ->and($plano->preco_anual_centavos)->toBe(718800);
});

test('sem a flag, nada da cota diária existe e o Comercial segue a R$ 899', function () {
    config(['planos.cota_diaria.ativa' => false]);
    (new SubscriptionPlanSeeder)->run();
    $caps = capsDoPlano('corporativo');

    expect($caps)->not->toHaveKey('consultas_inclusas_dia')
        ->and($caps)->not->toHaveKey('cartorio_inclusos_dia')
        ->and($caps)->not->toHaveKey('excedente_cota')
        ->and($caps)->toHaveKey('margem_avulsa')
        ->and(SubscriptionPlan::where('codigo', 'corporativo')->value('preco_mensal_centavos'))->toBe(89900);
});

test('oferta de topo (Empresarial) não ganha cota diária nem com a flag', function () {
    config(['planos.cota_diaria.ativa' => true]);
    $caps = \App\Support\Planos\EscadaPlanos::capabilities(config('ofertas.empresarial'));

    expect($caps)->not->toHaveKey('consultas_inclusas_dia');
});

/** Dono no plano, com Account (o ledger da cota é por conta), seeder já com a flag decidida. */
function contaCotaDiaria(string $codigo): \App\Models\User
{
    $user = usuarioNoPlano($codigo);
    \App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);

    return $user->fresh();
}

function gastarCota(\App\Models\User $user, int $n, string $eixo = 'consultas', $quando = null): void
{
    $conta = $user->accountOwner()->ownedAccount;
    for ($i = 0; $i < $n; $i++) {
        \App\Models\FranquiaConsumoRegistro::create([
            'account_id' => $conta->id, 'eixo' => $eixo, 'unidades' => 1,
            'fonte_chave' => 'tjsp_esaj_primeiro_grau', 'alvo_chave' => 'alvo-'.$i,
            'created_at' => $quando ?? now(),
        ]);
    }
}

test('a cota de consultas é do DIA de São Paulo: 10 hoje esgotam o Essencial, 10 ontem às 23:59 não contam', function () {
    config(['planos.cota_diaria.ativa' => true]);
    $hoje = contaCotaDiaria('essencial');
    $ontem = contaCotaDiaria('essencial');
    $cota = app(\App\Services\Consultas\FranquiaCota::class);

    gastarCota($hoje, 10);
    // 23:59 de ontem em São Paulo = 02:59 UTC de hoje: dentro do "hoje" em UTC, fora do dia de SP.
    gastarCota($ontem, 10, 'consultas', now('America/Sao_Paulo')->startOfDay()->subMinute()->utc());

    expect($cota->limite($hoje, 'consultas'))->toBe(10)
        ->and($cota->restante($hoje, 'consultas'))->toBe(0)
        ->and($cota->restante($ontem, 'consultas'))->toBe(10);
});

test('Escritório e Comercial têm cota diária de cartório; Essencial e Profissional não', function (string $codigo, int $cartorio) {
    config(['planos.cota_diaria.ativa' => true]);
    $user = contaCotaDiaria($codigo);
    $caps = \App\Support\Planos\EscadaPlanos::caps($user);
    $eixo = \App\Support\Consultas\EixoFranquia::de('registradores_matricula', true, false, \App\Support\Planos\EscadaPlanos::cartorioNaCota($caps));

    if ($cartorio === 0) {
        expect($eixo)->toBeNull();

        return;
    }
    expect($eixo)->toBe(\App\Support\Consultas\EixoFranquia::CARTORIO)
        ->and(app(\App\Services\Consultas\FranquiaCota::class)->restante($user, 'cartorio'))->toBe($cartorio)
        // A cadeia dominial não entra na cota de cartório.
        ->and(\App\Support\Consultas\EixoFranquia::de('registradores_cadeia_dominial', true, false, true))->toBeNull();
})->with([['essencial', 0], ['profissional', 0], ['escritorio', 3], ['corporativo', 8]]);

test('o trial manual do Comercial ganha a cota diária do Comercial', function () {
    config(['planos.cota_diaria.ativa' => true]);
    $user = contaCotaDiaria('free');
    $user->forceFill(['trial_used' => true, 'trial_started_at' => now(), 'trial_expires_at' => now()->addDays(7), 'trial_source' => 'trial_empresarial_admin'])->save();

    expect(app(\App\Services\Consultas\FranquiaCota::class)->limite($user->fresh(), 'consultas'))->toBe(175);
});

test('acordo do Parceiro segue na cota MENSAL mesmo com a flag', function () {
    config(['planos.cota_diaria.ativa' => true]);
    $user = contaCotaDiaria('free');
    (new \Database\Seeders\PlanoPersonalizadoSeeder)->run();
    $user->subscription()->update([
        'subscription_plan_id' => SubscriptionPlan::where('codigo', 'personalizado')->value('id'),
        'acordo_personalizado' => json_encode(\App\Support\Consultas\AcordoComercial::condicoesDaOferta('parceiro_brasil_salomao')),
    ]);
    $user = $user->fresh();
    gastarCota($user, 5, 'consultas', now()->subDays(2));

    expect(app(\App\Services\Consultas\FranquiaCota::class)->limite($user, 'consultas'))->toBe(480)
        ->and(app(\App\Services\Consultas\FranquiaCota::class)->restante($user, 'consultas'))->toBe(475);
});

test('sem a flag a cota do Essencial segue mensal (15)', function () {
    config(['planos.cota_diaria.ativa' => false]);
    $user = contaCotaDiaria('essencial');
    gastarCota($user, 3, 'consultas', now()->subDays(2));

    expect(app(\App\Services\Consultas\FranquiaCota::class)->limite($user, 'consultas'))->toBe(15)
        ->and(app(\App\Services\Consultas\FranquiaCota::class)->restante($user, 'consultas'))->toBe(12);
});

test('cálculos de mês (economia do plano e valor da unidade) usam a cota do dia × 30', function () {
    config(['planos.cota_diaria.ativa' => true]);
    (new SubscriptionPlanSeeder)->run();
    $user = contaCotaDiaria('corporativo');

    expect(\App\Support\Planos\EscadaPlanos::cotaMensalEquivalente(capsDoPlano('corporativo')))->toBe(175 * 30)
        ->and(round(\App\Support\Consultas\OrcamentoCustoConsulta::valorDaUnidade($user), 4))->toBe(round(599 / (175 * 30), 4));

    // 200 consultas da cota num mês cabem na cota diária do Essencial (10 × 30): custo zero no plano.
    \App\Models\ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 200,
        'creditos_cobrados' => 0, 'fontes_selecionadas' => ['certidao_tjto_civel_1g'], 'tab_id' => 't']);
    $planos = collect(app(\App\Services\Planos\ComparativoEconomia::class)->paraUsuario($user)['planos'])->keyBy('codigo');

    expect((float) $planos['essencial']['consultas'])->toBe(0.0);
});
