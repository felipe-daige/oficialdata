<?php

use App\Services\Relatorios\ComposicaoImovel;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * Kit da escritura: modo `escritura` do relatório do imóvel (docs/superpowers/specs local
 * 2026-12-07-kit-escritura-design.md). Sem chamada paga: catálogo, fontes, leitor e lotes são falsos.
 */

require_once __DIR__.'/../../Support/RelatorioImovelHelpers.php';

const KIT_NUCLEO_SP = ['registradores_certidao', 'certidao_tjsp_civel', 'certidao_trf', 'cndt', 'protestos'];

beforeEach(function () {
    Storage::fake('local');
    config()->set('relatorios.imovel.liberado_para', 'admin');
    r2Catalogo(KIT_NUCLEO_SP);
});

// ── Task 1: composição e mapa ────────────────────────────────────────────────────────────────

it('mapa acende SP com o núcleo e deixa MS em breve sem a cível do TJ', function () {
    $mapa = app(ComposicaoImovel::class)->mapaEscritura();

    expect($mapa)->toHaveCount(27)
        ->and($mapa['SP']['acesa'])->toBeTrue()
        ->and($mapa['MS']['acesa'])->toBeFalse()
        ->and($mapa['MS']['nao_vem_agora'])->toContain('Certidão cível do Tribunal de Justiça')
        ->and($mapa['SP']['vem'])->toContain('Certidão de inteiro teor da matrícula', 'Consulta nacional de protestos')
        ->and($mapa['SP']['nao_vem_agora'])->toContain('Certidão de ônus', 'Vendedor empresa');
});

it('vendedor PF leva cível do TJ, Justiça Federal, CNDT e protestos na UF do imóvel', function () {
    expect(app(ComposicaoImovel::class)->vendedorEscritura('PF', 'SP'))
        ->toBe(['SP' => ['certidao_tjsp_civel', 'certidao_trf', 'cndt', 'protestos']])
        ->and(app(ComposicaoImovel::class)->pessoa('escritura', 'PF', 'SP'))
        ->toBe(['SP' => ['certidao_tjsp_civel', 'certidao_trf', 'cndt', 'protestos']]);
});

it('domicílio em estado aceso soma a cível de lá; apagado não abre nada', function () {
    r2Catalogo([...KIT_NUCLEO_SP, 'certidao_tjrj_civel']);

    expect(app(ComposicaoImovel::class)->vendedorEscritura('PF', 'SP', 'RJ')['RJ'])->toBe(['certidao_tjrj_civel'])
        ->and(app(ComposicaoImovel::class)->vendedorEscritura('PF', 'SP', 'MS'))->not->toHaveKey('MS');
});

it('ônus entra no imóvel só quando o catálogo o libera', function () {
    expect(app(ComposicaoImovel::class)->imovelEscritura())->toBe(['registradores_certidao']);

    r2Catalogo([...KIT_NUCLEO_SP, 'registradores_certidao_onus']);

    expect(app(ComposicaoImovel::class)->imovelEscritura())->toBe(['registradores_certidao', 'registradores_certidao_onus']);
});

it('PJ só acende com a CND Federal', function () {
    expect(app(ComposicaoImovel::class)->escrituraAcesa('SP', 'PJ'))->toBeFalse();

    r2Catalogo([...KIT_NUCLEO_SP, 'cnd_federal']);

    expect(app(ComposicaoImovel::class)->escrituraAcesa('SP', 'PJ'))->toBeTrue()
        ->and(app(ComposicaoImovel::class)->vendedorEscritura('PJ', 'SP')['SP'])->toContain('cnd_federal');
});

it('o kit não consulta donos anteriores no custo do pedido', function () {
    $todas = app(ComposicaoImovel::class)->todasDoPedido([['tipo_pessoa' => 'PF']], 'SP', false, 'escritura');

    expect($todas)->toBe(['certidao_tjsp_civel', 'certidao_trf', 'cndt', 'protestos']);
});
