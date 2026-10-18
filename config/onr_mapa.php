<?php

// Contrato: docs/provedores/onr/mapa-localizacao.md. Não usa conta/saldo RI Digital.
$camadas = [
    'rib' => [
        'nome' => 'Imóveis georreferenciados', 'servico' => 'imoveis_georreferenciamento',
        'id' => 'objectid', 'tipo' => 'poligono', 'espacial' => true, 'maximo' => 2000,
        'campos' => ['objectid', 'id', 'matricula', 'cnm', 'codigo_cns', 'cartorio', 'cidade', 'uf', 'nome_imovel', 'nivel_acesso'],
        'referencias' => ['matricula' => 'matricula', 'cnm' => 'cnm', 'cns' => 'codigo_cns'],
        'identificadores' => ['cnm' => 'cnm', 'matricula' => 'matricula'],
        'filtros' => ['uf' => 'uf', 'cns' => 'codigo_cns'],
    ],
    'transferencias' => [
        'nome' => 'Referências de transferências', 'servico' => 'layer_transacoes_6965161_1754671667',
        'id' => 'objectid', 'tipo' => 'ponto', 'espacial' => true, 'maximo' => 2000,
        'campos' => ['objectid', 'cnm', 'idlinha'],
        'referencias' => ['cnm' => 'cnm'], 'identificadores' => ['cnm' => 'cnm'], 'filtros' => [],
    ],
    'transferencias_2025' => [
        'nome' => 'Referências de transferências — jul/2025', 'servico' => 'ctm_doi_geocoded',
        'id' => 'objectid', 'tipo' => 'ponto', 'espacial' => false, 'maximo' => 1000,
        'campos' => ['objectid', 'id', 'matricula', 'cnm', 'cns', 'municipio_cod_ibge'],
        'referencias' => ['matricula' => 'matricula', 'cnm' => 'cnm', 'cns' => 'cns'],
        'identificadores' => [], 'filtros' => ['cns' => 'cns', 'ibge' => 'municipio_cod_ibge'],
    ],
    'sigef' => [
        'nome' => 'Parcelas rurais — SIGEF', 'servico' => 'SIGEF_Atualizado',
        'aliases' => ['mosaicos_rurais'],
        'id' => 'fid', 'tipo' => 'poligono', 'espacial' => true, 'maximo' => 2000,
        'campos' => ['fid', 'registro_m', 'codigo_cns', 'parcela_co', 'codigo_imo', 'nome_area', 'municipio_', 'uf_id', 'status', 'situacao_i', 'data_aprov'],
        'referencias' => ['matricula' => 'registro_m', 'cns' => 'codigo_cns', 'parcela_sigef' => 'parcela_co', 'ccir' => 'codigo_imo'],
        'identificadores' => ['parcela_sigef' => 'parcela_co', 'ccir' => 'codigo_imo'],
        'filtros' => ['cns' => 'codigo_cns'],
    ],
    'snci' => [
        'nome' => 'Parcelas rurais — SNCI', 'servico' => 'snci_competencias_matriculas',
        'id' => 'fid', 'tipo' => 'poligono', 'espacial' => true, 'maximo' => 2000,
        'campos' => ['fid', 'matriculas', 'codigocns', 'num_certif', 'cod_imovel', 'nome_imove', 'uf_municip', 'ativo'],
        'referencias' => ['matriculas_literal' => 'matriculas', 'cns' => 'codigocns', 'certificado_snci' => 'num_certif', 'ccir' => 'cod_imovel'],
        'identificadores' => ['certificado_snci' => 'num_certif', 'ccir' => 'cod_imovel'],
        'filtros' => ['cns' => 'codigocns'],
    ],
    'competencia' => [
        'nome' => 'Circunscrições publicadas', 'servico' => 'competencia_registral',
        'id' => 'fid', 'tipo' => 'poligono', 'espacial' => true, 'maximo' => 2000,
        'campos' => ['fid', 'cartorio', 'codigo_cns', 'uf', 'comarca', 'obs', 'abrangen'],
        'referencias' => ['cns' => 'codigo_cns'], 'identificadores' => [],
        'filtros' => ['uf' => 'uf', 'cns' => 'codigo_cns'],
    ],
    'cartorios' => [
        'nome' => 'Localização dos cartórios', 'servico' => 'unid_registro_imoveis_prod_20230912_160550_v8',
        'id' => 'fid', 'tipo' => 'ponto', 'espacial' => false, 'maximo' => 2000,
        'campos' => ['fid', 'fid1', 'fid_', 'idcartorio', 'objectid'],
        'referencias' => [], 'identificadores' => [], 'filtros' => [],
    ],
    'municipios' => [
        'nome' => 'Limites municipais — IBGE', 'servico' => 'br_municipios_2022',
        'id' => 'fid', 'tipo' => 'poligono', 'espacial' => false, 'maximo' => 2000,
        'campos' => ['fid', 'cd_mun', 'nm_mun', 'sigla_uf'],
        'referencias' => [], 'identificadores' => [], 'filtros' => ['ibge' => 'cd_mun', 'uf' => 'sigla_uf'],
    ],
];

$observacoes = [];
foreach ($camadas as $chave => &$camada) {
    // Provas de 16/10: quatro camadas espaciais; competência somente por ponto.
    $camada['capacidades'] = [
        'ponto' => $camada['espacial'],
        'area' => $camada['espacial'] && $chave !== 'competencia',
        'identificador' => false,
        'continuacao' => $camada['espacial'] && $chave !== 'competencia',
    ];
    $observacoes['onr_mapa']['mapa/'.$chave] = [
        'chave' => 'onr_mapa_'.$chave, 'nome' => 'Mapa ONR — '.$camada['nome'],
        'habilitada' => $camada['espacial'],
    ];
}
unset($camada);

return [
    'ativo' => (bool) env('ONR_MAPA_ATIVO', false),
    // São limites de leitura; não habilitam geocoder, solver, documento ou acesso restrito.
    'por_pagina' => 50, 'max_paginas' => 10, 'max_camadas' => 6, 'max_ocorrencias' => 200,
    'timeout' => 8, 'deadline' => 25, 'max_bytes' => 3_000_000,
    'raio_max_metros' => 500, 'area_max_km2' => 25,
    'cursor_segundos' => 600, 'token_segundos' => 1200,
    'camadas' => $camadas, 'observacoes' => $observacoes,
];
