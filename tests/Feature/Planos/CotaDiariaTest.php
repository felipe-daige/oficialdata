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
