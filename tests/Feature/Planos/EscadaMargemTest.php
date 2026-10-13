<?php

use App\Models\SubscriptionPlan;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn () => (new SubscriptionPlanSeeder)->run());

/**
 * Margem no PIOR caso (cliente esgota todas as cotas) calculada das capabilities semeadas —
 * A escada vigente exige margem acima de 70% no mensal e no anual.
 */
function margemPiorCasoEscada(SubscriptionPlan $p, string $ciclo = 'mensal'): float
{
    $c = $p->capabilities;
    $custo = ($c['consultas_inclusas_mes'] ?? 0) * 0.10
        + ($c['certidoes_inclusas_mes'] ?? 0) * 0.05
        + ($c['processos_monitorados_inclusos'] ?? 0) * 0.32
        + ($c['oabs_monitoradas'] ?? 0) * 0.32
        // Cesta "Protesto e dívida ativa" (2026-10-08): pior caso = a fonte mais cara da cesta.
        + ($c['protesto_divida_inclusas_mes'] ?? 0) * max(array_map(
            fn ($chave) => (float) \App\Support\Consultas\CustoFonte::de($chave),
            (array) config('advocacia.cesta_protesto_divida'),
        ));
    $preco = ($ciclo === 'anual' ? $p->preco_anual_centavos / 12 : $p->preco_mensal_centavos) / 100;

    return ($preco - $preco * 0.15 - $custo) / $preco;
}

test('os quatro pagos ficam acima de 70% de margem no pior caso em ambos os ciclos', function () {
    foreach (['essencial', 'profissional', 'escritorio', 'corporativo'] as $codigo) {
        $plano = SubscriptionPlan::where('codigo', $codigo)->firstOrFail();
        expect(margemPiorCasoEscada($plano))->toBeGreaterThan(0.70, $codigo.' mensal')
            ->and(margemPiorCasoEscada($plano, 'anual'))->toBeGreaterThan(0.70, $codigo.' anual');
    }
});

test('preços e nomes da escada 2026-10', function () {
    $esperado = ['essencial' => ['Essencial', 4900, 58800], 'profissional' => ['Profissional', 10900, 130800], 'escritorio' => ['Escritório', 29700, 356400], 'corporativo' => ['Comercial', 89900, 1078800]];
    foreach ($esperado as $codigo => [$nome, $mensal, $anual]) {
        $p = SubscriptionPlan::where('codigo', $codigo)->firstOrFail();
        expect($p->nome)->toBe($nome)->and($p->preco_mensal_centavos)->toBe($mensal)
            ->and($p->preco_anual_centavos)->toBe($anual)->and((float) $p->creditos_inclusos)->toBe(0.0);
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
