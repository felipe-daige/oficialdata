<?php

use App\Models\SubscriptionPlan;
use App\Support\Planos\ValorAvulsoEquivalente;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn () => (new SubscriptionPlanSeeder)->run());

test('a página de preços vende a escada 2026-10', function () {
    $this->get(route('precos'))
        ->assertOk()
        ->assertSee('Monitoramento ilimitado pela sua OAB, a partir de R$ 47', false)
        ->assertSee('Comece grátis. Sem cartão, sem fidelidade no mensal.')
        ->assertSee('R$ 3,30 por dia')
        ->assertSee('Mais escolhido')
        ->assertSee('Equivale a R$ 165')
        ->assertSee('80 certidões de tribunais por mês')
        ->assertSee('Reuniões ilimitadas com o nosso time')
        ->assertSee('Em breve')
        ->assertDontSee('Equipe')
        ->assertDontSee('R$ 3.000')
        ->assertDontSee('processos ilimitados');
});

test('a página de preços não expõe preço unitário de consulta extra', function () {
    $this->get(route('precos'))->assertDontSee('custo +')->assertDontSee('Consome 3');
});

test('os cinco cards saem na ordem da escada, com os números do plano', function () {
    $html = $this->get(route('precos'))->assertOk()->getContent();

    // Ordem dos cards: Gratuito · Essencial · Pro · Escritório · Comercial.
    $posicoes = collect(['Gratuito', 'Essencial', 'Pro', 'Escritório', 'Comercial'])
        ->map(fn (string $nome) => strpos($html, 'pricing-plan-name">'.$nome.'<'));
    expect($posicoes->every(fn ($p) => $p !== false))->toBeTrue()
        ->and($posicoes->all())->toBe($posicoes->sort()->values()->all());

    // Linha de valor de cada card pago, e as cotas que o seeder gravou.
    foreach (['85', '165', '420', '1.700'] as $valor) {
        expect($html)->toContain('Equivale a R$ '.$valor.' em consultas e certidões avulsas');
    }
    foreach (['40', '80', '200', '800'] as $n) {
        expect($html)->toContain($n.' certidões de tribunais por mês');
    }
    foreach (['25', '45', '120', '500'] as $n) {
        expect($html)->toContain($n.' consultas por mês');
    }
    foreach (['12', '18', '60', '225'] as $n) {
        expect($html)->toContain($n.' processos de terceiros monitorados');
    }
    expect($html)->toContain('1 OAB<')->toContain('3 OABs')->toContain('10 OABs')->toContain('30 OABs')
        ->toContain('Usuários ilimitados')
        ->toContain('Funcionalidades sob demanda, sujeitas a análise e prazo')
        ->toContain('Pague só o que usar')
        ->toContain('Consulta a partir de R$ 1,00')
        ->toContain('Sem mensalidade')
        ->toContain('IA jurídica')
        ->toContain('Modelos de petição')
        ->toContain('Assistente de WhatsApp com domínio próprio');

    // Cálculos ilimitados nos quatro pagos (um bullet por card).
    expect(substr_count($html, 'Cálculos judiciais ilimitados'))->toBe(4);

    // Checkout de ASSINATURA fechado: nenhum CTA de card leva a checkout, todos levam ao cadastro.
    // Recorte só dos cards — a recarga de saldo avulso (seção 05) segue com checkout aberto.
    $inicio = strpos($html, 'class="pricing-plans"');
    $cards = substr($html, $inicio, strpos($html, 'pricing-plans-note', $inicio) - $inicio);
    expect($cards)->not->toContain('/app/planos')->not->toContain('checkout');
    preg_match_all('/class="pricing-plan-btn"|href="([^"]*)" class="pricing-plan-btn"/', $cards, $m);
    expect(array_filter($m[1]))->toHaveCount(5)
        ->each->toBe(route('signup'));
});

test('o número do card muda quando a capability muda — não há literal no blade', function () {
    $pro = SubscriptionPlan::where('codigo', 'profissional')->firstOrFail();
    $pro->capabilities = array_merge($pro->capabilities, ['certidoes_inclusas_mes' => 81]);
    $pro->save();

    $this->get(route('precos'))
        ->assertSee('81 certidões de tribunais por mês')
        ->assertDontSee('80 certidões de tribunais por mês')
        // 45 × 1,00 + 81 × 1,50 = 166,50 → arredonda para baixo, nunca promete a mais.
        ->assertSee('Equivale a R$ 166');
});

test('o valor equivalente é consultas × R$ 1,00 + certidões × R$ 1,50', function () {
    expect(ValorAvulsoEquivalente::de(['consultas_inclusas_mes' => 25, 'certidoes_inclusas_mes' => 40]))->toBe(85)
        ->and(ValorAvulsoEquivalente::de(['consultas_inclusas_mes' => 500, 'certidoes_inclusas_mes' => 800]))->toBe(1700)
        ->and(ValorAvulsoEquivalente::de([]))->toBe(0);
});

test('início, dúvidas e llms.txt falam da escada nova', function () {
    $this->get('/')->assertOk()
        ->assertSee('Monitoramento ilimitado pela sua OAB')
        ->assertSee('A partir de R$ 47/mês');

    $this->get(route('duvidas'))->assertOk()
        ->assertSee('Quanto custam os planos?')
        ->assertDontSee('processos ilimitados');

    $this->get('/llms.txt')->assertOk()
        ->assertSee('Essencial')
        ->assertSee('R$ 47')
        ->assertSee('Comercial')
        ->assertDontSee('processos ilimitados');
});
