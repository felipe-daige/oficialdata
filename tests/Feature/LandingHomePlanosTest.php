<?php

use App\Models\SubscriptionPlan;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    (new SubscriptionPlanSeeder)->run();
});

it('apresenta as três categorias com gratuito comum e benefícios próprios', function () {
    $html = $this->get('/')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new DOMXPath($dom);
    expect($xpath->query('//*[@data-plano-aba]')->length)->toBe(2)
        ->and($xpath->query('//*[@data-home-plano="free"]')->length)->toBe(1)
        ->and($xpath->query('//*[@data-plano-painel="juridico"]//article')->length)->toBe(4)
        ->and($xpath->query('//*[@data-plano-painel="investigativo"]//article')->length)->toBe(3)
        // Integrador fora da venda desde 07/12/2026 (desconto por volume no lugar).
        ->and($xpath->query('//*[@data-plano-painel="integrador"]//article')->length)->toBe(0)
        ->and($xpath->query('//*[contains(@class,"od-home-offer--featured")]')->length)->toBe(1)
        ->and($html)->not->toContain('Mais escolhido');

    foreach ($xpath->query('//*[@data-plano-painel]//article') as $card) {
        $codigo = $card->getAttribute('data-home-plano');
        $juridico = in_array($codigo, ['essencial', 'profissional', 'escritorio', 'corporativo'], true);
        expect($xpath->query('.//li', $card)->length)->toBe($juridico ? 4 : 3)
            ->and($xpath->query('.//a', $card)->item(0)->getAttribute('href'))->toBe(route('signup', ['plano' => $codigo]));
        if ($juridico) {
            $processos = ['essencial' => 5, 'profissional' => 15, 'escritorio' => 40, 'corporativo' => 100];
            expect($card->textContent)->toContain('Acompanhamento', $processos[$codigo].' processos', 'consultas incluídas')
                ->toContain('Consulta por OAB', 'Novos processos', '/semana')
                // Cota diária (08/12/2026): sem "extraordinárias" no texto ao cliente.
                ->toContain('Renova todo dia', 'Fontes de terceiros têm preço próprio')
                ->not->toContain('xtraordinária');
        }
    }
    $investigativos = $xpath->query('//*[@data-plano-painel="investigativo"]')->item(0)->textContent;
    // Investigação 5 e 15 por dia desde 08/12/2026; o Ilimitado segue no uso justo de 50 por dia.
    expect($investigativos)->toContain('localizações incluídas', 'Crédito', 'Até 50', '/dia', 'Uso justo', 'Renovam todo dia')
        ->not->toContain('Incluídas na sua assinatura mensal')
        ->not->toContain('localizações gratuitas', 'Mais vendido')
        ->not->toContain('OAB', 'Cálculos judiciais', 'combinações de partes');
    expect($xpath->query('//*[@data-home-plano="free"]')->item(0)->textContent)->toContain('só alertas', 'Consultas avulsas com saldo');
});

it('publica alterações das cotas investigativas e uso justo sem números fixos na view', function () {
    $plano = SubscriptionPlan::where('codigo', 'investigacao_ilimitado')->firstOrFail();
    $plano->update([
        'preco_mensal_centavos' => 21199,
        'assentos_inclusos' => 4,
        'capabilities' => array_replace($plano->capabilities, [
            'localizacao_teto_dia' => 37, 'credito_inclusas_mes' => 11, 'desconto_relatorios_pct' => 42,
        ]),
    ]);
    $html = $this->get('/')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $card = (new DOMXPath($dom))->query('//*[@data-home-plano="investigacao_ilimitado"]')->item(0)->textContent;
    expect($card)->toContain(\App\Support\Dinheiro::brl(211.99), 'Até 37', '11 consultas/mês', '42% de desconto', '4 usuários');
});

it('omite a categoria inativa e mantém os planos disponíveis sem abas vazias', function () {
    SubscriptionPlan::whereIn('codigo', ['investigacao_50', 'investigacao_100', 'investigacao_ilimitado', 'integrador'])->update(['is_active' => false]);
    $this->get('/')->assertOk()->assertDontSee('data-planos-abas', false)
        ->assertDontSee('data-plano-painel="investigativo"', false)
        ->assertDontSee('data-plano-painel="integrador"', false)
        ->assertSee('data-plano-painel="juridico"', false)
        ->assertSee('data-home-plano="free"', false);
});
