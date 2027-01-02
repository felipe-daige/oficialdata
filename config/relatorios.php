<?php

/*
|--------------------------------------------------------------------------
| Relatórios vendáveis — R1, relatório de pessoa ou empresa
|--------------------------------------------------------------------------
|
| Spec: docs/produtos/relatorios/r1-pessoa-empresa.md. O relatório é um PEDIDO pago uma vez
| (`relatorio_pedidos`) que abre lotes de consulta comuns a R$ 0 — o motor de consultas continua
| sendo o único que fala com a origem.
|
| ⚠️ Toda chave de fonte daqui passa pelo `chavesDisponiveis()` do catálogo na hora de compor:
| fonte pausada, despublicada ou fora do ar sai do pedido e aparece no PDF como "não consultada",
| sem acender o semáforo. Listar aqui não liga fonte nenhuma.
*/

return [

    // R$ por relatório. Ausência de valor é custo desconhecido, nunca custo gratuito.
    // Preencher após apurar tokens/tarifa, infraestrutura e retenção; acordos antigos preservados.
    'reserva_operacional' => [],

    'credito_completo' => ['fontes' => ['serasa', 'quod_restritivo_acoes', 'protestos']],

    'terra' => [
        'contas' => array_values(array_filter(array_map('intval', explode(',', (string) env('RELATORIO_TERRA_CONTAS', ''))), fn (int $id) => $id > 0)),
        'adicional' => (float) env('RELATORIO_TERRA_ADICIONAL', 0),
    ],

    'arrendar' => [
        'contas' => array_values(array_filter(array_map('intval', explode(',', (string) env('RELATORIO_ARRENDAR_CONTAS', ''))), fn (int $id) => $id > 0)),
        'adicional' => (float) env('RELATORIO_ARRENDAR_ADICIONAL', 0),
    ],

    'garantia' => [
        'contas' => array_values(array_filter(array_map('intval', explode(',', (string) env('RELATORIO_GARANTIA_CONTAS', ''))), fn (int $id) => $id > 0)),
        'adicional' => (float) env('RELATORIO_GARANTIA_ADICIONAL', 0),
    ],

    // Cada produto tem gate independente; lançamento restrito aos administradores.
    'liberado_para' => env('RELATORIOS_LIBERADO_PARA', 'admin'),

    // Preço do plano Gratuito. Planos pagos aplicam `margem_avulsa` (mesmo % das consultas).
    'completo' => [
        'liberado_para' => env('RELATORIOS_COMPLETO_LIBERADO_PARA', 'admin'),
        'composicao' => [
            'identificacao' => ['PF' => ['cadastro_quod'], 'PJ' => ['cadastro_quod']],
            'credito' => ['PF' => ['credito_score_pf', 'renda_presumida'], 'PJ' => ['credito_score_pj']],
        ],
    ],

    /*
    | Conhecer Empresa e Conhecer Pessoa: modelo do R1 (pedido `essencial` com
    | `composicao.opcoes.modelo = conhecer`). Portão próprio: `ninguem`, `admin`, `estudio`
    | (quem abre o Estúdio, padrão) ou `todos`.
    */
    'conhecer' => [
        'liberado_para' => env('RELATORIOS_CONHECER_LIBERADO_PARA', 'estudio'),
        'precos' => ['base' => 39.00, 'credito' => 15.00],
        'credito' => ['PF' => ['credito_score_pf', 'renda_presumida'], 'PJ' => ['credito_score_pj']],
        // Processos no Brasil todo: R$ que um relatório pode gastar neles, pedidos que procuram ao mesmo tempo e
        // páginas lidas por tribunal (só nos que não cobram por página).
        'teto_tribunais' => (float) env('RELATORIOS_CONHECER_TETO_TRIBUNAIS', 3.00),
        'ao_mesmo_tempo' => (int) env('RELATORIOS_CONHECER_AO_MESMO_TEMPO', 2),
        'paginas_por_tribunal' => 5,
        // Vários alvos num pedido: quantos cabem, e quantos relatórios de grupo andam ao mesmo tempo no sistema.
        'max_alvos' => 50,
        'grupo_em_andamento' => (int) env('RELATORIOS_CONHECER_GRUPO_EM_ANDAMENTO', 4),
    ],

    'aprofundamento' => ['preco_empresa' => 9.90, 'max_empresas' => 5],

    'bens' => [
        'liberado_para' => env('RELATORIOS_BENS_LIBERADO_PARA', 'admin'),
        'precos' => ['base' => 49.00, 'empresa_extra' => 9.90],
        'empresas_inclusas' => 5, 'empresas_max' => 20, 'sigef_detalhes_max' => 10,
        'fontes' => ['spu_dados_imoveis', 'spu_certidao_imoveis', 'sigef_parcelas', 'inpi_marcas_titular', 'bcb_valores_receber', 'participacao_societaria', 'jucesp_nire_socio', 'pgfn_devedores'],
        'fontes_empresas' => ['spu_dados_imoveis', 'sigef_parcelas', 'inpi_marcas_titular'],
    ],

    /*
    | R4 — Relatório do inquilino (docs/produtos/relatorios/r4-inquilino.md). Só admin no lançamento,
    | independente do R1. Bureau de crédito ACENDE o parecer (contrato licenciado, §3.1).
    */
    'inquilino' => [
        'liberado_para' => env('RELATORIOS_INQUILINO_LIBERADO_PARA', 'admin'),
        'precos' => ['PF' => 29.00, 'PJ' => 39.00, 'uf_extra' => 9.90,
            // Fiador (05/12/2026): R$ 39 no Gratuito, mais o emolumento cotado da matrícula do imóvel dele.
            'fiador' => (float) env('RELATORIOS_INQUILINO_FIADOR_PRECO', 39.00)],
        // Fiador opcional, com o imóvel conferido na matrícula. `admin` no lançamento; `todos` abre a
        // tela, a API e o "Posso alugar?" da Ficha. Teto que o relatório espera pela matrícula dele.
        'fiador' => [
            'liberado_para' => env('RELATORIOS_INQUILINO_FIADOR_LIBERADO_PARA', 'admin'),
            'timeout_documento_min' => (int) env('RELATORIOS_INQUILINO_FIADOR_TIMEOUT_MIN', 60),
        ],
        'renda_minima_multiplo' => 3,
        'aluguel_max' => 1000000,
        'finalidade_padrao' => 'Análise cadastral e de crédito para locação de imóvel',
        // Faixa do score (§5). O #49 devolve texto às vezes ("REGULAR"); o #88 só o número (0–1000).
        // O texto da origem prevalece; sem ele, o número decide (decisão de 2026-10-07).
        'score' => [
            'faixas_alto_risco' => ['Baixo', 'Ruim'],
            'faixas_intermediarias' => ['Regular', 'Médio'],
            'alto_risco_ate' => 300,
            'intermediario_ate' => 500,
        ],
        // Detector de locação: trechos SEM acento e em minúsculas, procurados em classe + assunto.
        'detector_locacao' => ['despejo', 'locacao', 'alugue', 'renovatoria'],
        'composicao' => [
            'identificacao' => ['PF' => ['cadastro_quod'], 'PJ' => ['cadastro', 'cadastro_quod']],
            'credito' => [
                'PF' => ['credito_score_pf', 'cheque_sem_fundo', 'renda_presumida'],
                'PJ' => ['credito_score_pj', 'cheque_sem_fundo', 'restricoes_socios_pj'],
            ],
            'dividas' => ['cadin_nacional', 'pgfn_devedores'],
            'trabalhista' => ['PF' => [], 'PJ' => ['cndt']],
        ],
    ],

    /*
    | R2 — Compra de imóvel (docs/produtos/relatorios/r2-compra-imovel.md). Só admin no lançamento.
    | Preço do Gratuito; planos pagos levam a mesma `margem_avulsa` do R1, só na parte nossa — o
    | emolumento da matrícula é repasse puro (cortesia nunca cobre cartório).
    */
    'imovel' => [
        'liberado_para' => env('RELATORIOS_IMOVEL_LIBERADO_PARA', 'admin'),
        'precos' => [
            'base' => (float) env('RELATORIOS_IMOVEL_PRECO', 129.00),
            'vendedor_extra' => (float) env('RELATORIOS_IMOVEL_VENDEDOR_EXTRA', 29.00),
            // "Pronto para anunciar": versão leve, sem extra por dono (Felipe, 01/12/2026).
            'anunciar' => (float) env('RELATORIOS_IMOVEL_ANUNCIAR_PRECO', 59.00),
            // Kit da escritura (Felipe, 07/12/2026): R$ 99 + cartório; vendedor extra pelo `vendedor_extra`.
            'escritura' => (float) env('RELATORIOS_IMOVEL_ESCRITURA_PRECO', 99.00),
            // Vigia até a escritura (Felipe, 07 e 08/12/2026): R$ 49 + R$ 19 por vendedor extra + a matrícula
            // do início e a da véspera, só o cartório.
            'vigia' => (float) env('RELATORIOS_IMOVEL_VIGIA_PRECO', 49.00),
            'vigia_vendedor_extra' => (float) env('RELATORIOS_IMOVEL_VIGIA_VENDEDOR_EXTRA', 19.00),
            // Meu imóvel está regular? (Felipe, 22/12/2026): R$ 59 + a matrícula, só o cartório.
            'regular' => (float) env('RELATORIOS_IMOVEL_REGULAR_PRECO', 59.00),
        ],
        // Vigia: data da escritura de hoje + `dias_min` a hoje + `dias_max` (São Paulo); rodada a cada
        // `intervalo_dias`, pulada se cair a menos de `folga_vespera_dias` da véspera (que já faz a final);
        // véspera = último dia útil antes da escritura, às `hora_vespera`; rodada com fonte fora repete no
        // dia seguinte até `repeticoes_falha` vezes.
        'vigia' => [
            'dias_min' => 3,
            'dias_max' => 60,
            'intervalo_dias' => 7,
            'folga_vespera_dias' => 3,
            'hora_vespera' => 7,
            'repeticoes_falha' => 2,
            // Processos do Vigia ALÉM de `relatorios.tj.{UF}.processos` e `relatorios.trf_processos` (20/12/2026).
            // 🔴 Mapa separado porque aqueles dois são escopo e preço de R1 a R4: acrescentar fonte lá mudaria os
            // quatro sem ninguém pedir. Lido só por `ComposicaoImovel::processosVigia`, a mesma conta da execução,
            // do orçamento, da cobertura prometida e do mapa da Ficha (`mapaVigia`).
            // Regras: 1º e 2º grau sempre em consultas separadas; fonte própria do tribunal sem prova para o tipo
            // de pessoa (`varredura_judicial.fontes.{chave}.pessoas`) fica fora para esse tipo; o PDPJ desta lista é
            // reserva e entra só no grau que nenhuma fonte própria cobre (`advocacia.pdpj_ao_lado_da_propria` à
            // parte: lá entra sempre). Ex.: TJRN para empresa pelo PJe, para CPF pelo PDPJ (o PJe mascara o CPF).
            // Fora daqui, e por quê: `tjro_pje_primeiro_grau` e `trf5_pje_primeiro_grau` só abrem por número;
            // `trf1_pje_segundo_grau` está em `advocacia.fontes_em_manutencao` (403 ao nosso servidor).
            'processos' => [
                'AL' => ['pdpj_processos_tjal_g1', 'pdpj_processos_tjal_g2'],
                'AP' => ['tjap_pje_primeiro_grau', 'tjap_pje_segundo_grau'],
                'ES' => ['pdpj_processos_tjes_g1', 'pdpj_processos_tjes_g2'],
                'MA' => ['tjma_pje_primeiro_grau', 'tjma_pje_segundo_grau'],
                // Por grau, como na tela e na API; a combinada `tjmt_processos` é só da busca nacional.
                'MT' => ['tjmt_processos_primeiro_grau', 'tjmt_processos_segundo_grau'],
                'PA' => ['tjpa_processos_primeiro_grau', 'pdpj_processos_tjpa_g1', 'pdpj_processos_tjpa_g2'],
                'PB' => ['tjpb_pje_primeiro_grau', 'pdpj_processos_tjpb_g1', 'pdpj_processos_tjpb_g2'],
                'PE' => ['tjpe_pje_primeiro_grau', 'tjpe_pje_segundo_grau'],
                'PI' => ['pdpj_processos_tjpi_g1', 'pdpj_processos_tjpi_g2'],
                'RN' => ['tjrn_pje_primeiro_grau', 'tjrn_pje_segundo_grau', 'pdpj_processos_tjrn_g1', 'pdpj_processos_tjrn_g2'],
                'RO' => ['pdpj_processos_tjro_g1', 'tjro_pje_segundo_grau'],
                'RR' => ['tjrr_projudi_primeiro_grau', 'pdpj_processos_tjrr_g1', 'pdpj_processos_tjrr_g2'],
                'RS' => ['pdpj_processos_tjrs_g1', 'pdpj_processos_tjrs_g2'],
            ],
            // Justiça Federal da região onde `relatorios.trf_processos` não chega (lá: TRF4 no PR, SC e RS; TRF6 em MG).
            'trf_processos' => array_merge(
                array_fill_keys(['AC', 'AM', 'AP', 'BA', 'DF', 'GO', 'MA', 'MT', 'PA', 'PI', 'RO', 'RR', 'TO'],
                    ['trf1_pje_primeiro_grau', 'pdpj_processos_trf1_g2']),
                [
                    'RJ' => ['trf2_eproc_rj_primeiro_grau', 'trf2_eproc_segundo_grau', 'pdpj_processos_trf2_g1', 'pdpj_processos_trf2_g2'],
                    'ES' => ['trf2_eproc_es_primeiro_grau', 'trf2_eproc_segundo_grau', 'pdpj_processos_trf2_g1', 'pdpj_processos_trf2_g2'],
                ],
                array_fill_keys(['SP', 'MS'], ['trf3_pje_primeiro_grau', 'trf3_pje_segundo_grau', 'pdpj_processos_trf3_g1', 'pdpj_processos_trf3_g2']),
                array_fill_keys(['AL', 'CE', 'PB', 'PE', 'RN', 'SE'], ['pdpj_processos_trf5_g1', 'trf5_pje_segundo_grau']),
            ),
        ],
        // Kit da escritura: o inteiro teor leva ~4 h úteis no portal. Enquanto estiver em emissão, o
        // pedido espera até este teto antes de ir para a conferência.
        'escritura' => [
            'timeout_documento_horas' => (int) env('RELATORIOS_IMOVEL_ESCRITURA_TIMEOUT_HORAS', 72),
            // Ônus no kit: desligado até existir devolução do emolumento do ônus por ato (ônus recusado
            // sem pagar, custo pago fora do teto da compensação e conferência). Sem esta chave, o kit
            // passaria a vender o ônus sozinho no dia em que o catálogo o liberasse.
            'onus' => false,
            // Cíveis do TJ que só o Kit soma à de `tj.{UF}.certidoes.civel` (UF => chaves), declaradas à mão
            // porque `tj.*` é a composição de R1, R3 e R4: entrar lá mudaria escopo e preço deles. Passam pelo
            // catálogo e, no CPF, pelos dados que o vendedor informou (`ComposicaoImovel::civelEscritura`).
            // MT: as duas do SEC (1º e 2º grau) pedem só CPF e nascimento. DF: a cível do NUCER, que no CPF
            // pede o nome; acesa desde a prova real da PF (22/12/2026, `advocacia.fontes_pf_liberadas`).
            'civel' => [
                'MT' => ['certidao_tjmt_civel', 'certidao_tjmt_civel_2g'],
                'DF' => ['certidao_tjdft_civel'],
                'SC' => ['certidao_tjsc_civel_1g', 'certidao_tjsc_civel_2g'],
                // ES (31/12/2026): 1ª e 2ª instância, com nome e nome da mãe (`ComposicaoImovel::DADOS_EXTRAS_KIT`).
                'ES' => ['certidao_tjes', 'certidao_tjes_civel_2g'],
                'PA' => ['certidao_tjpa_civel'],
            ],
        ],
        'vendedores_extra_max' => 3,
        // Posso comprar? (14/12/2026, opção A do Felipe): co-dono e cônjuge que a matrícula mostra entram no
        // preço, até este teto somado aos vendedores extras informados; processos dos ônus, até o outro teto.
        // `processos_onus_timeout_min`: depois disso o relatório segue sem o processo que não respondeu.
        'pessoas_matricula_max' => 3,
        'processos_onus_max' => 5,
        'processos_onus_timeout_min' => 20,
        // Custo de origem de um processo lido pelo número, no pior caso, para o piso do preço.
        'custo_processo_onus' => 0.30,
        'donos_anteriores_anos' => 5,
        'donos_anteriores_max' => 2,
        // Teto da espera pelo PDF da visualização (sai em minutos; o portal às vezes demora).
        'timeout_documento_min' => (int) env('RELATORIOS_IMOVEL_TIMEOUT_DOCUMENTO_MIN', 60),
        'finalidade_padrao' => 'Análise para compra de imóvel (due diligence imobiliária)',
        // Modo `anunciar`: quem pede é o dono (ou autorizado), não um comprador.
        'finalidade_anunciar' => 'Análise para anunciar imóvel à venda',
        'finalidade_escritura' => 'Documentos para a escritura de compra e venda de imóvel',
        'finalidade_vigia' => 'Acompanhamento do vendedor até a escritura de compra e venda de imóvel',
        // Modo `regular`: quem pede é o dono (ou autorizado) conferindo o próprio imóvel.
        'finalidade_regular' => 'Conferência da regularidade cadastral e registral do imóvel',
        // Certidões que a escritura e o banco pedem do vendedor e que a composição do R1 Essencial
        // só traz para PJ: estadual (dívida ativa do estado alcança a venda, CTN art. 185),
        // criminal federal e CEAT do TRT da UF do imóvel. Rodam no lote da UF do imóvel.
        'vendedor_extras' => [
            'PF' => ['cnd_estadual', 'certidao_trf_criminal', 'ceat_trt'],
            'PJ' => [],
        ],
        // Endereçadas por `sql` (contribuinte do IPTU). `svma_certidao_ambiental` fica FORA: taxa
        // da prefeitura e prazo de balcão.
        'prefeitura_sp' => [
            'geosampa_tombamento', 'geosampa_desapropriacao', 'geosampa_melhoramento_viario',
            'geosampa_areas_contaminadas', 'geosampa_imovel_notificado', 'pref_sp_valor_referencia',
            'pref_sp_multas_unai',
        ],
    ],

    'precos' => [
        'completo' => (float) env('RELATORIOS_PRECO_COMPLETO', 69.00),
        'essencial' => (float) env('RELATORIOS_PRECO_ESSENCIAL', 39.00),
        'uf_extra' => (float) env('RELATORIOS_PRECO_UF_EXTRA', 9.90),
    ],

    // Teto de páginas buscadas por tribunal na etapa de processos. Acima, o relatório declara
    // "há mais N páginas" e o cliente compra o resto à parte (`ExpansaoPaginasService`).
    'paginas_max_por_tribunal' => (int) env('RELATORIOS_PAGINAS_MAX', 20),

    /*
     * Anexos do PDF (documentos oficiais originais juntados ao fim, AnexosPdf).
     * `limite_paginas`: fonte cujo documento é uma lista pública inteira, não um documento SOBRE o
     * alvo, entra só com as primeiras páginas (cabeçalho e data); a íntegra fica em Meus Arquivos.
     * O SIT é o cadastro inteiro do governo: 40 páginas de outros empregadores (2026-10-07).
     * `por_ultimo`: grupos sem fé pública (prints das pesquisas processuais) vão depois das certidões.
     */
    'anexos' => [
        'limite_paginas' => [
            'sit_trabalho_escravo' => 1,
        ],
        'por_ultimo' => ['processos'],
    ],

    // Etapas aguardam execução, emissão e retornos diferidos; tempo decorrido não fecha o PDF.
    // Intervalo do job que espera os lotes de cada etapa.
    'espera_segundos' => (int) env('RELATORIOS_ESPERA_SEGUNDOS', 15),

    // Teto de pedidos à base privada por hora, no sistema inteiro. Passou: a etapa espera.
    'skynet_por_hora' => (int) env('RELATORIOS_SKYNET_POR_HORA', 20),

    // Rótulo da base privada no PDF e na tela. Nunca o nome do fornecedor.
    'rotulo_base_privada' => 'Base privada · indício',

    /*
    | Composição do Essencial (§4 da spec). Chaves VENDIDAS: o `CaminhoDiretoResolver` troca pelo
    | robô próprio quando existe.
    */
    'composicao' => [
        'identificacao' => [
            'PJ' => ['cadastro'],
            'PF' => ['investigativa_cpf', 'participacao_societaria'],
        ],
        // Confirmação da Receita para CPF, depois que a base privada deu a data de nascimento.
        'confirmacao_pf' => ['cadastro_pf'],
        'busca_por_nome' => 'busca_cpf_por_nome',
        'federais' => [
            'PJ' => ['cnd_federal', 'crf_fgts', 'cndt', 'certidao_trf', 'certidao_stj', 'certidao_mpf', 'ceat_trt'],
            'PF' => ['cnd_federal', 'cndt', 'certidao_trf', 'certidao_stj', 'certidao_mpf'],
        ],
        'estaduais' => [
            'PJ' => ['cnd_estadual', 'cnd_municipal'],
            'PF' => [],
        ],
        // Os relatórios usam somente a consulta nacional com datas.
        'protestos' => ['protestos'],
        // CADIN Nacional (Sollos, R$ 0,19) ao lado da lista da PGFN: os dados abertos não publicam
        // dívida negociada, o CADIN publica (Fase A, 2026-10-07 — docs/provedores/sollos/novas-fontes.md).
        'dividas' => [
            'PJ' => ['pgfn_devedores', 'cadin_nacional'],
            'PF' => ['pgfn_devedores', 'cadin_nacional'],
        ],
        'sancoes' => [
            'PJ' => ['ceis', 'cnep', 'improbidade', 'sit_trabalho_escravo', 'ofac_sancoes', 'onu_sancoes'],
            'PF' => ['ceis', 'cnep', 'improbidade', 'ofac_sancoes', 'onu_sancoes'],
        ],
    ],

    /*
    | UF → fontes incluídas no relatório, filtradas a cada pedido por `chavesDisponiveis()`.
    | O mapa não representa todo o catálogo avulso. Certidões de distribuição podem ter duas
    | etapas; sua inclusão não promete PDF imediato. TJSP eproc/TJSC ficam fora desta
    | composição. Processos que aceitam apenas número não contam como descoberta por CPF/CNPJ.
    |
    | `certidoes.criminal` só roda para CPF e `certidoes.falencia` só para CNPJ (§4.2). UF ausente
    | = "sem cobertura online", avisado na tela antes do pagamento.
    */
    'tj' => [
        'SP' => [
            'certidoes' => ['civel' => ['certidao_tjsp_civel'], 'criminal' => ['certidao_tjsp_criminal'], 'falencia' => ['certidao_tjsp_falencias']],
            'processos' => ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau'],
        ],
        'MS' => [
            // CPF só entra quando o catálogo liberar o tipo, após homologação do pedido real.
            'certidoes' => ['civel' => ['certidao_tjms'], 'criminal' => ['certidao_tjms_criminal'], 'falencia' => ['certidao_tjms_falencia']],
            'processos' => ['tjms_esaj_primeiro_grau', 'tjms_esaj_segundo_grau', 'tjms_eproc_primeiro_grau', 'tjms_eproc_segundo_grau'],
        ],
        'AL' => [
            'certidoes' => ['civel' => ['certidao_tjal_civel'], 'criminal' => ['certidao_tjal_criminal'], 'falencia' => ['certidao_tjal_falencia']],
            'processos' => ['tjal_esaj_primeiro_grau', 'tjal_esaj_segundo_grau'],
        ],
        'RS' => [
            'certidoes' => ['civel' => ['certidao_tjrs_civel'], 'criminal' => ['certidao_tjrs_criminal'], 'falencia' => ['certidao_tjrs_falencia']],
            'processos' => [],
        ],
        'DF' => [
            'certidoes' => ['civel' => ['certidao_tjdft_civel'], 'criminal' => ['certidao_tjdft_criminal'], 'falencia' => ['certidao_tjdft_falencia']],
            'processos' => ['tjdft_pje_primeiro_grau', 'tjdft_pje_segundo_grau'],
        ],
        'RJ' => [
            'certidoes' => ['civel' => ['certidao_tjrj_civel'], 'criminal' => ['certidao_tjrj_criminal'], 'falencia' => ['certidao_tjrj_falencia']],
            'processos' => ['tjrj_eproc_primeiro_grau', 'tjrj_eproc_segundo_grau'],
        ],
        'MG' => [
            'certidoes' => ['civel' => ['certidao_tjmg_civel'], 'criminal' => ['certidao_tjmg_criminal'], 'falencia' => []],
            'processos' => ['tjmg_eproc_primeiro_grau', 'tjmg_eproc_segundo_grau'],
        ],
        'BA' => [
            'certidoes' => ['civel' => ['certidao_tjba_civel'], 'criminal' => ['certidao_tjba_criminal'], 'falencia' => ['certidao_tjba_falencia']],
            'processos' => ['tjba_saj_primeiro_grau', 'tjba_saj_segundo_grau', 'tjba_pje_primeiro_grau', 'tjba_pje_segundo_grau', 'tjba_projudi_primeiro_grau', 'tjba_eproc_primeiro_grau'],
        ],
        'CE' => ['certidoes' => [], 'processos' => ['tjce_esaj_primeiro_grau', 'tjce_esaj_segundo_grau']],
        'AC' => ['certidoes' => [], 'processos' => ['tjac_esaj_primeiro_grau', 'tjac_esaj_segundo_grau', 'tjac_eproc_primeiro_grau', 'tjac_eproc_segundo_grau']],
        'AM' => ['certidoes' => [], 'processos' => ['tjam_esaj_primeiro_grau', 'tjam_esaj_segundo_grau']],
        'SC' => ['certidoes' => [], 'processos' => ['tjsc_eproc_primeiro_grau', 'tjsc_eproc_segundo_grau']],
        'TO' => [
            // Automáticas homologadas; falência PJ exige custas e permanece fora do relatório.
            'certidoes' => ['civel' => ['certidao_tjto_civel_1g', 'certidao_tjto_civel_2g'], 'criminal' => ['certidao_tjto_criminal_1g', 'certidao_tjto_criminal_2g'], 'falencia' => []],
            'processos' => ['tjto_eproc_primeiro_grau', 'tjto_eproc_segundo_grau'],
        ],
        'SE' => ['certidoes' => [], 'processos' => ['tjse_eproc_primeiro_grau']],
        // 15/12/2026: o PDPJ cobre o acervo do Projudi, que recusa captcha de robô desde 12/11. Não repete o
        // eproc: 1.085 números contra cerca de 800 do PDPJ, nenhum em comum (tjpr/eproc-smokes.md).
        'PR' => ['certidoes' => [], 'processos' => ['pdpj_processos_tjpr_g1', 'pdpj_processos_tjpr_g2', 'tjpr_eproc_primeiro_grau', 'tjpr_eproc_segundo_grau']],
        'GO' => [
            // Negativas homologadas; criminal só PF no R1, e falência PJ permanece pendente.
            'certidoes' => [
                'civel' => ['certidao_tjgo_civel_1g_pf', 'certidao_tjgo_civel_2g_pf', 'certidao_tjgo_civel_2g_pj'],
                'criminal' => ['certidao_tjgo_criminal_1g_pf', 'certidao_tjgo_criminal_2g_pf'],
                'falencia' => [],
            ],
            'processos' => ['tjgo_projudi_processos'],
        ],
    ],

    /*
     * Certidões de `tj.*.certidoes` que a fonte passou a emitir para CPF, mas que os relatórios (R1,
     * Posso comprar?, R4 e a cível avulsa da pessoa na Ficha) seguem pedindo só para CNPJ: a PF mudaria
     * o escopo deles sem ninguém ter pedido. O Kit da escritura as recebe por `imovel.escritura.civel`, e
     * a avulsa pelo catálogo. Tirar a chave daqui leva a PF aos relatórios (20/12/2026).
     */
    'tj_certidoes_so_pj' => ['certidao_tjdft_civel'],

    'observacoes_tj' => [
        'ES' => 'ES · TJES: o tribunal só emite a NEGATIVA, e recusa a emissão em caso de homonímia, recusa não é positiva. A de 1ª instância (Fóruns) sai numa emissão cobrindo cível, criminal, auditoria militar, execuções fiscais e recuperação judicial, sobre E-Jud, SIEP, PROJUDI e PJe-1G; o Tribunal (2ª instância) tem certidões próprias, cível e criminal. Execução penal (SEEU) e família ficam fora. Validade de 30 dias. A consulta processual pública do ES não é do tribunal: ela foi transferida para a base nacional do CNJ (PDPJ/JUSBR), com login gov.br.',
        'MS' => 'MS · TJMS: o tribunal oferece certidões cíveis e criminais para CPF. A emissão nesta plataforma depende da liberação específica e dos dados exigidos por modelo; CPF sozinho não basta. A cível SAJ não cobre eproc; a criminal exclui execuções penais no SEEU e exige certidão complementar desse sistema. As pesquisas processuais consultam e-SAJ e eproc conforme disponibilidade.',
        'GO' => 'GO · TJGO: processos públicos do Projudi em 1º e 2º grau; certidões negativas cíveis e criminais PF em 1º e 2º grau, e cível PJ em 2º grau. PF de 1º grau abrange todas as comarcas desde 05/1996. PJ de 1º grau, falência/recuperação e positivas dependem de atendimento próprio. Processos físicos e execução penal do SEEU ainda não estão cobertos. Criminal PJ de 2º grau disponível na consulta avulsa.',
    ],

    // Processos da Justiça Federal por UF, rodados quando a certidão do TRF não sai negativa.
    'trf_processos' => [
        'PR' => ['trf4_processos_primeiro_grau', 'trf4_processos_segundo_grau'],
        'SC' => ['trf4_processos_primeiro_grau', 'trf4_processos_segundo_grau'],
        'RS' => ['trf4_processos_primeiro_grau', 'trf4_processos_segundo_grau'],
        'MG' => ['trf6_eproc_processos', 'trf6_eproc_segundo_grau'],
    ],
];
