<?php

use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\EspecificacaoAvcbImovel;

/**
 * API do AVCB pelo endereço do imóvel (07/12/2026). Nasce FECHADA: abre só depois da prova real
 * pelo driver em produção, no PR seguinte.
 */
it('os parâmetros publicados cobrem os requisitos da fonte', function () {
    $spec = app(EspecificacaoAvcbImovel::class);
    $nomes = array_column($spec->parametros(), 'nome');

    expect($spec->slug())->toBe('avcb-imovel-sp')
        ->and($spec->chaveFonte())->toBe('avcb_imovel')
        ->and(array_values(array_diff($nomes, ['cpf_cnpj'])))->toBe(config('advocacia.requisitos_alvo.avcb_imovel'))
        ->and(collect($spec->parametros())->every(fn ($p) => $p['obrigatorio'] === true))->toBeTrue();
});

it('nasce fechada e registrada no catálogo', function () {
    $catalogo = app(CatalogoApisProprias::class);
    $spec = $catalogo->porSlug('avcb-imovel-sp');

    expect($spec)->toBeInstanceOf(EspecificacaoAvcbImovel::class)
        ->and($spec->integravel())->toBeFalse()
        ->and($catalogo->roteavel($spec))->toBeFalse();
});

it('o texto lido pelo cliente não tem travessão', function () {
    $spec = app(EspecificacaoAvcbImovel::class);
    $texto = json_encode([
        $spec->nome(), $spec->resumo(), $spec->descricao(), $spec->notas(),
        $spec->parametros(), $spec->camposResposta(),
    ], JSON_UNESCAPED_UNICODE);

    expect($texto)->not->toContain('—');
});
