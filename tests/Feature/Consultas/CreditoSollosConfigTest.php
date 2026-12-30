<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;
use App\Support\Consultas\CustoFonte;
use App\Support\Consultas\MetadadosFonte;

/**
 * As fontes de crédito da Sollos (2026-10-07) ligadas na vitrine com o preço, o custo, o grupo
 * e as travas que a spec decidiu (docs/provedores/sollos/credito-avulsas.md).
 */
const CRED_SOLLOS_CHAVES = ['credito_score_pf', 'credito_score_pj', 'cadastro_quod', 'renda_presumida'];

beforeEach(function () {
    config()->set('consultas.sollos_ativo', true);
    config()->set('consultas.providers.sollos.token', 'sk_teste');
});

test('registradas, liberadas e prontas', function () {
    foreach (CRED_SOLLOS_CHAVES as $chave) {
        $fonte = app(FonteRegistry::class)->get($chave);

        expect($fonte)->not->toBeNull("{$chave} fora do registry")
            ->and($fonte->provider())->toBe('sollos')
            ->and($fonte->pronta())->toBeTrue("{$chave} não está pronta");
    }
});

test('preço do Gratuito é o da spec — a categoria de investigação não passa por cima', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);

    // Score a R$ 9,90 desde 2026-10-08 (mercado: SPC R$ 11,90+, Serasa R$ 35, risco CNPJ R$ 11,30+).
    expect($catalogo->precoGratuitoDe('credito_score_pf'))->toBe(9.90)
        ->and($catalogo->precoGratuitoDe('credito_score_pj'))->toBe(9.90)
        ->and($catalogo->precoGratuitoDe('cadastro_quod'))->toBe(9.90)
        ->and($catalogo->precoGratuitoDe('renda_presumida'))->toBe(2.99)
        ->and($catalogo->categoriaDePreco('credito_score_pf'))->toBe('simples');
});

test('custo do provedor é o da conta, e a Sollos segue paga', function () {
    expect(config('advocacia.provedores_pagos'))->toContain('sollos')
        ->and(CustoFonte::de('credito_score_pf'))->toBe(0.89)
        ->and(CustoFonte::de('credito_score_pj'))->toBe(1.29)
        ->and(CustoFonte::de('cadastro_quod'))->toBe(0.79)
        ->and(CustoFonte::de('renda_presumida'))->toBe(0.12)
        ->and(config('consultas.providers.sollos.precos'))->toMatchArray(['49' => 0.89, '88' => 1.29, '118' => 0.59, '119' => 0.79, '83' => 0.12]);
});

test('grupo "Crédito e restrições" logo depois do passivo, com a Serasa', function () {
    $grupos = (array) config('advocacia.grupos');
    $ordem = array_keys($grupos);

    expect($grupos['credito']['label'])->toBe('Crédito e restrições')
        ->and($grupos['credito']['fontes'])->toBe(['credito_score_pf', 'credito_score_pj', 'serasa', 'cadastro_quod', 'renda_presumida'])
        ->and(array_search('credito', $ordem, true))->toBe(array_search('passivo', $ordem, true) + 1);

    foreach (CRED_SOLLOS_CHAVES as $chave) {
        expect(MetadadosFonte::grupo($chave))->toBe('credito');
    }
});

test('a etapa `credito` existe no strip de progresso', function () {
    $etapas = app(CatalogoFontesAvulsas::class)->etapasDe(['credito_score_pf'], 'PF');

    expect(array_column($etapas, 'chave'))->toBe(['inicializacao', 'credito'])
        ->and($etapas[1]['label'])->toBe('Crédito e Restrições');
});

test('finalidade declarada e 1º depósito, sem gate de liberação por conta', function () {
    // O baseline da suíte zera `fontes_exigem_deposito` (tests/Pest.php): a lista de produção se lê
    // do arquivo.
    $producao = require config_path('advocacia.php');

    foreach (CRED_SOLLOS_CHAVES as $chave) {
        expect(config("advocacia.fontes_sensiveis.{$chave}"))->toBeTrue()
            ->and($producao['fontes_exigem_deposito'])->toContain($chave)
            ->and(config('advocacia.fontes_liberacao_por_conta'))->not->toContain($chave)
            ->and(config("advocacia.esferas.{$chave}"))->toBe('privada')
            ->and(config("consultas.fonte_nome.{$chave}"))->not->toBeEmpty()
            ->and(config("advocacia.catalogo_fontes.{$chave}.descricao"))->toContain('não substitui a consulta formal');
    }
});
