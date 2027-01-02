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
        'certidao_tjms' => ['municipio'],
        'certidao_tjms_direta' => ['municipio'],
        'certidao_tjms_falencia' => ['municipio'],
        'certidao_tjms_inventarios' => ['municipio'],
        'certidao_tjsp_direta' => ['municipio'],
        'cnd_municipal' => ['municipio'],
        'cnd_municipal_direta' => ['municipio'],
        'pm_sp_licenca_bombeiros' => ['municipio', 'endereco'],
        'sivisa_sp' => ['municipio'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Quem mais lê o cadastro — sem selo na vitrine
    |--------------------------------------------------------------------------
    |
    | Razão social e UF da sede TAMBÉM vêm da consulta cadastral grátis, e os blocos de cabeçalho
    | acima explicam por que não ganham selo: o alvo quase sempre já tem a razão social, e a UF tem
    | campo na tela. Mas "não merece selo" não é "não usa" — e essa diferença custou dinheiro
    | antes: o motor dispensa a consulta cadastral quando a seleção inteira não lê nada dela
    | (`CatalogoFontesAvulsas::fontesExecutaveisPara`), e dispensar para quem lê a razão social
    | tiraria o insumo da fonte, que sairia `nao_aplicavel` DEPOIS de o cliente esperar o lote —
    | o desfecho dos lotes #653/#658.
    |
    | 🔴 **Também é MEDIDA, pelo mesmo método**: `DispensaCadastralTest` tira cada grupo de campo do
    | alvo e pergunta `aplicavelPara()`. Fonte nova que passe a depender e não seja declarada
    | quebra o teste. Quem já está em `fontes` acima não se repete aqui.
    |
    | 45 entradas medidas em 2026-11-06: 36 dependem só da razão social, 9 só da UF. A CEAT do TRT2
    | (razão social) entrou em 06/12/2026.
    |
    */
    'tambem_leem' => [
        'ccc_ie' => ['uf'],
        // CEAT do TRT2 pela estratégia própria (`CeatDiretaProvider`): a busca é pelo NOME.
        'ceat_trt_nacional_trt2' => ['razao_social'],
        'certidao_mpsp_civel' => ['razao_social'],
        'certidao_mpsp_criminal' => ['razao_social'],
        'certidao_mpt' => ['uf'],
        'certidao_mpt_direta' => ['uf'],
        'certidao_tjal_civel' => ['razao_social'],
        'certidao_tjal_criminal' => ['razao_social'],
        'certidao_tjal_falencia' => ['razao_social'],
        'certidao_tjes' => ['razao_social'],
        'certidao_tjes_civel_2g' => ['razao_social'],
        'certidao_tjes_criminal_2g' => ['razao_social'],
        'certidao_tjpa_civel' => ['razao_social'],
        'certidao_tjgo_civel_2g_pj' => ['razao_social'],
        'certidao_tjgo_criminal_2g_pj' => ['razao_social'],
        'certidao_tjms_crime_militar' => ['razao_social'],
        'certidao_tjms_criminal' => ['razao_social'],
        'certidao_tjsp_civel' => ['razao_social'],
        'certidao_tjsp_civel_direta' => ['razao_social'],
        'certidao_tjsp_criminal' => ['razao_social'],
        'certidao_tjsp_criminal_direta' => ['razao_social'],
        'certidao_tjsp_execucao_penal' => ['razao_social'],
        'certidao_tjsp_execucao_penal_direta' => ['razao_social'],
        'certidao_tjsp_falencias' => ['razao_social'],
        'certidao_tjsp_falencias_direta' => ['razao_social'],
        'certidao_tjto_civel_1g' => ['razao_social'],
        'certidao_tjto_civel_2g' => ['razao_social'],
        'certidao_tjto_criminal_1g' => ['razao_social'],
        'certidao_tjto_criminal_2g' => ['razao_social'],
        'certidao_tjto_geral_1g' => ['razao_social'],
        'certidao_tjto_geral_2g' => ['razao_social'],
        'certidao_tjto_tutela_curatela_1g' => ['razao_social'],
        'cetesb_areas_contaminadas' => ['razao_social'],
        'cnd_estadual' => ['uf'],
        'cnd_estadual_direta_mg' => ['uf'],
        'ibama_debitos' => ['razao_social'],
        'icij_offshore_leaks' => ['razao_social'],
        'jucesp_completa' => ['uf'],
        'jucesp_simplificada' => ['uf'],
        'ofac_sancoes' => ['razao_social'],
        'onu_sancoes' => ['razao_social'],
        'pesquisa_previa_bens' => ['uf'],
        'sintegra' => ['uf'],
        'tjto_sproc_historico' => ['razao_social'],
        'ue_sancoes' => ['razao_social'],
        'uk_sancoes' => ['razao_social'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Consultas em que o ALVO NÃO É O ASSUNTO
    |--------------------------------------------------------------------------
    |
    | 🔴 Aqui o cadastral não é só desnecessário: ele MENTE. O alvo do lote é quem pede a busca, e
    | quem a consulta responde é outra pessoa — o titular do telefone, o dono da placa, o cadastro
    | ligado ao e-mail, o CPF achado pelo nome. `advocacia.requisitos_alvo` já registra isso: o
    | requisito dessas quatro é o ARGUMENTO (telefone, placa, e-mail, nome), não o documento.
    |
    | Com o cadastral ligado, o lote #1081 (2026-11-06) exibiu situação cadastral ATIVA, QSA de 212
    | sócios, regime Lucro Real e endereço em Ribeirão Preto do CNPJ do escritório na linha do CPF
    | da titular do telefone — 4 de 4 lotes de busca direta por telefone estavam assim. Por isso a
    | dispensa vale também na TELA, onde para as outras fontes o cadastral permanece por ser o card
    | de situação. Ver `App\Support\Consultas\PayloadSolicitanteTelefone`, que limpa o que já foi
    | gravado.
    |
    | 🔴 AMPLIADO EM 2026-11-06 (decisão do Felipe) para as duas de REGISTRO DE IMÓVEIS. Aqui o alvo
    | não é um intermediário humano, é um VEÍCULO: a consulta é endereçada pela matrícula
    | (`imovel_matricula` + `imovel_cartorio` + `imovel_municipio` + `imovel_uf`, em
    | `advocacia.requisitos_alvo`), o assunto é o IMÓVEL, e o documento do alvo serve só para
    | pendurar o pedido numa conta. O card descrevia o escritório do usuário ao lado da matrícula de
    | um terceiro — lotes #971 e #1060. A API já as dispensava desde 2026-10-16 por
    | `api.dispensa_cadastro` (lote #976); isto alinha a TELA à mesma leitura.
    |
    | A medição que autoriza as duas entradas: nenhuma delas aparece em `fontes` nem em
    | `tambem_leem`, então o teste 🔴 do `DispensaCadastralTest` prova que não leem campo nenhum do
    | cadastro — tirar a chamada não remove insumo, só o card.
    |
    | ⚠️ AS SEIS ENTRADAS NÃO TÊM O MESMO PESO, e isto importa na hora de mexer. Só `titular_telefone`
    | era DEFEITO: o card falava de outra pessoa (#1081). As duas de matrícula eram incoerência de
    | assunto (#971/#1060). Nas outras três — `titular_email`, `confirmacao_veicular`,
    | `busca_cpf_por_nome` — a linha conserva o alvo investigado, então o card estava CORRETO, só
    | fora de assunto; dispensá-las foi decisão de produto, confirmada pelo Felipe em 2026-11-06
    | ("desliga"), e não correção de bug. Volume medido em 90 dias: 3 lotes de `busca_cpf_por_nome`,
    | 2 de `confirmacao_veicular`, 1 de `titular_email`. Religar qualquer uma é apagar a linha.
    |
    */
    'alvo_nao_e_assunto' => [
        'titular_telefone',
        'titular_email',
        'confirmacao_veicular',
        'busca_cpf_por_nome',
        'registradores_matricula',
        'registradores_certidao',
        // 07/12/2026 (Felipe): AVCB pelo endereço DIGITADO do imóvel. Mesmo caso das duas acima: o
        // assunto é o imóvel, o card cadastral descrevia a empresa do usuário (lote 1310). Não lê
        // campo do cadastro (lê `imovel_*`), então não está em `fontes` nem em `tambem_leem`.
        'avcb_imovel',
        // Situação fiscal do imóvel (07/12/2026): endereçada pela inscrição, o assunto é o imóvel.
        'situacao_fiscal_imovel',
        // Imóveis no IPTU (02/01/2027): o endereço que importa é o de cada imóvel, não o da empresa.
        'imoveis_iptu',
        // CIB do imóvel (22/12/2026): pelo CIB ou pela inscrição; a pessoa do lote é só quem pede.
        'cib_imovel',
        // Mapa da propriedade rural (24/12/2026): pelo CAR; a pessoa do lote é só quem pede.
        'mapa_propriedade',
        // Quanto vale (01/01/2027): pelo endereço; a pessoa do lote é só quem pede.
        'valor_imovel_vendas',
    ],

];
