<?php

use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    (new SubscriptionPlanSeeder)->run();
});

function homeInvestigacaoXpath(string $html): DOMXPath
{
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);

    return new DOMXPath($dom);
}

function homeInvestigacaoTexto(?DOMNode $no): string
{
    return trim(preg_replace('/\s+/u', ' ', $no?->textContent ?? ''));
}

it('abre com investigação, duas saídas e a rede de exemplo', function () {
    $html = $this->get('/')->assertOk()->getContent();
    $xpath = homeInvestigacaoXpath($html);

    expect(homeInvestigacaoTexto($xpath->query('//section[@id="topo"]//h1')->item(0)))->toContain('Investigue antes de decidir.');

    $comecar = $xpath->query('//section[@id="topo"]//a[contains(normalize-space(.), "Começar grátis")]')->item(0);
    $especialista = $xpath->query('//section[@id="topo"]//a[contains(normalize-space(.), "Falar com especialista")]')->item(0);
    expect($comecar?->getAttribute('href'))->toBe(route('signup'))
        ->and($especialista?->getAttribute('href'))->toBe(config('support.comercial_whatsapp_url'))
        ->and($especialista?->getAttribute('rel'))->toContain('noopener');

    $tem = $xpath->query('//*[@data-rede-lado="tem"]//*[@data-rede-card]');
    $pesa = $xpath->query('//*[@data-rede-lado="pesa"]//*[@data-rede-card]');
    expect($tem->length)->toBe(4)->and($pesa->length)->toBe(4);

    $categorias = fn ($lista) => array_map(
        fn ($card) => homeInvestigacaoTexto($xpath->query('.//*[@data-rede-categoria]', $card)->item(0)),
        iterator_to_array($lista),
    );
    expect($categorias($tem))->toBe(['Imóveis', 'Empresas', 'Veículos', 'Valores a receber'])
        ->and($categorias($pesa))->toBe(['Processos', 'Protestos', 'Dívida ativa', 'Sanções']);

    expect($xpath->query('//*[@data-rede][@role="img"][@aria-label]')->length)->toBe(1)
        ->and($html)->toContain('000.000.000-00', 'Exemplo com dados fictícios', '12 achados', 'Viva')
        ->toContain('(11) 9••••-4821', 'São Paulo, SP', 'Renda presumida', 'R$ 4 a 6 mil')
        ->not->toContain('data-home-orbita', '529.982.247-25');
});
