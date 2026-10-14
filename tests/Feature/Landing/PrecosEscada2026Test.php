<?php

use App\Models\SubscriptionPlan;
use App\Support\Planos\ValorAvulsoEquivalente;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);
beforeEach(fn () => (new SubscriptionPlanSeeder)->run());

test('a página vende a escada ordinária com os mesmos cards da home', function () {
    $html = $this->get(route('precos'))->assertOk()->getContent();
    $posicoes = [];
    foreach (['essencial', 'profissional', 'escritorio', 'corporativo', 'empresarial'] as $codigo) {
        $posicoes[] = strpos($html, 'data-plano-card="'.$codigo.'"');
    }
    expect(collect($posicoes)->every(fn ($p) => $p !== false))->toBeTrue()
        ->and($posicoes)->toBe(collect($posicoes)->sort()->values()->all());
    foreach (['data-cota-mensal="15"', 'data-cota-mensal="35"', 'data-cota-mensal="100"', 'data-cota-mensal="320"', 'data-cota-mensal="480"', 'od-plan-card__quota-per', '170+ fontes no catálogo', 'Relatório Completo', '80% de desconto'] as $texto) {
        expect($html)->toContain($texto);
    }
    expect($html)->not->toContain('300 certidões')->not->toContain('250 processos de terceiros');
    // A cota é gratuita dentro da mensalidade e o card precisa dizer isso, não só "consultas".
    expect(substr_count($html, '<span class="od-plan-card__quota-txt">consultas gratuitas</span>'))->toBe(5)
        ->and($html)->toContain('inclusas na mensalidade, sem custo por consulta');
});

test('ciclos mantêm os hooks de preço e de cadastro de cada plano', function () {
    $html = $this->get(route('precos'))->assertOk()->getContent();
    // 4 jurídicos + 3 investigativos (2026-10-14).
    expect(substr_count($html, 'data-plan-price '))->toBe(7)
        ->and(substr_count($html, 'data-annual-note='))->toBe(7);
    foreach (['essencial', 'profissional', 'escritorio', 'corporativo', 'investigacao_50', 'investigacao_100', 'investigacao_ilimitado'] as $codigo) {
        expect($html)->toContain(route('signup', ['plano' => $codigo]));
    }
});

test('o card lê a cota do banco, sem duplicá-la na view', function () {
    $pro = SubscriptionPlan::where('codigo', 'profissional')->firstOrFail();
    $pro->update(['capabilities' => array_replace($pro->capabilities, ['consultas_inclusas_mes' => 81])]);
    $this->get(route('precos'))->assertOk()->assertSee('81/mês')->assertDontSee('25/mês');
});

test('o valor equivalente mantém a compatibilidade dos planos legados', function () {
    expect(ValorAvulsoEquivalente::de(['consultas_inclusas_mes' => 25, 'certidoes_inclusas_mes' => 40]))->toBe(65)
        ->and(ValorAvulsoEquivalente::de([]))->toBe(0);
});

test('dúvidas e llms explicam a cota compartilhada e o trial manual', function () {
    $this->get(route('duvidas'))->assertOk()->assertSee('consultas ordinárias por mês (incluindo certidões)')->assertSee('combinações de partes')->assertSee('aprovação');
    $this->get('/llms.txt')->assertOk()->assertSee('consultas ordinárias/mês (incluindo certidões)')->assertSee('sem trial automático')->assertSee('7 dias');
});
