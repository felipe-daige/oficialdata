<?php

use App\Models\SubscriptionPlan;
use App\Support\Planos\MatrizPlanos;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

test('colunas carregam a categoria e se separam', function () {
    (new SubscriptionPlanSeeder)->run();
    $colunas = MatrizPlanos::colunas(SubscriptionPlan::allActive());

    expect($colunas['essencial']['categoria'])->toBe('juridico')
        ->and($colunas['investigacao_50']['categoria'])->toBe('investigativo')
        ->and(array_keys(MatrizPlanos::daCategoria($colunas, 'investigativo')))->toBe(['investigacao_50', 'investigacao_100', 'investigacao_ilimitado'])
        ->and(MatrizPlanos::categorias($colunas))->toBe(['juridico' => 'Jurídico', 'investigativo' => 'Investigativo']);

    $soJuridico = MatrizPlanos::daCategoria($colunas, 'juridico');
    expect(MatrizPlanos::categorias($soJuridico))->toBe(['juridico' => 'Jurídico']);
});

test('a cota do card diz que as consultas são gratuitas, inclusive no ilimitado', function () {
    (new SubscriptionPlanSeeder)->run();
    $c = MatrizPlanos::colunas(SubscriptionPlan::allActive());

    expect(MatrizPlanos::cotaCard($c['essencial']))->toBe(['numero' => '15', 'por' => '/mês', 'rotulo' => 'consultas gratuitas', 'nota' => 'inclusas na mensalidade, sem custo por consulta', 'data' => '15'])
        ->and(MatrizPlanos::cotaCard($c['investigacao_50']))->toBe(['numero' => '50', 'por' => '/mês', 'rotulo' => 'localizações gratuitas', 'nota' => 'e 3 consultas de crédito por mês', 'data' => '50'])
        ->and(MatrizPlanos::cotaCard($c['investigacao_ilimitado']))->toBe(['numero' => 'Ilimitadas', 'por' => '', 'rotulo' => 'localizações gratuitas', 'nota' => 'uso justo de 50 por dia · 10 consultas de crédito por mês', 'data' => 'ilimitada'])
        ->and(MatrizPlanos::cotaCard($c['free']))->toBeNull();
});

test('itens do card investigativo', function () {
    (new SubscriptionPlanSeeder)->run();
    $c = MatrizPlanos::colunas(SubscriptionPlan::allActive());
    $frases = collect(MatrizPlanos::itensCard($c['investigacao_100']))
        ->map(fn ($i) => implode('', MatrizPlanos::fraseItem($i[0], (string) $i[1])))->all();

    expect($frases)->toBe([
        '30% de desconto em extras e relatórios',
        'Empresas em que a pessoa é sócia, grátis',
        'Ferramenta de investigação, do CPF às empresas e bens',
        '2 usuários',
    ]);
});

test('a coluna do Empresarial vem pronta da matriz', function () {
    (new SubscriptionPlanSeeder)->run();
    $e = MatrizPlanos::colunaEmpresarial();

    expect($e['codigo'])->toBe('empresarial')
        ->and($e['categoria'])->toBe('juridico')
        ->and(MatrizPlanos::cotaCard($e)['numero'])->toBe((string) config('ofertas.empresarial.consultas'));
});
