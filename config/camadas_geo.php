<?php

$ibama = 'https://pamgia.ibama.gov.br/server/rest/services/';
$inde = 'https://geoservicos.inde.gov.br/geoserver/ICMBio/ows';
$inpe = 'https://terrabrasilis.dpi.inpe.br/geoserver/ows';
$sicar = env('SICAR_WFS_BASE_URL', 'https://geoserver.car.gov.br/geoserver/sicar/wfs');

$camadas = [
    'ibama_embargos' => [
        'servidor' => 'ibama', 'tipo' => 'arcgis', 'orgao' => 'Ibama', 'rotulo' => 'Embargos do Ibama',
        'url' => $ibama.'01_Publicacoes_Bases/adm_embargos_ibama_a/FeatureServer/0/query',
        'camada' => 'adm_embargos_ibama_a', 'geometria' => 'Shape', 'documento' => 'cpf_cnpj_embargado',
        'campos' => ['objectid', 'num_tad', 'serie_tad', 'uf', 'municipio', 'nome_imovel', 'nome_embargado', 'cpf_cnpj_embargado', 'dat_embargo', 'qtd_area_embargada', 'qtd_area_desmatada', 'des_infracao', 'des_tad', 'sit_desmatamento', 'num_processo', 'num_auto_infracao', 'num_latitude_tad', 'num_longitude_tad', 'dat_ult_alteracao'],
    ],
    'ibama_autos' => [
        'servidor' => 'ibama', 'tipo' => 'arcgis', 'orgao' => 'Ibama', 'rotulo' => 'Autos de infração do Ibama',
        'url' => $ibama.'app_dadosabertos/adm_auto_infracao_p/FeatureServer/0/query',
        'camada' => 'adm_auto_infracao_p', 'geometria' => 'Shape', 'documento' => 'cpf_cnpj_infrator',
        'campos' => ['objectid', 'num_auto_infracao', 'ser_auto_infracao', 'tipo_auto', 'val_auto_infracao', 'des_auto_infracao', 'dat_hora_auto_infracao', 'municipio', 'uf', 'num_processo', 'des_infracao', 'gravidade_infracao', 'ds_sit_auto_aie', 'sit_cancelado', 'nome_infrator', 'cpf_cnpj_infrator', 'qt_area', 'num_longitude_auto', 'num_latitude_auto'],
    ],
    'icmbio_embargos' => [
        'servidor' => 'inde', 'tipo' => 'wfs', 'orgao' => 'ICMBio', 'rotulo' => 'Embargos do ICMBio',
        'url' => $inde, 'camada' => 'ICMBio:embargos_icmbio', 'geometria' => 'the_geom', 'documento' => 'cpf_cnpj',
        'campos' => ['numero_emb', 'serie', 'numero_ai', 'autuado', 'cpf_cnpj', 'tipo_infra', 'nome_uc', 'cnuc', 'municipio', 'uf', 'data', 'ano', 'area', 'processo', 'julgamento', 'desc_inf_1', 'desc_san_1'],
    ],
    'icmbio_ucs' => [
        'servidor' => 'inde', 'tipo' => 'wfs', 'orgao' => 'ICMBio', 'rotulo' => 'Unidades de conservação federais',
        'url' => $inde, 'camada' => 'ICMBio:limiteucsfederais_a', 'geometria' => 'the_geom',
        'campos' => ['nome_uc', 'cd_cnuc', 'categoria', 'grupo', 'esfera', 'ha_total', 'cria_ano', 'cria_ato', 'pl_manejo', 'uf', 'municipio'],
    ],
    'funai_tis' => [
        'servidor' => 'funai', 'tipo' => 'wms_ponto', 'orgao' => 'Funai', 'rotulo' => 'Terras indígenas',
        'url' => 'https://geoserver.funai.gov.br/geoserver/ows', 'camada' => 'Funai:tis_poligonais', 'geometria' => 'geometry', 'campo_id' => 'gid',
        'campos' => ['gid', 'terrai_codigo', 'terrai_nome', 'etnia_nome', 'municipio_nome', 'uf_sigla', 'superficie_perimetro_ha', 'fase_ti', 'modalidade_ti', 'reestudo_ti', 'cr', 'faixa_fronteira', 'undadm_codigo', 'undadm_nome', 'undadm_sigla', 'dominio_uniao', 'data_atualizacao', 'epsg'],
    ],
];

// LatLongBoundingBox publicado pelo GetCapabilities WFS em 24/12/2026.
foreach ([
    'legal-amz' => ['Amazônia Legal', [-73.796, -17.431, -43.999, 5.171]],
    'cerrado-nb' => ['Cerrado', [-60.451, -24.673, -41.285, -2.371]],
    'caatinga-nb' => ['Caatinga', [-45.123, -16.699, -35.038, -2.724]],
    'mata-atlantica-nb' => ['Mata Atlântica', [-55.321, -29.938, -29.310, -3.839]],
    'pampa-nb' => ['Pampa', [-57.570, -33.748, -50.061, -27.469]],
    'pantanal-nb' => ['Pantanal', [-59.141, -22.161, -54.795, -15.674]],
] as $bioma => [$nome, $bbox]) {
    $camadas['prodes_'.str_replace('-', '_', $bioma)] = [
        'servidor' => 'terrabrasilis', 'tipo' => 'wfs', 'orgao' => 'INPE', 'rotulo' => 'PRODES '.$nome, 'bbox' => $bbox,
        'url' => $inpe, 'camada' => 'prodes-'.$bioma.':yearly_deforestation', 'geometria' => 'geom',
        'campos' => ['year', 'area_km', 'main_class', 'class_name', 'state', 'publish_year', 'source'],
    ];
}

foreach (explode(' ', 'ac al ap am ba ce df es go ma mt ms mg pa pb pr pe pi rj rn rs ro rr sc sp se to') as $uf) {
    $camadas['sicar_'.$uf] = [
        'servidor' => 'sicar', 'tipo' => 'wfs', 'orgao' => 'SICAR', 'rotulo' => 'CAR '.strtoupper($uf),
        'url' => $sicar, 'camada' => 'sicar:sicar_imoveis_'.$uf, 'geometria' => 'geo_area_imovel',
        'campos' => ['cod_imovel', 'status_imovel', 'area', 'condicao', 'municipio', 'm_fiscal', 'tipo_imovel'],
    ];
}

return $camadas;
