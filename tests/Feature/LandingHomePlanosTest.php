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

it('apresenta as duas categorias com gratuito comum e benefícios próprios', function () {
    $html = $this->get('/')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new DOMXPath($dom);
    expect($xpath->query('//*[@data-plano-aba]')->length)->toBe(2)
        ->and($xpath->query('//*[@data-home-plano="free"]')->length)->toBe(1)
        ->and($xpath->query('//*[@data-plano-painel="juridico"]//article')->length)->toBe(4)
        ->and($xpath->query('//*[@data-plano-painel="investigativo"]//article')->length)->toBe(3)
        ->and($xpath->query('//*[contains(@class,"od-home-offer--featured")]')->length)->toBe(1)
        ->and($html)->not->toContain('Mais escolhido');

    foreach ($xpath->query('//*[@data-plano-painel]//article') as $card) {
        $codigo = $card->getAttribute('data-home-plano');
        expect($xpath->query('.//li', $card)->length)->toBe(3)
            ->and($xpath->query('.//a', $card)->item(0)->getAttribute('href'))->toBe(route('signup', ['plano' => $codigo]));
    }
    $investigativos = $xpath->query('//*[@data-plano-painel="investigativo"]')->item(0)->textContent;
    expect($investigativos)->toContain('localizações gratuitas', 'consultas de crédito', 'uso justo de 50 por dia')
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
    expect($card)->toContain(\App\Support\Dinheiro::brl(211.99), 'uso justo de 37 por dia', '11 consultas de crédito por mês', '42% de desconto', '4 usuários');
});

it('omite a categoria inativa e mantém os planos disponíveis sem abas vazias', function () {
    SubscriptionPlan::whereIn('codigo', ['investigacao_50', 'investigacao_100', 'investigacao_ilimitado'])->update(['is_active' => false]);
    $this->get('/')->assertOk()->assertDontSee('data-planos-abas', false)
        ->assertDontSee('data-plano-painel="investigativo"', false)
        ->assertSee('data-plano-painel="juridico"', false)
        ->assertSee('data-home-plano="free"', false);
});
