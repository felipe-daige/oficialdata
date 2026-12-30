<?php

use App\Support\Estudio\FamiliaEstudio;

$porFamilia = [
    'matricula' => ['registradores_matricula', 'registradores_matricula_direta'],
    'rural' => ['sigef_parcelas', 'sigef_detalhes_parcela', 'car_imovel', 'car_demonstrativo', 'sncr_ccir', 'cafir_imovel'],
    'bens' => ['pesquisa_previa_bens', 'historico_veicular', 'confirmacao_veicular'],
    'vinculos' => ['participacao_societaria', 'cadastro', 'vinculos_societarios'],
    'localizar' => ['cadastro_quod', 'investigativa_cpf', 'titular_telefone'],
    'dividas' => ['protestos', 'pgfn_devedores', 'pge_sp_divida_ativa', 'cadin_nacional', 'sefaz_sp_cadin', 'pref_sp_cadin', 'pref_sp_multas_unai', 'falencias'],
    'credito' => ['credito_score_pf', 'credito_score_pj', 'serasa', 'renda_presumida'],
    'processos' => ['busca_processual_nacional', 'tjsp_processos', 'trf3_processos', 'pdpj_processos_x', 'mp_sp_inquerito_civil', 'carf_processo', 'cvm_processo_administrativo'],
    'certidoes' => ['cnd_federal', 'cndt', 'cnd_estadual', 'certidao_tjsp_criminal', 'crf_fgts', 'ceat_trt2', 'svma_certidao_ambiental', 'cetesb_cnd', 'pge_sp_cndt'],
    // As de baixo ficam sem família de propósito: a projeção do resultado não as lê, a tela abriria vazia.
    '' => ['cadastro_pf', 'obito', 'registradores_certidao', 'chave_inexistente', 'cnj_improbidade', 'datajud_historico', 'tse_processos',
        'cade_processos', 'siam_processos', 'mte_certidao_x', 'cartorio_pj_certidao', 'nirf_imovel', 'nirf_imovel_direta',
        'sefaz_mg_cadin', 'sefaz_mg_protesto', 'pref_sp_divida_ativa'],
];

$casos = [];
foreach ($porFamilia as $familia => $chaves) {
    foreach ($chaves as $chave) {
        $casos[$chave] = [$chave, $familia === '' ? null : $familia];
    }
}

it('classifica a fonte na familia do Estudio', function (string $chave, ?string $familia) {
    expect(FamiliaEstudio::daFonte($chave))->toBe($familia);
})->with($casos);

it('monta o mapa das fontes registradas so com familias conhecidas', function () {
    $mapa = FamiliaEstudio::mapa();

    expect($mapa)->not->toBeEmpty()->toHaveKeys(['protestos', 'cnd_federal', 'cadastro_quod', 'busca_processual_nacional'])
        ->and(array_diff($mapa, ['localizar', 'processos', 'certidoes', 'dividas', 'bens', 'vinculos', 'credito', 'matricula', 'rural']))->toBe([]);
});

it('classifica toda fonte em uma das nove categorias', function (string $chave, string $categoria) {
    expect(FamiliaEstudio::categoria($chave))->toBe($categoria);
})->with([
    ['cadastro_pf', 'identidade'],
    ['obito_registro', 'identidade'],
    ['cadastro_quod', 'localizar'],
    ['participacao_societaria', 'vinculos'],
    // Matrícula e imóvel rural têm gaveta própria, mas na ficha são bens.
    ['registradores_matricula', 'bens'],
    ['car_imovel', 'bens'],
    ['cetesb_areas_contaminadas', 'bens'],
    ['protestos', 'dividas'],
    ['credito_score_pf', 'credito'],
    ['busca_processual_nacional', 'processos'],
    ['cnd_federal', 'certidoes'],
    ['ofac_sancoes', 'integridade'],
    ['improbidade', 'integridade'],
    ['chave_inexistente', 'certidoes'],
]);

it('manda para a tela so as fontes cuja categoria nao e a propria familia', function () {
    $categorias = FamiliaEstudio::categorias();

    expect($categorias)->toHaveKeys(['cadastro_pf', 'registradores_matricula'])->not->toHaveKey('protestos')
        ->and(array_diff($categorias, ['identidade', 'localizar', 'vinculos', 'bens', 'dividas', 'credito', 'processos', 'certidoes', 'integridade']))->toBe([]);
});
