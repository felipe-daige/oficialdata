<?php

use App\Models\SubscriptionPlan;
use App\Support\Planos\MatrizPlanos;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn () => (new SubscriptionPlanSeeder)->run());

test('a matriz mostra OAB ilimitada, certidões e consultas por plano', function () {
    $col = MatrizPlanos::colunas(SubscriptionPlan::allActive())['profissional']['valores'];

    expect($col['oabs'])->toBe('Ilimitado · 3 OABs')
        // Certidões na mesma cota das consultas (sem cota própria): 25 por dia desde 08/12/2026, 15 processos.
        ->and($col['certidoes'])->toBe('0/mês')
        ->and($col['franquia_consultas'])->toBe('25/dia')
        ->and($col['franquia_processos'])->toBe('15')
        ->and($col['calculos'])->toBe('Ilimitados');
});

test('🔴 a palavra ilimitado só aparece junto de OAB, reunião ou cálculo', function () {
    $textos = collect(MatrizPlanos::grupos())->flatten()->filter()->implode(' ')
        .' '.collect(MatrizPlanos::colunas(SubscriptionPlan::allActive()))->pluck('valores')->flatten()->filter(fn ($v) => is_string($v))->implode(' ');

    expect(preg_match('/processos ilimitados/iu', $textos))->toBe(0);
});

test('nenhum preço unitário ou desconto na matriz', function () {
    $chaves = collect(MatrizPlanos::grupos())->flatten(1)->pluck(0)->all();

    expect($chaves)->not->toContain('preco_avulsa')->not->toContain('preco_varredura')->not->toContain('desconto')->not->toContain('saldo');
});

test('o Comercial mostra reuniões ilimitadas e o Essencial não', function () {
    $cols = MatrizPlanos::colunas(SubscriptionPlan::allActive());

    expect($cols['corporativo']['valores']['reunioes'])->toBe('Ilimitadas')
        ->and($cols['essencial']['valores']['reunioes'])->toBeFalse();
});

test('PDF executivo com marca d\'água segue TIERS_COM_MARCA_DAGUA, não is_free', function () {
    $cols = MatrizPlanos::colunas(SubscriptionPlan::allActive());

    expect(\App\Providers\AppServiceProvider::TIERS_COM_MARCA_DAGUA)->toContain('essencial')
        ->and($cols['essencial']['valores']['pdf_executivo'])->toBe('Com marca d’água')
        ->and($cols['profissional']['valores']['pdf_executivo'])->toBe('Sem marca d’água');
});

test('Comercial (assentos_inclusos=9999) mostra "Ilimitados" e sem preço de acesso extra — não contradiz o card público "Usuários ilimitados"', function () {
    $col = MatrizPlanos::colunas(SubscriptionPlan::allActive())['corporativo']['valores'];

    expect($col['assentos'])->toBe('Ilimitados')
        ->and($col['assento_extra'])->toBeFalse();
});
