<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Investigação completa ("Raio-X")
    |--------------------------------------------------------------------------
    |
    | Allowlist FAIL-CLOSED das fontes que o botão "Investigação completa"
    | dispara em lote sobre um alvo. SÓ entram aqui chaves que rodam apenas com
    | o DOCUMENTO do alvo — sem UF, matrícula, cartório ou qualquer input extra;
    | sem emolumento de cartório; nunca SCR; nunca dado de origem vazada.
    |
    | Chave que não está nesta lista JAMAIS entra no blast, mesmo que apareça em
    | `InvestigacaoController::EXPANSOES`. Esta lista é a única porta; o
    | resolvedor `FontesInvestigacaoCompleta` ainda exige que a fonte esteja
    | `selecionavel` para a conta (gate de 1º depósito, pausa, tipo de pessoa).
    |
    */
    'raio_x_fontes' => [
        'PF' => [
            'cadastro_pf',
            'investigativa_cpf',
            'cadastro_quod',
            'participacao_societaria',
            'credito_score_pf',
            'renda_presumida',
            'serasa',
        ],
        'PJ' => [
            'cadastro',
            'participacao_societaria',
            'credito_score_pj',
            'sintegra',
            'serasa',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | "Adicionar mais" — extras opt-in do Raio-X
    |--------------------------------------------------------------------------
    |
    | Allowlist ORDENADA e FAIL-CLOSED dos extras que o usuário pode MARCAR para
    | complementar a investigação completa. A ordem aqui é a ordem na tela.
    | Vazia => nenhum extra (fora o item sintético "Busca processual nacional",
    | que é injetado à parte, sob gate). O resolvedor ainda aplica o filtro
    | blast-safe (selecionável, sem requisito extra, sem emolumento/orçamento).
    | Semente curada — Felipe ajusta sem deploy.
    |
    */
    'raio_x_opcionais' => [
        'PF' => [
            'protestos',
            'improbidade',
            'ceis',
            'cgu_cnc',
        ],
        'PJ' => [
            'protestos',
            'ceis',
            'cnep',
            'cgu_cnc',
        ],
    ],
];
