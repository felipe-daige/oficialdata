<?php

use App\Models\SubscriptionPlan;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(SubscriptionPlanSeeder::class));

// Escada vigente (14/10/2026): Gratuito, Essencial R$ 49, Profissional R$ 109, Escritório R$ 297,
// Comercial (`corporativo`) R$ 899; o `enterprise` saiu de venda. Cota de consultas, não saldo:
// `creditos_inclusos` zerou na escada. Além dela: 3 investigativos, o Integrador e 4 da Ficha.
const ESCADA_PLANOS_SEEDER = ['free', 'essencial', 'profissional', 'escritorio', 'corporativo', 'enterprise'];

it('seeda a escada com preços e assentos, e os planos de fora dela', function () {
    expect(SubscriptionPlan::count())->toBe(14)
        ->and(SubscriptionPlan::whereNotIn('codigo', ESCADA_PLANOS_SEEDER)->orderBy('ordem')->pluck('codigo')->all())
        ->toBe(['investigacao_50', 'investigacao_100', 'investigacao_ilimitado', 'integrador',
            'ficha_entrada', 'ficha_corretor', 'ficha_imobiliaria', 'ficha_rede']);

    $essencial = SubscriptionPlan::where('codigo', 'essencial')->first();
    expect($essencial->preco_mensal_centavos)->toBe(4900);
    expect($essencial->preco_anual_centavos)->toBe(58800);
    expect($essencial->creditos_inclusos)->toBe(0.0);
    expect($essencial->faixa_slug)->toBe('base');
    expect($essencial->limite_cnpjs_monitorados)->toBeNull();
    expect($essencial->assentos_inclusos)->toBe(1);

    $profissional = SubscriptionPlan::where('codigo', 'profissional')->first();
    expect($profissional->preco_mensal_centavos)->toBe(10900);
    expect($profissional->faixa_slug)->toBe('x');
    expect($profissional->assentos_inclusos)->toBe(3);

    $escritorio = SubscriptionPlan::where('codigo', 'escritorio')->first();
    expect($escritorio->preco_mensal_centavos)->toBe(29700);
    expect($escritorio->faixa_slug)->toBe('y');
    expect($escritorio->assentos_inclusos)->toBe(5);

    $corporativo = SubscriptionPlan::where('codigo', 'corporativo')->first();
    // Cota diária (08/12/2026): o Comercial caiu de R$ 899 para R$ 599.
    expect($corporativo->preco_mensal_centavos)->toBe(59900);
    expect($corporativo->preco_anual_centavos)->toBe(718800);
    expect($corporativo->assentos_inclusos)->toBe(9999);
    expect($corporativo->is_active)->toBeTrue();

    // O `enterprise` saiu da venda: continua no banco para assinatura antiga, inativo.
    expect(SubscriptionPlan::where('codigo', 'enterprise')->first()->is_active)->toBeFalse();
});

it('a escada de preço, saldo e assentos é monotônica', function () {
    $planos = SubscriptionPlan::whereIn('codigo', ESCADA_PLANOS_SEEDER)->orderBy('ordem')->get();

    expect($planos->pluck('codigo')->all())->toBe(ESCADA_PLANOS_SEEDER);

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
        ->toBe(['csv', 'excel', 'api']);
});

it('clearance em lote é de TODOS os tiers, inclusive o Gratuito', function () {
    // Regra comercial de 2026-08-17: a chamada externa do lote é a mesma da busca avulsa e já é
    // paga por documento — gatear o lote só empurrava volume pro caminho unitário.
    SubscriptionPlan::all()->each(
        fn (SubscriptionPlan $p) => expect($p->capability('clearance_lote'))->toBeTrue("{$p->codigo} sem clearance_lote"),
    );
});

it('libera tokens de API do Profissional para cima', function () {
    // Capacidade do plano. Desde 16/10/2026 quem abre a API de verdade é a liberação manual da conta.
    $planos = SubscriptionPlan::whereIn('codigo', ESCADA_PLANOS_SEEDER)->orderBy('ordem')->get();

    expect($planos->firstWhere('codigo', 'free')->capability('api_tokens'))->toBeFalse()
        ->and($planos->firstWhere('codigo', 'essencial')->capability('api_tokens'))->toBeFalse();

    foreach ($planos->whereNotIn('codigo', ['free', 'essencial']) as $plano) {
        expect($plano->capability('api_tokens'))->toBeTrue("{$plano->codigo} sem api_tokens");
    }
});

it('reseeda de forma idempotente (updateOrCreate)', function () {
    $this->seed(SubscriptionPlanSeeder::class);
    expect(SubscriptionPlan::count())->toBe(14);
});
