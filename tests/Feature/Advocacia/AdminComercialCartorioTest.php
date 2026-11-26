<?php

use App\Models\User;
use App\Services\Admin\ComercialParametroService;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->create(['is_admin' => true]);
});

/**
 * Desde 2026-08-21 a margem saiu daqui — virou `margem_onr_pct` por plano (`/app/admin/planos`).
 * O arredondamento saiu em seguida, no mesmo dia — a fórmula ficou só emolumento + custo de API,
 * sem degrau de arredondamento por cima. O grupo cartório ficou com 1 parâmetro GLOBAL.
 */
it('separa o parâmetro de cartório do resto', function () {
    $todos = app(ComercialParametroService::class)->efetivos();

    $cartorio = array_keys(array_filter(
        $todos,
        fn ($p) => ($p['grupo'] ?? null) === ComercialParametroService::GRUPO_CARTORIO,
    ));

    expect($cartorio)->toEqualCanonicalizing([
        'custo_api_repasse_cartorio',
    ]);
});

it('segue aceitando valor livre nos parâmetros sem opções', function () {
    $this->actingAs($this->admin)
        ->post(route('app.admin.comercial.update', 'custo_api_repasse_cartorio'), ['valor' => '0.60'])
        ->assertSessionHasNoErrors();

    expect(app(ComercialParametroService::class)->valor('custo_api_repasse_cartorio'))->toBe(0.6);
});

/**
 * A prévia é o que torna os parâmetros legíveis junto da margem por plano. Se ela discordar do
 * cálculo real, o admin ajusta o preço olhando para um número que o cliente nunca vai ver.
 */
it('mostra prévia que bate com o preço realmente cobrado, por plano', function () {
    $comercial = app(ComercialParametroService::class);
    // Fora da cota (21/11/2026): taxa da tela 29,90 com o desconto do plano e piso na taxa avulsa da API
    // (14,90 na visualização, `api.onr_taxas`). Gratuito paga 29,90; o Comercial (80%) cai no piso.
    foreach ($comercial->previaPrecoCartorio() as $linha) {
        // Integrador tem taxa própria de 2,90/3,90/4,90 (31/10/2026), abaixo do piso avulso.
        expect($linha['taxa_servico'])->toBeGreaterThanOrEqual(3.9)->toBeLessThanOrEqual(29.9);
        if ($linha['praca'] === 'São Paulo/SP' && $linha['plano'] === 'Gratuito') {
            expect($linha['taxa_servico'])->toBe(29.9)->and($linha['total'])->toBe(53.33);
        }
        if ($linha['praca'] === 'São Paulo/SP' && $linha['plano'] === 'Comercial') {
            expect($linha['taxa_servico'])->toBe(14.9)->and($linha['total'])->toBe(38.33);
        }
    }
});

it('a prévia acompanha a mudança de parâmetro, sem deploy', function () {
    $comercial = app(ComercialParametroService::class);

    $linhaDe = fn () => collect($comercial->previaPrecoCartorio())
        ->first(fn ($l) => $l['praca'] === 'São Paulo/SP' && $l['plano'] === 'Comercial');

    $antes = $linhaDe();
    // Emolumento 22,95 + execução 0,48 + taxa do Comercial fora da cota (piso 14,90).
    expect($antes['total'])->toBe(38.33);

    $comercial->definir('custo_api_repasse_cartorio', 5.0, null);

    $depois = $linhaDe();
    expect($depois['total'])->toBeGreaterThan($antes['total']);
});

it('a prévia nunca vai à rede — o painel não pode depender do cartório estar no ar', function () {
    \Illuminate\Support\Facades\Http::preventStrayRequests();

    // Uma linha por praça e plano vigente; não fixa a escada comercial antiga.
    $planos = \App\Models\SubscriptionPlan::allActive();
    expect(app(ComercialParametroService::class)->previaPrecoCartorio())->toHaveCount(3 * $planos->count());
});

it('renderiza o painel com o bloco de cartório e a prévia', function () {
    $this->actingAs($this->admin)
        ->get(route('app.admin.comercial.index'))
        ->assertOk()
        ->assertSee('Documentos de cartório')
        ->assertSee('Custo de API por documento')
        ->assertSee('Rio de Janeiro/RJ');
});
