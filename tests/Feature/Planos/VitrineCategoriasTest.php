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
        // O Integrador saiu da venda em 07/12/2026 (desconto por volume no lugar): inativo, fora das colunas.
        ->and($colunas)->not->toHaveKey('integrador')
        ->and(MatrizPlanos::categorias($colunas))->toBe(['juridico' => 'Jurídico', 'investigativo' => 'Investigativo']);

    $soJuridico = MatrizPlanos::daCategoria($colunas, 'juridico');
    expect(MatrizPlanos::categorias($soJuridico))->toBe(['juridico' => 'Jurídico']);
});

test('a cota do card diferencia consultas gratuitas e localizações na cota', function () {
    (new SubscriptionPlanSeeder)->run();
    $c = MatrizPlanos::colunas(SubscriptionPlan::allActive());

    expect(MatrizPlanos::cotaCard($c['essencial']))->toBe(['numero' => '10', 'por' => '/dia', 'rotulo' => 'consultas gratuitas', 'nota' => 'todo dia, inclusive certidões, sem custo por consulta', 'data' => '10'])
        ->and(MatrizPlanos::cotaCard($c['investigacao_50']))->toBe(['numero' => '5', 'por' => '/dia', 'rotulo' => 'localizações na cota', 'nota' => 'todo dia, e 10 consultas de crédito por mês. Cartório pelo preço do plano Gratuito. Na cota, pesquisa de matrículas por estado pelo CPF/CNPJ, só o emolumento do cartório.', 'data' => '5'])
        ->and(MatrizPlanos::cotaCard($c['investigacao_ilimitado']))->toBe(['numero' => '50', 'por' => '/dia', 'rotulo' => 'localizações na cota', 'nota' => 'todo dia, e 60 consultas de crédito por mês. Cartório pelo preço do plano Gratuito. Na cota, pesquisa de matrículas por estado pelo CPF/CNPJ, só o emolumento do cartório.', 'data' => '50'])
        ->and(MatrizPlanos::cotaCard($c['free']))->toBeNull();
});

test('itens do card investigativo', function () {
    (new SubscriptionPlanSeeder)->run();
    $c = MatrizPlanos::colunas(SubscriptionPlan::allActive());
    $frases = collect(MatrizPlanos::itensCard($c['investigacao_100']))
        ->map(fn ($i) => implode('', MatrizPlanos::fraseItem($i[0], (string) $i[1])))->all();

    expect($frases)->toBe([
        'Até 50% em consultas fora da cota. 30% em relatórios.',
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

test('preços e /app/planos usam a vitrine com abas quando há duas categorias', function () {
    (new SubscriptionPlanSeeder)->run();

    foreach ([route('precos')] as $url) {
        $html = $this->get($url)->assertOk()->getContent();
        expect($html)->toContain('data-vitrine-aba="juridico"')->toContain('data-vitrine-aba="investigativo"')
            ->toContain('data-plano-card="investigacao_ilimitado"')
            ->toContain('localizações na cota')
            ->toContain('data-plano-card="free"')
            ->toContain('data-plano-card="empresarial"');
        // Empresarial é card da trilha jurídica, depois do Comercial.
        expect(strpos($html, 'data-plano-card="empresarial"'))->toBeGreaterThan(strpos($html, 'data-plano-card="corporativo"'))
            ->and(strpos($html, 'data-plano-card="empresarial"'))->toBeLessThan(strpos($html, 'data-vitrine-painel="investigativo"'));
    }

    $u = usuarioNoPlano('essencial');
    App\Models\Account::firstOrCreate(['owner_user_id' => $u->id], ['nome' => 'x']);
    $html = $this->actingAs($u)->get(route('app.planos'))->assertOk()->getContent();
    expect($html)->toContain('data-vitrine-aba="investigativo"', '>Investigação 50<')
        ->not->toContain('Investigação Ilimitado', 'uso justo de 50')
        // Matriz comparativa continua só jurídica.
        ->and(substr_count($html, 'data-plano-col="investigacao_50"'))->toBe(0);
});

test('com uma categoria só, não há abas', function () {
    (new SubscriptionPlanSeeder)->run();
    // Sobra só a escada jurídica: investigativos e o integrador (2026-10-30) fora do ar.
    SubscriptionPlan::where('codigo', 'like', 'investigacao_%')->orWhere('codigo', 'integrador')->update(['is_active' => false]);

    $html = $this->get(route('precos'))->assertOk()->getContent();
    expect($html)->not->toContain('role="tablist"')->not->toContain('id="vitrine-aba-')->toContain('data-vitrine-trilha');
});

test('assinante jurídico vê "Trocar de plano" nos investigativos', function () {
    (new SubscriptionPlanSeeder)->run();
    $u = usuarioNoPlano('essencial');
    App\Models\Account::firstOrCreate(['owner_user_id' => $u->id], ['nome' => 'x']);

    $html = $this->actingAs($u)->get(route('app.planos'))->assertOk()->getContent();
    $investigativo = substr($html, strpos($html, 'data-vitrine-painel="investigativo"'));
    expect($investigativo)->toContain('Trocar de plano')->not->toContain('Fazer upgrade')->not->toContain('Fazer downgrade');
});
