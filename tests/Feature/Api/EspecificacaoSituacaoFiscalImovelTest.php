<?php

use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\EspecificacaoSituacaoFiscalImovel;
use App\Support\Api\CategoriaApi;

/** API da situação fiscal do imóvel (07/12/2026): nasce FECHADA, abre depois da prova real. */
it('publica os parâmetros da fonte, com a cidade só da cobertura da situação', function () {
    $spec = app(EspecificacaoSituacaoFiscalImovel::class);
    $nomes = array_column($spec->parametros(), 'nome');
    $cidade = collect($spec->parametros())->firstWhere('nome', 'imovel_prefeitura');

    expect($spec->slug())->toBe('situacao-fiscal-imovel')
        ->and($spec->chaveFonte())->toBe('situacao_fiscal_imovel')
        ->and(array_values(array_diff($nomes, ['cpf_cnpj'])))->toBe(config('advocacia.requisitos_alvo.situacao_fiscal_imovel'))
        ->and($cidade['descricao'])->toContain('sp:itapecerica-da-serra');
});

it('aberta, registrada, com a fonte liberada e fora do destaque da documentação', function () {
    $catalogo = app(CatalogoApisProprias::class);
    $spec = $catalogo->porSlug('situacao-fiscal-imovel');

    expect($spec)->toBeInstanceOf(EspecificacaoSituacaoFiscalImovel::class)
        ->and($spec->integravel())->toBeTrue()
        ->and($catalogo->roteavel($spec))->toBeTrue()
        ->and(config('advocacia.fontes_publicas_liberadas'))->toContain('situacao_fiscal_imovel')
        ->and(array_keys(CategoriaApi::secoes(['situacao-fiscal-imovel' => $spec], vitrine: true)))->toBe(['fiscal']);
});

it('o texto lido pelo cliente não tem travessão e avisa que não é certidão', function () {
    $spec = app(EspecificacaoSituacaoFiscalImovel::class);
    $texto = json_encode([$spec->nome(), $spec->resumo(), $spec->descricao(), $spec->notas(), $spec->parametros(), $spec->camposResposta()], JSON_UNESCAPED_UNICODE);

    expect($texto)->not->toContain('—')->toContain('não é certidão');
});
