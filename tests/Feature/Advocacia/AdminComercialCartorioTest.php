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
    $preco = app(\App\Services\Consultas\Cartorio\PrecoDocumentoCartorio::class);

    foreach ($comercial->previaPrecoCartorio() as $linha) {
        expect($linha['total'])->toBe($preco->aplicarMargem($linha['emolumento'], $linha['margem_pct']));
    }
});

it('a prévia acompanha a mudança de parâmetro, sem deploy', function () {
    $comercial = app(ComercialParametroService::class);

    $linhaDe = fn () => collect($comercial->previaPrecoCartorio())
        ->first(fn ($l) => $l['praca'] === 'São Paulo/SP' && $l['plano'] === 'Corporativo');

    $antes = $linhaDe();
    // (22,95 + 0,48) × 1,00 — o Corporativo passou a REPASSE PURO em 2026-09-02: margem 0%.
    expect($antes['total'])->toBe(23.43);

    $comercial->definir('custo_api_repasse_cartorio', 5.0, null);

    $depois = $linhaDe();
    expect($depois['total'])->toBeGreaterThan($antes['total']);
});

it('a prévia nunca vai à rede — o painel não pode depender do cartório estar no ar', function () {
    \Illuminate\Support\Facades\Http::preventStrayRequests();

    // 3 praças × 6 planos de assinatura (fallback em memória, sem precisar de seed).
    expect(app(ComercialParametroService::class)->previaPrecoCartorio())->toHaveCount(18);
});

it('renderiza o painel com o bloco de cartório e a prévia', function () {
    $this->actingAs($this->admin)
        ->get(route('app.admin.comercial.index'))
        ->assertOk()
        ->assertSee('Documentos de cartório')
        ->assertSee('Custo de API por documento')
        ->assertSee('Rio de Janeiro/RJ');
});
