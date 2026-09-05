<?php

use App\Models\SubscriptionPlan;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(SubscriptionPlanSeeder::class));

it('seeda os 6 tiers com preços e saldo da escada comercial', function () {
    expect(SubscriptionPlan::count())->toBe(6);

    $essencial = SubscriptionPlan::where('codigo', 'essencial')->first();
    expect($essencial->preco_mensal_centavos)->toBe(9900);
    expect($essencial->preco_anual_centavos)->toBe(99000);
    expect($essencial->creditos_inclusos)->toBe(15.0);
    expect($essencial->faixa_slug)->toBe('base');
    expect($essencial->limite_cnpjs_monitorados)->toBeNull();
    expect($essencial->assentos_inclusos)->toBe(1);

    $profissional = SubscriptionPlan::where('codigo', 'profissional')->first();
    expect($profissional->preco_mensal_centavos)->toBe(29900);
    expect($profissional->faixa_slug)->toBe('x');
    expect($profissional->creditos_inclusos)->toBe(45.0);
    expect($profissional->assentos_inclusos)->toBe(2);

    $escritorio = SubscriptionPlan::where('codigo', 'escritorio')->first();
    expect($escritorio->preco_mensal_centavos)->toBe(79900);
    expect($escritorio->faixa_slug)->toBe('y');
    expect($escritorio->creditos_inclusos)->toBe(160.0);
    expect($escritorio->assentos_inclusos)->toBe(5);

    $corporativo = SubscriptionPlan::where('codigo', 'corporativo')->first();
    expect($corporativo->preco_mensal_centavos)->toBe(120000);
    expect($corporativo->preco_anual_centavos)->toBe(1200000);
    expect($corporativo->creditos_inclusos)->toBe(270.0);
    expect($corporativo->assentos_inclusos)->toBe(12);
    expect($corporativo->is_active)->toBeTrue();

    // O tier de topo (`enterprise`) deixou de ser "sob consulta" em 2026-08-17: tem preço e é assinável.
    $enterprise = SubscriptionPlan::where('codigo', 'enterprise')->first();
    expect($enterprise->preco_mensal_centavos)->toBe(300000);
    expect($enterprise->creditos_inclusos)->toBe(750.0);
    expect($enterprise->assentos_inclusos)->toBe(25);
    expect($enterprise->is_active)->toBeTrue();
});

it('a escada de preço, saldo e assentos é monotônica', function () {
    $planos = SubscriptionPlan::orderBy('ordem')->get();

    expect($planos->pluck('codigo')->all())
        ->toBe(['free', 'essencial', 'profissional', 'escritorio', 'corporativo', 'enterprise']);

    foreach ([['preco_mensal_centavos'], ['creditos_inclusos'], ['assentos_inclusos']] as [$coluna]) {
        $valores = $planos->pluck($coluna)->all();
        $ordenado = $valores;
        sort($ordenado);
        expect($valores)->toBe($ordenado, "{$coluna} fora de ordem na escada");
    }

    // Desconto do tier: nunca cai ao subir de plano, e nunca passa do teto do admin (50%).
    $descontos = $planos->map(fn ($p) => (float) $p->capability('desconto_pct', 0))->all();
    $ordenado = $descontos;
    sort($ordenado);
    expect($descontos)->toBe($ordenado);
    expect(max($descontos))->toBeLessThanOrEqual(50.0);
});

it('expõe capabilities como array tipado', function () {
    $free = SubscriptionPlan::where('codigo', 'free')->first();
    expect($free->capabilities['retencao_meses'])->toBe(6);
    expect($free->capabilities['pdf_executivo'])->toBeTrue();
    expect($free->capabilities['desconto_pct'])->toBe(0);

    foreach (['essencial', 'profissional', 'escritorio'] as $codigo) {
        expect(SubscriptionPlan::where('codigo', $codigo)->first()->capabilities['pdf_executivo'])->toBeTrue();
    }

    expect(SubscriptionPlan::where('codigo', 'profissional')->first()->capabilities['export'])
        ->toBe(['csv', 'excel']);
});

it('clearance em lote é de TODOS os tiers, inclusive o Gratuito', function () {
    // Regra comercial de 2026-08-17: a chamada externa do lote é a mesma da busca avulsa e já é
    // paga por documento — gatear o lote só empurrava volume pro caminho unitário.
    SubscriptionPlan::all()->each(
        fn (SubscriptionPlan $p) => expect($p->capability('clearance_lote'))->toBeTrue("{$p->codigo} sem clearance_lote"),
    );
});

it('libera tokens de API somente do Essencial para cima', function () {
    $planos = SubscriptionPlan::orderBy('ordem')->get();

    expect($planos->firstWhere('codigo', 'free')->capability('api_tokens'))->toBeFalse();

    foreach ($planos->where('codigo', '!=', 'free') as $plano) {
        expect($plano->capability('api_tokens'))->toBeTrue("{$plano->codigo} sem api_tokens");
    }
});

it('reseeda de forma idempotente (updateOrCreate)', function () {
    $this->seed(SubscriptionPlanSeeder::class);
    expect(SubscriptionPlan::count())->toBe(6);
});
