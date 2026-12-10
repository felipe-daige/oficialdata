<?php

use App\Models\SubscriptionPlan;
use App\Support\Planos\ValorAvulsoEquivalente;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);
beforeEach(fn () => (new SubscriptionPlanSeeder)->run());

test('a página vende a escada com cota diária com os mesmos cards da home', function () {
    $html = $this->get(route('precos'))->assertOk()->getContent();
    $posicoes = [];
    foreach (['essencial', 'profissional', 'escritorio', 'corporativo', 'empresarial'] as $codigo) {
        $posicoes[] = strpos($html, 'data-plano-card="'.$codigo.'"');
    }
    expect(collect($posicoes)->every(fn ($p) => $p !== false))->toBeTrue()
        ->and($posicoes)->toBe(collect($posicoes)->sort()->values()->all());
    // Cota diária desde 08/12/2026 (10/25/75/175 por dia); o Empresarial segue em 480 por mês, sob consulta.
    foreach (['data-cota-mensal="10"', 'data-cota-mensal="25"', 'data-cota-mensal="75"', 'data-cota-mensal="175"', 'data-cota-mensal="480"', 'od-plan-card__quota-per', '300+ fontes no catálogo', 'Relatório Completo', '80% de desconto'] as $texto) {
        expect($html)->toContain($texto);
    }
    expect($html)->not->toContain('300 certidões')->not->toContain('250 processos de terceiros');
    // A cota é gratuita dentro da mensalidade e o card precisa dizer isso, não só "consultas".
    expect(substr_count($html, '<span class="od-plan-card__quota-txt">consultas gratuitas</span>'))->toBe(5)
        ->and($html)->toContain('todo dia, inclusive certidões, sem custo por consulta');

    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new DOMXPath($dom);
    foreach (['essencial' => 5, 'profissional' => 15, 'escritorio' => 40, 'corporativo' => 100, 'empresarial' => 150] as $codigo => $processos) {
        $card = $xpath->query('//*[@data-plano-card="'.$codigo.'"]')->item(0)->textContent;
        expect($card)->toContain('Acompanhamento de '.$processos.' processos incluído')
            ->toContain('por novos processos, com verificação semanal');
    }
    expect($html)->toContain('em consultas pagas e relatórios')->not->toContain('xtraordinária')
        ->toContain('Cada busca acompanha um CPF/CNPJ em um tribunal e grau elegíveis');
});

test('ciclos mantêm os hooks de preço e de cadastro de cada plano', function () {
    $html = $this->get(route('precos'))->assertOk()->getContent();
    // 4 jurídicos + 3 investigativos (2026-10-14). O Integrador saiu da venda em 08/12/2026.
    expect(substr_count($html, 'data-plan-price '))->toBe(7)
        ->and(substr_count($html, 'data-annual-note='))->toBe(7);
    foreach (['essencial', 'profissional', 'escritorio', 'corporativo', 'investigacao_50', 'investigacao_100', 'investigacao_ilimitado'] as $codigo) {
        expect($html)->toContain(route('signup', ['plano' => $codigo]));
    }
    expect($html)->not->toContain(route('signup', ['plano' => 'integrador']));
});

test('o card lê a cota do banco, sem duplicá-la na view', function () {
    $pro = SubscriptionPlan::where('codigo', 'profissional')->firstOrFail();
    $pro->update(['capabilities' => array_replace($pro->capabilities, ['consultas_inclusas_dia' => 81])]);
    $this->get(route('precos'))->assertOk()->assertSee('data-cota-mensal="81"', false)->assertDontSee('data-cota-mensal="25"', false);
});

test('o valor equivalente mantém a compatibilidade dos planos legados', function () {
    expect(ValorAvulsoEquivalente::de(['consultas_inclusas_mes' => 25, 'certidoes_inclusas_mes' => 40]))->toBe(65)
        ->and(ValorAvulsoEquivalente::de([]))->toBe(0);
});

test('as perguntas da home e o llms explicam a cota compartilhada e o trial manual', function () {
    // /duvidas virou as perguntas da home (10/12/2026).
    $this->get('/')->assertOk()->assertSee('as consultas do dia são de graça, inclusive certidões')->assertSee('A liberação é manual');
    $this->get('/llms.txt')->assertOk()->assertSee('consultas gratuitas/dia')->assertSee('sem trial automático')->assertSee('7 dias');
});
