<?php

$ibama = 'https://pamgia.ibama.gov.br/server/rest/services/';
$inde = 'https://geoservicos.inde.gov.br/geoserver/ICMBio/ows';
$mma = 'https://geoservicos.inde.gov.br/geoserver/MMA/ows';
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
    // CNUC de 07/2026, as três esferas (3.406 UCs). Em 24/12/2026 a camada federal do ICMBio
    // tinha 5 UCs recentes fora do CNUC (4 RDS no AM e a Esec do Roncador): ela segue como
    // segunda leitura, e `id_unico` impede a mesma UC de contar duas vezes.
    'mma_cnuc' => [
        'servidor' => 'inde', 'tipo' => 'wfs', 'orgao' => 'MMA (CNUC)', 'rotulo' => 'Unidades de conservação do CNUC',
        'url' => $mma, 'camada' => 'MMA:cnuc_26_07_31', 'geometria' => 'the_geom', 'id_unico' => 'cd_cnuc',
        'campos' => ['cd_cnuc', 'nome_uc', 'esfera', 'categoria', 'grupo', 'org_gestor', 'cria_ato', 'uf', 'municipio', 'situacao', 'ha_total'],
    ],
    'icmbio_ucs' => [
        'servidor' => 'inde', 'tipo' => 'wfs', 'orgao' => 'ICMBio', 'rotulo' => 'Unidades de conservação federais',
        'url' => $inde, 'camada' => 'ICMBio:limiteucsfederais_a', 'geometria' => 'the_geom', 'id_unico' => 'cd_cnuc',
        'campos' => ['nome_uc', 'cd_cnuc', 'categoria', 'grupo', 'esfera', 'ha_total', 'cria_ano', 'cria_ato', 'pl_manejo', 'uf', 'municipio'],
    ],
    // SIGEF aberto do Incra (GeoNode). `rt` (credencial do responsável técnico) fica de fora.
    'incra_sigef' => [
        'servidor' => 'incra', 'tipo' => 'wfs', 'orgao' => 'Incra (SIGEF)', 'rotulo' => 'Parcelas certificadas no SIGEF',
        'url' => 'https://geoportal.incra.gov.br/geoserver/ows', 'camada' => 'geonode:sigef_geo', 'geometria' => 'geometry',
        'campos' => ['parcela_codigo', 'status', 'registro_matricula', 'registro_cns', 'data_registro', 'transcricao', 'codigo_imovel', 'nome_area', 'natureza', 'area_hectares', 'situacao_informada', 'data_aprovacao'],
    ],
    // Cópias do Incra e do SINAFLOR no PAMGIA: só leitura, mesmo host do Ibama (`hospedagem`).
    'incra_assentamentos' => [
        'servidor' => 'ibama', 'tipo' => 'arcgis', 'orgao' => 'Incra', 'hospedagem' => 'Ibama', 'rotulo' => 'Assentamentos do Incra',
        'url' => $ibama.'BasesSincronizadas/lim_assentamentos_incra_a/FeatureServer/0/query',
        'camada' => 'lim_assentamentos_incra_a', 'geometria' => 'Shape',
        'campos' => ['objectid', 'cd_sipra', 'nome_proje', 'municipio', 'uf', 'num_famili', 'capacidade', 'fase', 'forma_obte', 'data_obten', 'data_de_cr', 'area_hecta'],
    ],
    'incra_quilombolas' => [
        'servidor' => 'ibama', 'tipo' => 'arcgis', 'orgao' => 'Incra', 'hospedagem' => 'Ibama', 'rotulo' => 'Territórios quilombolas do Incra',
        'url' => $ibama.'BasesSincronizadas/lim_quilombos_incra_a/FeatureServer/0/query',
        'camada' => 'lim_quilombos_incra_a', 'geometria' => 'Shape',
        'campos' => ['objectid', 'nm_comunid', 'nr_process', 'fase', 'esfera', 'nr_familia', 'dt_titulac', 'nm_municip', 'cd_uf'],
    ],
    // Reserva dos quilombolas: lida só quando o PAMGIA não responde.
    'ibge_quilombolas' => [
        'servidor' => 'ibge', 'tipo' => 'wfs', 'orgao' => 'IBGE', 'rotulo' => 'Territórios quilombolas do IBGE (Censo 2022)',
        'url' => 'https://geoservicos.ibge.gov.br/geoserver/ows', 'camada' => 'CGMAT:qg_2022_620_territorioquilombola__v02', 'geometria' => 'geom',
        'campos' => ['cd_tq', 'nm_tq', 'status', 'sg_uf'],
    ],
    // Monitor do Crédito Rural (MapBiomas, dados do Sicor/Banco Central, CC BY 4.0). O WFS só
    // publica a geometria das glebas; o detalhe vem da API. Ver LeitorCreditoRural.
    'mapbiomas_credito' => [
        'url' => 'https://plataforma.creditorural.mapbiomas.org/geoserver/wfs',
        'api' => 'https://plataforma.creditorural.mapbiomas.org/api/v1',
        'servidor' => 'mapbiomas', 'tipo' => 'wfs', 'orgao' => 'MapBiomas', 'rotulo' => 'Crédito rural do Sicor (Monitor do MapBiomas)',
        'camada' => 'credito-rural:credit_parcels', 'geometria' => 'geometry', 'campos' => [],
    ],
    // Detentor e documento chegam mascarados na origem e nem são pedidos.
    'ibama_supressao' => [
        'servidor' => 'ibama', 'tipo' => 'arcgis', 'orgao' => 'SINAFLOR', 'hospedagem' => 'Ibama', 'rotulo' => 'Autorizações de supressão de vegetação',
        'url' => $ibama.'SINAFLORGEO/sinaflor_proj_externo_merge_a/FeatureServer/6/query',
        'camada' => 'sinaflor_proj_externo_merge_a', 'geometria' => 'Shape',
        'campos' => ['objectid', 'nu_autorizacao', 'nm_orgao', 'nm_empreendimento', 'tipo_atividade', 'municipio', 'uf', 'dt_valid_inicio', 'dt_valid_fim', 'status_autorizacao', 'nu_car_imovel', 'area_pamgia_ha'],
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

// Cópia do CAR no Ibama (carga até 06/2026), reserva quando o SICAR não responde. Índice da
// camada por UF conforme `?f=json` do serviço em 24/12/2026. Guarda versões antigas do mesmo
// imóvel, e mais de uma pode ter `flg_ativo='t'` (BA-2917359-62AB...: 3 ativas, 1 vigente). A
// vigente é `ultimo_valido=1`, mas o servidor devolve 400 a `ultimo_valido=1` (e a `IN`, `>0`):
// só aceita com CAST. Medido em 24/12/2026.
$carIbama = $ibama.'CAR_NACIONAL/Cadastro_Ambiental_Rural__%C3%81rea_Im%C3%B3vel_/FeatureServer/';
foreach (explode(' ', 'to sp se sc rs rr ro rn rj pr pi pe pb pa mt ms mg ma go es df ce ba ap am al ac') as $indice => $uf) {
    $camadas['car_ibama_'.$uf] = [
        'servidor' => 'ibama', 'tipo' => 'arcgis', 'orgao' => 'Ibama', 'rotulo' => 'Cópia do CAR '.strtoupper($uf).' no Ibama',
        'url' => $carIbama.$indice.'/query', 'camada' => 'car_publico_'.$uf.'_a', 'geometria' => 'Shape', 'filtro' => "flg_ativo='t' AND CAST(ultimo_valido AS INTEGER)=1",
        'campos' => ['objectid', 'cod_imovel', 'ind_status_imovel', 'ind_tipo_imovel', 'nom_municipio', 'cod_uf', 'num_area_imovel', 'num_modulo_fiscal', 'dat_criacao', 'dat_atualizacao', 'flg_ativo', 'ultimo_valido', 'dt_carga'],
    ];
}

return $camadas;
