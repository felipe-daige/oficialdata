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
    | 🔴 **A UF da sede também fica de fora, e desde 2026-11-04 por decisão do dono do produto.**
    | Ela TEM campo na tela: "Onde consultar" traz a UF em todo alvo, e a CND Estadual exige a
    | seleção de estados no seletor multi-UF (`CndEstadualMultiUf::CHAVES`) antes de deixar
    | comprar. Selo que avisa de um dado que o formulário já pede é ruído — e nas duas CNDs
    | estaduais ele MENTIA: com elas na seleção o cadastral é dispensado
    | (`CatalogoFontesAvulsas::fontesExecutaveisPara`), então a frase "buscamos na Receita antes"
    | descrevia uma busca que não acontece. Saíram daqui as 7 que dependiam só de UF:
    | `cnd_estadual`, `cnd_estadual_direta_mg`, `certidao_mpt`, `jucesp_completa`,
    | `jucesp_simplificada`, `pesquisa_previa_bens` e `sintegra`. Quem depende de MUNICÍPIO
    | continua marcado: ali o campo é opcional na tela e a busca grátis acontece de verdade.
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
        // artigo solto produzia "depende de o município da sede".
        //
        // 🔴 A UF saiu da frase junto com as fontes que dependiam só dela (ver o bloco acima): o
        // grupo nomeia agora apenas o município, que é o dado sem campo obrigatório na tela.
        'municipio' => 'do município da sede',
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
        // Os caminhos DIRETOS medem igual aos de revenda — mesma pergunta, mesmo município da
        // sede. Faltavam desde que foram ligados: o card do caminho próprio saía sem selo.
        'ceat_trt_digital_direta' => ['municipio'],
        'ceat_trt_direta' => ['municipio'],
        'certidao_tjba_civel' => ['municipio'],
        'certidao_tjba_criminal' => ['municipio'],
        'certidao_tjba_criminal_2g' => ['municipio'],
        'certidao_tjba_falencia' => ['municipio'],
        'certidao_tjba_juizado_civel' => ['municipio'],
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
        // 🔴 `certidao_tjrs_folha_corrida` e `certidao_tjrs_criminal` SAÍRAM: desde a medição de
        // PF do TJRS elas aceitam somente CPF, e o endereço da sede só é exigido de PJ
        // (`TjrsDistribuicaoFonteBase::faltando`). Selo de "cadastro do CNPJ" em card que não
        // consulta CNPJ nenhum avisa do que não existe.
        'certidao_tjsc' => ['municipio'],
        'certidao_tjsp' => ['municipio'],
        'certidao_tjsp_civel_2grau' => ['municipio'],
        'certidao_tjsp_civel_2grau_direta' => ['municipio'],
        'certidao_tjsp_criminal_eproc' => ['municipio'],
        'certidao_tjsp_criminal_eproc_direta' => ['municipio'],
        'certidao_tjsp_direta' => ['municipio'],
        'cnd_municipal' => ['municipio'],
        'pm_sp_licenca_bombeiros' => ['municipio', 'endereco'],
        'sivisa_sp' => ['municipio'],
    ],

];
