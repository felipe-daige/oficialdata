<?php

/*
 * Listas públicas carregadas no banco `rfb` (OFAC, ONU, ICIJ Offshore Leaks, o cadastro de
 * empregadores do MTE, a "lista suja", a PEP da CGU e as sanções da União Europeia e do Reino Unido).
 * As quatro primeiras substituem a revenda InfoSimples das fontes `ofac_sancoes`, `onu_sancoes`,
 * `icij_offshore_leaks` e `sit_trabalho_escravo` quando o provider de cada uma vira
 * `listas_publicas` (`consultas.<chave>_provider`). As três últimas só existem na base própria.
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
        // Sanções da União Europeia. O token da URL é público e igual para todos.
        'ue' => [
            'ue.xml' => env('LISTAS_UE_URL', 'https://webgate.ec.europa.eu/fsd/fsf/public/files/xmlFullSanctionsList_1_1/content?token=dG9rZW4tMjAxNw'),
        ],
        // UK Sanctions List (FCDO).
        'uk' => [
            'uk.xml' => env('LISTAS_UK_URL', 'https://sanctionslist.fcdo.gov.uk/docs/UK-Sanctions-List.xml'),
        ],
    ],

    // Página humana de cada origem, devolvida no resultado no lugar do comprovante da revenda.
    'sites' => [
        'ofac' => 'https://sanctionssearch.ofac.treas.gov/',
        'onu' => 'https://main.un.org/securitycouncil/en/content/un-sc-consolidated-list',
        'icij' => 'https://offshoreleaks.icij.org/',
        'mte_escravo' => 'https://www.gov.br/trabalho-e-emprego/pt-br/assuntos/inspecao-do-trabalho/areas-de-atuacao/cadastro_de_empregadores.pdf',
        'pep' => 'https://portaldatransparencia.gov.br/download-de-dados/pep',
        'ue' => 'https://www.sanctionsmap.eu/',
        'uk' => 'https://www.gov.uk/government/publications/the-uk-sanctions-list',
    ],

    // Abaixo disto a carga é arquivo truncado: falha e a lista anterior continua publicada.
    // Os mínimos contam LINHAS carregadas (uma por nome, não por registro da origem).
    // Medido em 28/12/2026 pelo importador: PEP 133.773, União Europeia 26.827, Reino Unido 15.069.
    'minimos' => [
        'pep' => 100000,
        'ue' => 15000,
        'uk' => 8000,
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
