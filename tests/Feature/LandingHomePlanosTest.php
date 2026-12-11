<?php

use App\Models\SubscriptionPlan;
use App\Support\Dinheiro;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    (new SubscriptionPlanSeeder)->run();
});

function homePlanosXpath(string $html): DOMXPath
{
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);

    return new DOMXPath($dom);
}

// Home "Investigação" (09/12/2026): Gratuito + três planos da escada, só por consultas por dia.
// Os planos Investigação, o Comercial e as abas por categoria moram em /precos.
it('mostra gratuito e três planos por consultas por dia', function () {
    $xpath = homePlanosXpath($this->get('/')->assertOk()->getContent());
    $secao = $xpath->query('//section[@id="planos"][@data-home-planos]')->item(0);
    expect($secao)->not->toBeNull()
        ->and(trim(preg_replace('/\s+/u', ' ', $xpath->query('.//h2', $secao)->item(0)->textContent)))->toBe('Comece grátis. Assine quando consultar todo dia.')
        ->and($xpath->query('.//*[@data-home-plano="free"]', $secao)->length)->toBe(1);

    $cards = $xpath->query('.//article[@data-home-plano][not(@data-home-plano="free")]', $secao);
    $codigos = array_map(fn ($c) => $c->getAttribute('data-home-plano'), iterator_to_array($cards));
    expect($codigos)->toBe(['essencial', 'profissional', 'escritorio']);

    $abas = $xpath->query('.//*[@data-planos-seletor][@role="tablist"]/*[@role="tab"]', $secao);
    expect($abas->length)->toBe(3);

    foreach ($cards as $indice => $card) {
        $codigo = $card->getAttribute('data-home-plano');
        expect($card->hasAttribute('hidden'))->toBeFalse()
            ->and($card->getAttribute('id'))->toBe('plano-'.$codigo)
            ->and($abas->item($indice)->getAttribute('aria-controls'))->toBe('plano-'.$codigo)
            ->and($abas->item($indice)->getAttribute('aria-selected'))->toBe($codigo === 'profissional' ? 'true' : 'false');
        $plano = SubscriptionPlan::where('codigo', $codigo)->firstOrFail();
        $texto = preg_replace('/\s+/u', ' ', $card->textContent);
        expect($texto)->toContain(preg_replace('/\s+/u', ' ', Dinheiro::brl($plano->preco_mensal_centavos / 100)), 'consultas de graça', 'Além da cota', 'Cartórios e fontes de terceiros à parte')
            ->not->toContain('OAB', 'Acompanhamento')
            ->and($xpath->query('.//a[contains(normalize-space(.), "Assinar")]', $card)->item(0)->getAttribute('href'))->toBe(route('signup', ['plano' => $codigo]));
    }

    expect($xpath->query('.//*[contains(@class, "od-home-offer--featured")]', $secao)->length)->toBe(1)
        ->and($xpath->query('.//*[contains(@class, "od-home-offer--featured")]', $secao)->item(0)->getAttribute('data-home-plano'))->toBe('profissional')
        ->and($xpath->query('//*[@data-plano-aba]')->length)->toBe(0)
        ->and($xpath->query('//*[@data-plano-painel]')->length)->toBe(0)
        ->and($xpath->query('.//a[@href="'.route('precos').'"][contains(normalize-space(.), "Ver todos os planos")]', $secao)->length)->toBe(1);
});

it('mostra os que restam quando um plano sai', function () {
    SubscriptionPlan::where('codigo', 'escritorio')->update(['is_active' => false]);
    $xpath = homePlanosXpath($this->get('/')->assertOk()->getContent());

    $codigos = array_map(
        fn ($c) => $c->getAttribute('data-home-plano'),
        iterator_to_array($xpath->query('//section[@id="planos"]//article[@data-home-plano][not(@data-home-plano="free")]')),
    );
    expect($codigos)->not->toContain('escritorio')->and($codigos)->toContain('essencial', 'profissional');
});
