<?php

use App\Models\Account;
use App\Services\Advocacia\CatalogoFontesAvulsas;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);
    config()->set('advocacia.custo_provedor.sintegra', 0.24);
});

/**
 * Plano com margem avulsa e SEM cota diária: desde 08/12/2026 a escada vende cota por dia e ignora a
 * margem na consulta (`CatalogoFontesAvulsas::excedentePara`). A margem segue valendo para plano que
 * não tem cota diária, e é esse plano que estes testes montam.
 */
function planoComMargemAvulsa(array $margem): \App\Models\User
{
    $user = usuarioNoPlano('essencial');
    $plano = $user->subscription->plan;
    $caps = array_diff_key((array) $plano->capabilities, array_flip(['consultas_inclusas_dia', 'cartorio_inclusos_dia', 'excedente_cota']));
    $plano->update(['capabilities' => array_merge($caps, ['margem_avulsa' => $margem])]);
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'C']);

    return $user->fresh();
}

test('margem fixa soma ao custo', function () {
    $user = planoComMargemAvulsa(['tipo' => 'fixo', 'valor' => 0.30]);

    expect(app(CatalogoFontesAvulsas::class)->precoDe('sintegra', [], $user->id))->toBe(0.54);
});

test('margem percentual multiplica o custo', function () {
    $user = planoComMargemAvulsa(['tipo' => 'pct', 'valor' => 5]);

    expect(app(CatalogoFontesAvulsas::class)->precoDe('sintegra', [], $user->id))->toBe(0.25);
});

test('🔴 fonte sensível mantém o piso de R$ 1,00 na margem fixa', function () {
    $sensivel = array_key_first((array) config('advocacia.fontes_sensiveis'));
    $user = planoComMargemAvulsa(['tipo' => 'fixo', 'valor' => 0.30]);

    expect(app(CatalogoFontesAvulsas::class)->precoDe($sensivel, [], $user->id))->toBeGreaterThanOrEqual(1.0);
});

test('sem margem_avulsa o preço segue a regra antiga', function () {
    $user = usuarioNoPlano('essencial');
    $antes = app(CatalogoFontesAvulsas::class)->precoDe('sintegra', [], $user->id);

    expect($antes)->toBeGreaterThan(0.54 - 0.001); // tabela/escada vigente, nunca a margem nova
});

test('repasse de cartório não recebe a margem avulsa', function () {
    $user = planoComMargemAvulsa(['tipo' => 'fixo', 'valor' => 0.30]);
    $semMargem = usuarioNoPlano('essencial');

    expect(app(CatalogoFontesAvulsas::class)->precoDe('registradores_matricula', [], $user->id))
        ->toBe(app(CatalogoFontesAvulsas::class)->precoDe('registradores_matricula', [], $semMargem->id));
});

test('🔴 o preço cobrado (precificar) é o mesmo da vitrine (precoDe) com margem avulsa', function () {
    $user = planoComMargemAvulsa(['tipo' => 'fixo', 'valor' => 0.30]);
    $catalogo = app(CatalogoFontesAvulsas::class);

    expect($catalogo->precificar(['sintegra'], $user->id)['precos']['sintegra'])
        ->toBe($catalogo->precoDe('sintegra', [], $user->id))
        ->toBe(0.54);
});

test('custo desconhecido cai na regra antiga, nunca em zero', function () {
    config()->set('advocacia.custo_provedor.sintegra', null);
    $user = planoComMargemAvulsa(['tipo' => 'fixo', 'valor' => 0.30]);
    $semMargem = usuarioNoPlano('essencial');

    if (\App\Support\Consultas\CustoFonte::de('sintegra') !== null) {
        $this->markTestSkipped('sintegra tem custo por outra tabela neste ambiente');
    }

    $preco = app(CatalogoFontesAvulsas::class)->precoDe('sintegra', [], $user->id);

    expect($preco)->toBeGreaterThan(0.0)
        ->toBe(app(CatalogoFontesAvulsas::class)->precoDe('sintegra', [], $semMargem->id));
});

test('id de comprador sem linha não quebra a precificação', function () {
    $preco = app(CatalogoFontesAvulsas::class)->precoDe('sintegra', [], 999999);

    expect($preco)->toBeGreaterThan(0.0);
});

test('🔴 trial legado não compra a custo + %: a margem avulsa lê o plano CONTRATADO', function () {
    // Trial concedido antes de 30/09/2026 (sem origem manual) conserva as condições dele: o plano que
    // ele empresta não lhe dá a margem da assinatura. O cadastro não concede mais trial nem saldo.
    (new \Database\Seeders\SubscriptionPlanSeeder)->run();
    $sensivel = array_key_first((array) config('advocacia.fontes_sensiveis'));
    $user = \App\Models\User::factory()->create(['credits' => 0]);
    $user->forceFill(['trial_used' => true, 'trial_source' => 'cadastro', 'trial_started_at' => now()->subDay(),
        'trial_expires_at' => now()->addDays(30)])->save();
    $user = $user->fresh();
    expect($user->hasActiveTrial())->toBeTrue()
        ->and(\App\Support\TrialOferta::ehManual($user->trial_source))->toBeFalse();
    $novo = fn () => new CatalogoFontesAvulsas(app(\App\Services\Consultas\FonteRegistry::class));
    $antesComum = $novo()->precoDe('sintegra', [], $user->id);
    $antesSensivel = $novo()->precoDe($sensivel, [], $user->id);

    $planoTrial = \App\Models\SubscriptionPlan::where('codigo', config('trial.plano_codigo', 'enterprise'))->firstOrFail();
    $planoTrial->update(['capabilities' => array_merge((array) $planoTrial->capabilities, ['margem_avulsa' => ['tipo' => 'pct', 'valor' => 5]])]);

    expect($novo()->precoDe('sintegra', [], $user->id))->toBe($antesComum)->not->toBe(0.25)
        ->and($novo()->precoDe($sensivel, [], $user->id))->toBe($antesSensivel)->toBeGreaterThanOrEqual(1.0);
});

test('trial manual segue o Comercial fora da cota, com o piso de R$ 1 de quem não assina', function () {
    // Decisão de 13/10/2026: 7 dias do Comercial, 80% sobre a tabela e piso (o de R$ 1,00 vem de 10/09).
    (new \Database\Seeders\SubscriptionPlanSeeder)->run();
    $user = \App\Models\User::factory()->create(['credits' => 0]);
    $user->forceFill(['trial_used' => true, 'trial_source' => 'trial_empresarial_admin', 'trial_started_at' => now()->subHour(),
        'trial_expires_at' => now()->addDays(7)])->save();
    $catalogo = app(CatalogoFontesAvulsas::class);

    expect(app(\App\Services\Entitlements\EntitlementService::class)->planFor($user->fresh())->codigo)->toBe('corporativo')
        ->and($catalogo->precoDe('sintegra', [], $user->id))
        ->toBe(max(1.0, $catalogo->precoDe('sintegra', [], usuarioNoPlano('corporativo')->id)));
});

test('margemAvulsa() só aceita forma válida', function () {
    $svc = app(\App\Services\Entitlements\EntitlementService::class);

    $user = planoComMargemAvulsa(['tipo' => 'x', 'valor' => 5]);
    expect($svc->margemAvulsa($user))->toBeNull();

    $user = planoComMargemAvulsa(['tipo' => 'pct', 'valor' => -1]);
    expect($svc->margemAvulsa($user))->toBeNull();

    $user = planoComMargemAvulsa(['tipo' => 'fixo', 'valor' => 'abc']);
    expect($svc->margemAvulsa($user))->toBeNull();

    $user = planoComMargemAvulsa(['tipo' => 'fixo', 'valor' => '0.20']);
    expect($svc->margemAvulsa($user))->toBe(['tipo' => 'fixo', 'valor' => 0.2]);
});

test('margem malformada no plano não altera o preço', function () {
    $semMargem = planoComMargemAvulsa([]);
    $antes = (new CatalogoFontesAvulsas(app(\App\Services\Consultas\FonteRegistry::class)))->precoDe('sintegra', [], $semMargem->id);
    $user = planoComMargemAvulsa(['tipo' => 'x', 'valor' => 5]);

    expect((new CatalogoFontesAvulsas(app(\App\Services\Consultas\FonteRegistry::class)))->precoDe('sintegra', [], $user->id))->toBe($antes);
});

test('margem percentual nunca vende abaixo do custo com custo de 4 casas', function () {
    config()->set('advocacia.custo_provedor.sintegra', 0.2449);
    $user = planoComMargemAvulsa(['tipo' => 'pct', 'valor' => 5]);

    $preco = app(CatalogoFontesAvulsas::class)->precoDe('sintegra', [], $user->id);

    expect($preco)->toBe(0.26)->toBeGreaterThanOrEqual(0.2449);
});

test('🔴 fonte de tabela R$ 0 para todo mundo (cadastro) não ganha a margem', function () {
    // `cadastro` vem da minhareceita (provedor que não cobra): custo 0 e tabela 0. A margem fixa
    // de R$ 0,30 viraria a única fonte grátis do catálogo em fonte paga só para quem assina.
    config()->set('advocacia.precos.cadastro', 0.0);
    $user = planoComMargemAvulsa(['tipo' => 'fixo', 'valor' => 0.30]);

    expect(app(CatalogoFontesAvulsas::class)->precoDe('cadastro', [], $user->id))->toBe(0.0);
});

test('🔴 fonte de tabela R$ 0 para todo mundo não ganha o piso da margem percentual', function () {
    config()->set('advocacia.precos.cadastro', 0.0);
    $user = planoComMargemAvulsa(['tipo' => 'pct', 'valor' => 5]);

    expect(app(CatalogoFontesAvulsas::class)->precoDe('cadastro', [], $user->id))->toBe(0.0);
});

test('margem percentual tem piso de R$ 0,10 acima da cota', function () {
    // Robô nosso (custo 0) com tabela paga: 0 × 1,05 = 0 venderia de graça fora da cota.
    config()->set('advocacia.custo_provedor.sintegra', 0.0);
    config()->set('advocacia.precos.sintegra', 1.00);
    $user = planoComMargemAvulsa(['tipo' => 'pct', 'valor' => 5]);

    expect(app(CatalogoFontesAvulsas::class)->precoDe('sintegra', [], $user->id))->toBe(0.10);
});

test('desconto percentual sai do preço do Gratuito, com piso no custo', function () {
    // `sintegra` custa R$ 0,24 e o Gratuito paga o preço da categoria (regra do Felipe, 2026-10-05/06).
    $catalogo = fn () => new CatalogoFontesAvulsas(app(\App\Services\Consultas\FonteRegistry::class));
    $base = $catalogo()->precoGratuitoDe('sintegra');

    $user = planoComMargemAvulsa(['tipo' => 'desconto', 'valor' => 20]);
    expect($catalogo()->precoDe('sintegra', [], $user->id))->toBe(round($base * 0.8, 2))
        ->and($catalogo()->precificar(['sintegra'], $user->id)['total'])->toBe(round($base * 0.8, 2));

    // Desconto total ainda respeita o piso de margem: custo R$ 0,24 + 20% = R$ 0,29.
    $user = planoComMargemAvulsa(['tipo' => 'desconto', 'valor' => 100]);
    expect($catalogo()->precoDe('sintegra', [], $user->id))->toBe(0.29);
});

test('desconto acima de 100% é forma inválida', function () {
    $svc = app(\App\Services\Entitlements\EntitlementService::class);

    expect($svc->margemAvulsa(planoComMargemAvulsa(['tipo' => 'desconto', 'valor' => 101])))->toBeNull()
        ->and($svc->margemAvulsa(planoComMargemAvulsa(['tipo' => 'desconto', 'valor' => 35])))
        ->toBe(['tipo' => 'desconto', 'valor' => 35.0]);
});
