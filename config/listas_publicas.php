<?php

/*
 * Listas públicas carregadas no banco `rfb` (OFAC, ONU, ICIJ Offshore Leaks e o cadastro de
 * empregadores do MTE, a "lista suja"). Substituem a revenda InfoSimples das fontes
 * `ofac_sancoes`, `onu_sancoes`, `icij_offshore_leaks` e `sit_trabalho_escravo` quando o provider
 * de cada uma vira `listas_publicas` (`consultas.<chave>_provider`).
 *
 * Carga: `php artisan listas:sync {lista?}`. Spec: docs/plataforma/camada-consultas/listas-publicas.md
 */
return [
    'origens' => [
        'ofac' => [
            'SDN.CSV' => env('LISTAS_OFAC_SDN_URL', 'https://sanctionslistservice.ofac.treas.gov/api/PublicationPreview/exports/SDN.CSV'),
            'ALT.CSV' => env('LISTAS_OFAC_ALT_URL', 'https://sanctionslistservice.ofac.treas.gov/api/PublicationPreview/exports/ALT.CSV'),
            'ADD.CSV' => env('LISTAS_OFAC_ADD_URL', 'https://sanctionslistservice.ofac.treas.gov/api/PublicationPreview/exports/ADD.CSV'),
        ],
        'onu' => [
            'consolidated.xml' => env('LISTAS_ONU_URL', 'https://scsanctions.un.org/resources/xml/en/consolidated.xml'),
        ],
        'icij' => [
            'full-oldb.zip' => env('LISTAS_ICIJ_URL', 'https://offshoreleaks-data.icij.org/offshoreleaks/csv/full-oldb.LATEST.zip'),
        ],
        'mte_escravo' => [
            'cadastro_de_empregadores.pdf' => env('LISTAS_MTE_ESCRAVO_URL', 'https://www.gov.br/trabalho-e-emprego/pt-br/assuntos/inspecao-do-trabalho/areas-de-atuacao/cadastro_de_empregadores.pdf'),
        ],
        // Pessoas Expostas Politicamente (CGU). Um zip por mês; `{AAAAMM}` é o último publicado.
        'pep' => [
            'pep.zip' => env('LISTAS_PEP_URL', 'https://portaldatransparencia.gov.br/download-de-dados/pep/{AAAAMM}'),
        ],
    ],

    // Página humana de cada origem, devolvida no resultado no lugar do comprovante da revenda.
    'sites' => [
        'ofac' => 'https://sanctionssearch.ofac.treas.gov/',
        'onu' => 'https://main.un.org/securitycouncil/en/content/un-sc-consolidated-list',
        'icij' => 'https://offshoreleaks.icij.org/',
        'mte_escravo' => 'https://www.gov.br/trabalho-e-emprego/pt-br/assuntos/inspecao-do-trabalho/areas-de-atuacao/cadastro_de_empregadores.pdf',
        'pep' => 'https://portaldatransparencia.gov.br/download-de-dados/pep',
    ],

    // Abaixo disto a carga é arquivo truncado: falha e a lista anterior continua publicada.
    // Medido em 28/12/2026: PEP com 133.773 linhas.
    'minimos' => [
        'pep' => 50000,
        'ue' => 3000,
        'uk' => 3000,
    ],

    'download' => [
        'timeout' => (int) env('LISTAS_DOWNLOAD_TIMEOUT', 600),
    ],

    'trabalho' => [
        'diretorio' => env('LISTAS_DIRETORIO', storage_path('app/private/listas-publicas')),
    ],

    // O PDF do MTE tem ~500 linhas (07/12/2026). Menos que isto é layout novo que o leitor não
    // entende: a carga falha e a lista anterior continua publicada.
    'mte_escravo' => [
        'minimo_linhas' => (int) env('LISTAS_MTE_ESCRAVO_MINIMO_LINHAS', 50),
    ],

    'busca' => [
        // Corte da correspondência por nome (0..100, Jaccard das palavras significativas). 50 aceita
        // "JOSE SILVA" para "JOSE DA SILVA SANTOS FILHO" e recusa "SILVA" sozinho contra o mesmo nome.
        'score_minimo' => (int) env('LISTAS_SCORE_MINIMO', 50),
        // Teto de candidatos lidos do banco antes de pontuar; protege nome muito comum no ICIJ.
        'candidatos' => (int) env('LISTAS_CANDIDATOS', 5000),
    ],
];
