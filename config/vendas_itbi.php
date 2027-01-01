<?php

/*
 * Vendas de apartamentos publicadas pelas prefeituras no ITBI, carregadas no banco `rfb` por
 * `vendas-itbi:sync`. Respondem "quanto vale" pelo preço das vendas do próprio prédio.
 * Regra, medição e limites: docs/produtos/quanto-vale.md
 */
return [
    'cidades' => [
        'sao_paulo' => [
            'nome' => 'São Paulo', 'uf' => 'SP',
            'origem' => 'https://prefeitura.sp.gov.br/web/fazenda/w/acesso_a_informacao/31501',
            'minimo' => 60000,
            // Faixa medida em 01/01/2027: fica entre estes fatores do valor central em cerca de 70% das vendas.
            'faixa' => [0.86, 1.21],
            'valor' => 'declarado na compra',
            'area' => 'área construída do IPTU, que inclui a parte das áreas comuns',
        ],
        'belo_horizonte' => [
            'nome' => 'Belo Horizonte', 'uf' => 'MG',
            'origem' => 'https://ckan.pbh.gov.br/dataset/0e13bf71-5355-47ce-8607-966413b08c0a',
            'api' => 'https://ckan.pbh.gov.br/api/3/action/package_show?id=0e13bf71-5355-47ce-8607-966413b08c0a',
            'arquivos' => 15,
            'minimo' => 12000,
            'faixa' => [0.91, 1.21],
            'valor' => 'declarado na compra',
            'area' => 'área construída do IPTU',
        ],
        'porto_alegre' => [
            'nome' => 'Porto Alegre', 'uf' => 'RS',
            'origem' => 'https://dadosabertos.poa.br/dataset/dd8ee5be-06f4-4107-a3bf-5e15aebba6c1',
            'api' => 'https://dadosabertos.poa.br/api/3/action/package_show?id=dd8ee5be-06f4-4107-a3bf-5e15aebba6c1',
            'arquivos' => 2,
            'minimo' => 9000,
            'faixa' => [0.85, 1.20],
            'valor' => 'avaliado pela prefeitura para o imposto',
            'area' => 'área privativa',
        ],
    ],

    // Só vendas do mesmo prédio, dos últimos 12 meses, com área parecida. Abaixo do mínimo, não há preço.
    'meses' => 12,
    'tolerancia_area' => 0.15,
    'minimo_vendas' => 3,
    'maximo_vendas' => 40,

    'timeout' => (int) env('VENDAS_ITBI_TIMEOUT', 600),
    'espera_retentativa_ms' => 2000,
    'diretorio' => env('VENDAS_ITBI_DIRETORIO', storage_path('app/private/vendas-itbi')),
];
