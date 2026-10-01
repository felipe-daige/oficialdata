<?php

use App\Models\SubscriptionPlan;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn () => (new SubscriptionPlanSeeder)->run());

/**
 * Margem no PIOR caso (cliente esgota todas as cotas) calculada das capabilities semeadas —
 * a spec (escada 2026-10 §3) exige 60–70% em todos e a maior no Pro.
 */
function margemPiorCasoEscada(SubscriptionPlan $p): float
{
    $c = $p->capabilities;
    $custo = ($c['consultas_inclusas_mes'] ?? 0) * 0.10
        + ($c['certidoes_inclusas_mes'] ?? 0) * 0.05
        + ($c['processos_monitorados_inclusos'] ?? 0) * 0.32
        + ($c['oabs_monitoradas'] ?? 0) * 0.32;
    $preco = $p->preco_mensal_centavos / 100;

    return ($preco - $preco * 0.15 - $custo) / $preco;
}

test('os quatro pagos ficam entre 60% e 70% de margem no pior caso', function () {
    foreach (['essencial', 'profissional', 'escritorio', 'corporativo'] as $codigo) {
        $m = margemPiorCasoEscada(SubscriptionPlan::where('codigo', $codigo)->firstOrFail());
        expect($m)->toBeGreaterThanOrEqual(0.60, $codigo)->toBeLessThanOrEqual(0.70, $codigo);
    }
});

test('o Pro tem a maior margem da escada', function () {
    $margens = collect(['essencial', 'profissional', 'escritorio', 'corporativo'])
        ->mapWithKeys(fn ($c) => [$c => margemPiorCasoEscada(SubscriptionPlan::where('codigo', $c)->firstOrFail())]);

    expect($margens->sortDesc()->keys()->first())->toBe('profissional');
});

test('preços e nomes da escada 2026-10', function () {
    $esperado = ['essencial' => ['Essencial', 4700], 'profissional' => ['Pro', 9900], 'escritorio' => ['Escritório', 24700], 'corporativo' => ['Comercial', 89900]];
    foreach ($esperado as $codigo => [$nome, $centavos]) {
        $p = SubscriptionPlan::where('codigo', $codigo)->firstOrFail();
        expect($p->nome)->toBe($nome)->and($p->preco_mensal_centavos)->toBe($centavos)->and((float) $p->creditos_inclusos)->toBe(0.0);
    }
});

test('o Corporativo antigo sai da vitrine mas o trial ainda o encontra', function () {
    expect(SubscriptionPlan::allActive()->pluck('codigo')->all())->not->toContain('enterprise')
        ->and(SubscriptionPlan::where('codigo', config('trial.plano_codigo'))->first())->not->toBeNull();
});

test('API só do Pro para cima', function () {
    expect(SubscriptionPlan::where('codigo', 'essencial')->first()->capabilities['api_tokens'])->toBeFalse()
        ->and(SubscriptionPlan::where('codigo', 'profissional')->first()->capabilities['api_tokens'])->toBeTrue();
});
