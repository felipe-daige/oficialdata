<?php

use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\EspecificacaoAvcbImovel;

/**
 * API do AVCB pelo endereço do imóvel (07/12/2026). Aberta depois da prova real pelo driver em
 * produção: RUA ALFREDO PUJOL, 930 (AVCB 830671 vigente) e rua inexistente (estorno), R$ 0,01.
 */
it('os parâmetros publicados cobrem os requisitos da fonte', function () {
    $spec = app(EspecificacaoAvcbImovel::class);
    $nomes = array_column($spec->parametros(), 'nome');

    expect($spec->slug())->toBe('avcb-imovel-sp')
        ->and($spec->chaveFonte())->toBe('avcb_imovel')
        ->and(array_values(array_diff($nomes, ['cpf_cnpj'])))->toBe(config('advocacia.requisitos_alvo.avcb_imovel'))
        ->and(collect($spec->parametros())->every(fn ($p) => $p['obrigatorio'] === true))->toBeTrue();
});

it('aberta e registrada no catálogo, com a fonte liberada na tela', function () {
    $catalogo = app(CatalogoApisProprias::class);
    $spec = $catalogo->porSlug('avcb-imovel-sp');

    expect($spec)->toBeInstanceOf(EspecificacaoAvcbImovel::class)
        ->and($spec->integravel())->toBeTrue()
        ->and($catalogo->roteavel($spec))->toBeTrue()
        ->and(config('advocacia.fontes_publicas_liberadas'))->toContain('avcb_imovel');
});

it('o texto lido pelo cliente não tem travessão', function () {
    $spec = app(EspecificacaoAvcbImovel::class);
    $texto = json_encode([
        $spec->nome(), $spec->resumo(), $spec->descricao(), $spec->notas(),
        $spec->parametros(), $spec->camposResposta(),
    ], JSON_UNESCAPED_UNICODE);

    expect($texto)->not->toContain('—');
});
