<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Consultas que dependem do cadastro da Receita
    |--------------------------------------------------------------------------
    |
    | Quais consultas leem, do cadastro do CNPJ na Receita Federal, um dado que o usuário quase
    | nunca tem à mão — e que por isso o motor busca de graça (minhareceita, R$ 0) ANTES de rodar a
    | fonte. É o que a vitrine marca no cabeçalho do card com o selo "Receita".
    |
    | 🔴 **A lista é MEDIDA, não opinada.** `DadosDaReceitaCoberturaTest` remove cada grupo de campo
    | do alvo e pergunta `aplicavelPara()`: o que reprovar sem o campo depende dele. Fonte nova que
    | passe a depender e não seja declarada aqui **quebra o teste**, em vez de sair vendida sem
    | aviso — é o mesmo contrato do `config/orgaos.php` com o `MarcaOrgaoCoberturaTest`.
    |
    | ⚠️ **Razão social fica de fora de propósito.** Ela também vem da RFB, e ~19 outras consultas
    | dependem só dela (as certidões do TJSP, TJAL, MPSP, TRF3, IBAMA, OFAC, ONU). Mas o alvo quase
    | sempre já a tem — digitada no cadastro ou importada do XML/EFD —, então ali a busca à Receita
    | raramente acontece de verdade: o selo apareceria em metade da vitrine sem corresponder a nada.
    | Um selo que está em todo lugar não avisa nada.
    |
    | ⚠️ **`comarca` entra vazia na medição**, que é como ela chega na prática — "onde consultar" é
    | escolha opcional e ninguém digita a comarca da sede. Com comarca preenchida, as certidões do
    | TJMG se satisfazem com ela e a dependência do município sumiria da lista, deixando sem selo
    | justamente o card de quem não preencheu.
    |
    */

    /**
     * Frase de cada grupo, usada no tooltip do selo. Sempre no MESMO tom: o que a consulta precisa,
     * não o que nós fazemos por baixo.
     */
    'grupos' => [
        // Já CONTRAÍDAS ("do", não "de o"): a frase do selo é montada como "depende {frase}", e o
        // artigo solto produzia "depende de o município e a UF da sede".
        'municipio' => 'do município e da UF da sede',
        'endereco' => 'do endereço da sede (município, logradouro e número)',
        'abertura' => 'da data de abertura da empresa',
    ],

    /**
     * chave da fonte => grupos de que ela depende. Ordem alfabética, como o teste devolve.
     *
     * `endereco` implica `municipio` na frase (quem precisa do logradouro precisa da cidade), mas
     * os dois ficam declarados porque a medição encontrou os dois — quem resume é a exibição.
     */
    'fontes' => [
        'bcb_valores_receber' => ['abertura'],
        'ceat_trt' => ['municipio'],
        'ceat_trt_digital' => ['municipio'],
        'certidao_mpt' => ['municipio'],
        'certidao_tjmg_civel' => ['municipio'],
        'certidao_tjmg_criminal' => ['municipio'],
        'certidao_tjrj_civel' => ['municipio'],
        'certidao_tjrj_falencia' => ['municipio'],
        'certidao_tjrj_criminal' => ['municipio'],
        'certidao_tjrj_fazendaria' => ['municipio'],
        'certidao_tjrs_civel' => ['endereco'],
        'certidao_tjrs_falencia' => ['endereco'],
        'certidao_tjrs_familia' => ['endereco'],
        'certidao_tjrs_orfanologica' => ['endereco'],
        'certidao_tjrs_insolvencia' => ['endereco'],
        'certidao_tjrs_execucao_patrimonial' => ['endereco'],
        'certidao_tjrs_execucao_fiscal' => ['endereco'],
        'certidao_tjrs_folha_corrida' => ['endereco'],
        'certidao_tjrs_criminal' => ['endereco'],
        'certidao_tjsc' => ['municipio'],
        'certidao_tjsp' => ['municipio'],
        'certidao_tjsp_civel_2grau' => ['municipio'],
        'certidao_tjsp_criminal_eproc' => ['municipio'],
        'cnd_estadual' => ['municipio'],
        'cnd_estadual_direta_mg' => ['municipio'],
        'cnd_municipal' => ['municipio'],
        'jucesp_completa' => ['municipio'],
        'jucesp_simplificada' => ['municipio'],
        'pesquisa_previa_bens' => ['municipio'],
        'pm_sp_licenca_bombeiros' => ['municipio', 'endereco'],
        'sintegra' => ['municipio'],
        'sivisa_sp' => ['municipio'],
    ],

];
