<?php

use App\Models\User;
use App\Services\Api\CatalogoApisProprias;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(fn () => Http::preventStrayRequests());

it('publica preços de API apenas para os serviços de imóveis definidos', function () {
    $catalogo = app(CatalogoApisProprias::class);
    $comPreco = [];
    foreach ($catalogo->todas() as $slug => $spec) {
        if (array_filter($spec->precos(), fn ($preco) => $preco !== null) !== []) {
            $comPreco[] = $slug;
        }
    }
    expect($comPreco)->toBe(['pesquisa-previa-bens', 'visualizacao-matricula', 'certidao-inteiro-teor'])
        ->and($catalogo->porSlug('processos-tjgo')->precos())->toBe(['GO' => null]);
});

it('retira números do TJGO e de todas as linhas em preparação no marketplace', function () {
    $owner = User::factory()->create();
    $html = $this->actingAs($owner)->get('/app/apis')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
    $xpath = new DOMXPath($dom);
    foreach (app(CatalogoApisProprias::class)->todas() as $slug => $spec) {
        if ($slug !== 'processos-tjgo' && $spec->integravel()) {
            continue;
        }
        $linha = $xpath->query('//a[@data-api-linha and @href="/app/apis/'.$slug.'"]')->item(0);
        expect($linha)->not->toBeNull();
        expect($linha->textContent)->toContain('Preço a definir')->not->toContain('R$');
    }
});

it('retira o preço do TJGO da documentação pública e da ficha detalhada', function () {
    $response = $this->get('https://api.oficialdata.com.br/docs/processos-tjgo')->assertOk();
    expect($response->getContent())->toContain('Preço a definir')->not->toContain('R$ 0,40', 'Preço por UF');
    $response = $this->get('https://api.oficialdata.com.br/docs')->assertOk();
    expect($response->getContent())->not->toContain('R$ 0,40');
});
