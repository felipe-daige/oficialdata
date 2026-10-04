<?php

use App\Models\SubscriptionPlan;
use App\Support\Planos\ValorAvulsoEquivalente;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn () => (new SubscriptionPlanSeeder)->run());

// copy sedutora 2026-10 (task-8): H1/sub/trust-line novos, cartão só com os 4 tiers pagos.
test('a página de preços vende a escada 2026-10', function () {
    $this->get(route('precos'))
        ->assertOk()
        ->assertSee('Todos os processos da sua OAB, vigiados todo dia. Sem limite.', false)
        // 49/30 = 1,633... arredonda PARA CIMA no décimo de exibição.
        ->assertSee('A partir de R$ 49 por mês, menos de R$ 1,70 por dia.', false)
        ->assertSee('Comece grátis. Sem cartão. Cancele quando quiser, sem fidelidade no mensal.')
        ->assertSee('R$ 3,63 por dia')
        ->assertSee('Mais escolhido')
        ->assertSee('Certidões de tribunais — 50/mês incluídas')
        ->assertSee('Intimações no dia em que saem')
        ->assertSee('Reuniões com o time — ilimitadas')
        ->assertSee('pela sua OAB')
        ->assertSee('Em breve')
        ->assertDontSee('Equipe')
        ->assertDontSee('R$ 3.000')
        ->assertDontSee('pricing-plan-name">Gratuito<', false)
        // "Processos acompanhados pelo número" era o texto antigo da ajuda de "Processos de
        // terceiros monitorados" — não o catálogo de fontes, que legitimamente fala em "pelo
        // número do CNO/CAR" (identificador de obra/imóvel rural, sem relação com o monitoramento
        // de processos). A regra do brief é sobre processos de terceiros, não a página inteira.
        ->assertDontSee('Processos acompanhados pelo número')
        ->assertDontSee('processos ilimitados');
});

// copy sedutora 2026-10 (task-8): regra dura do brief — "ilimitado" só anda com "pela sua OAB" ao
// falar de processos (nunca "processos ilimitados" solto), e "processos de terceiros" nunca é
// descrito como "pelo número".
test('nenhum card paga usa "processos ilimitados" sem "pela sua OAB", nem "pelo número"', function () {
    $html = $this->get(route('precos'))->assertOk()->getContent();

    expect($html)->not->toContain('processos ilimitados')
        // "Pelo número" segue existindo no catálogo de fontes (ex.: CNO, CAR) — o que a regra
        // proíbe é usar essa frase para descrever PROCESSOS DE TERCEIROS.
        ->not->toContain('processos de terceiros, pelo número')
        ->not->toContain('Processos acompanhados pelo número');

    expect(substr_count($html, 'Processos pela sua OAB — ilimitados'))->toBe(4);
});

test('a página de preços não expõe preço unitário de consulta extra', function () {
    $this->get(route('precos'))->assertDontSee('custo +')->assertDontSee('Consome 3');
});

// copy sedutora 2026-10 (task-8): o Gratuito saiu do cartão — só os 4 tiers pagos viram card.
test('os quatro cards pagos saem na ordem da escada, com os números do plano', function () {
    $html = $this->get(route('precos'))->assertOk()->getContent();

    // Ordem dos cards: Essencial · Pro · Escritório · Comercial.
    $posicoes = collect(['Essencial', 'Pro', 'Escritório', 'Comercial'])
        ->map(fn (string $nome) => strpos($html, 'pricing-plan-name">'.$nome.'<'));
    expect($posicoes->every(fn ($p) => $p !== false))->toBeTrue()
        ->and($posicoes->all())->toBe($posicoes->sort()->values()->all())
        ->and($html)->not->toContain('pricing-plan-name">Gratuito<');

    foreach (['20', '50', '200', '700'] as $n) {
        expect($html)->toContain('Certidões de tribunais — '.$n.'/mês incluídas');
    }
    foreach (['25', '45', '120', '400'] as $n) {
        expect($html)->toContain('Consultas — '.$n.'/mês incluídas');
    }
    foreach (['10', '25', '60', '150'] as $n) {
        expect($html)->toContain('Outros processos — '.$n.' incluídos');
    }
    expect($html)->toContain('1 OAB)')->toContain('3 OABs)')->toContain('10 OABs)')->toContain('30 OABs)')
        ->toContain('Usuários — ilimitados')
        ->toContain('IA jurídica')
        ->toContain('Sites e atendimento')
        ->toContain('Novos relatórios');

    // Recorte só dos cards — a recarga de saldo avulso (seção 05) segue com checkout aberto, e o
    // hero também usa "Intimações no dia em que saem" (1x), por isso o bullet do card é contado
    // dentro do recorte, não no $html inteiro.
    $inicio = strpos($html, 'class="pricing-plans"');
    $cards = substr($html, $inicio, strpos($html, 'pricing-plans-note', $inicio) - $inicio);

    // Os benefícios comuns aparecem uma vez por card pago.
    expect(substr_count($cards, 'Intimações no dia em que saem'))->toBe(4)
        ->and(substr_count($cards, 'Cálculos judiciais — ilimitados'))->toBe(4);
    foreach (['5 GB', '15 GB', '50 GB', '200 GB'] as $espaco) {
        expect($cards)->toContain('Arquivos — '.$espaco);
    }
    expect($cards)->not->toContain('IA jurídica')->not->toContain('Sites e atendimento')->not->toContain('Novos relatórios');

    // Checkout de ASSINATURA fechado: nenhum CTA de card leva a checkout, todos levam ao cadastro,
    // e o rótulo do CTA é sempre "Começar grátis" (copy sedutora 2026-10).
    expect($cards)->not->toContain('/app/planos')->not->toContain('checkout')
        ->and(substr_count($cards, '>Começar grátis</a>'))->toBe(4);
    preg_match_all('/href="([^"]*)" class="pricing-plan-btn"/', $cards, $m);
    expect($m[1])->toHaveCount(4)->each->toBe(route('signup'));
});

test('o número do card muda quando a capability muda — não há literal no blade', function () {
    $pro = SubscriptionPlan::where('codigo', 'profissional')->firstOrFail();
    $pro->capabilities = array_merge($pro->capabilities, ['certidoes_inclusas_mes' => 81]);
    $pro->save();

    $this->get(route('precos'))
        ->assertSee('Certidões de tribunais — 81/mês incluídas')
        ->assertDontSee('Certidões de tribunais — 50/mês incluídas');
});

test('o valor equivalente é consultas × R$ 1,00 + certidões × R$ 1,00', function () {
    expect(ValorAvulsoEquivalente::de(['consultas_inclusas_mes' => 25, 'certidoes_inclusas_mes' => 40]))->toBe(65)
        ->and(ValorAvulsoEquivalente::de(['consultas_inclusas_mes' => 500, 'certidoes_inclusas_mes' => 800]))->toBe(1300)
        ->and(ValorAvulsoEquivalente::de([]))->toBe(0);
});

test('início, dúvidas e llms.txt falam da escada nova', function () {
    $this->get('/')->assertOk()
        ->assertSee('Monitoramento de processos ilimitado pela sua OAB')
        // A home agora compara os planos diretamente, com preços do banco em cada card.
        ->assertSee('data-home-plan="essencial"', false)
        ->assertSee(\App\Support\Dinheiro::brl(49), false)
        ->assertDontSee('processos ilimitados');

    $this->get(route('duvidas'))->assertOk()
        ->assertSee('Quanto custam os planos?')
        // copy sedutora 2026-10 (task-8): FAQ nova do brief.
        ->assertSee('O monitoramento de processos é ilimitado mesmo?')
        ->assertSee('monitoramento de processos ilimitado pela sua OAB')
        ->assertDontSee('processos ilimitados')
        ->assertDontSee('pelo número');

    $this->get('/llms.txt')->assertOk()
        ->assertSee('Essencial')
        ->assertSee('R$ 49')
        ->assertSee('Comercial')
        ->assertSee('monitoramento de processos ilimitado pela sua OAB')
        ->assertDontSee('processos ilimitados')
        ->assertDontSee('pelo número');
});
