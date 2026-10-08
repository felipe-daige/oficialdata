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

    // 'admin' = só administradores pedem; 'todos' = vitrine aberta. O Completo não tem chave:
    // é "Em breve" para todo mundo até a Consultei ser plugada.
    'liberado_para' => env('RELATORIOS_LIBERADO_PARA', 'admin'),

    // Preço do plano Gratuito. Planos pagos aplicam `margem_avulsa` (mesmo % das consultas).
    'bens' => [
        'precos' => ['base' => 99.00, 'empresa_extra' => 9.90],
        'empresas_inclusas' => 5, 'empresas_max' => 20, 'sigef_detalhes_max' => 10,
        'timeout_por_uf_min' => 3, 'timeout_base_min' => 30,
        'fontes' => ['spu_dados_imoveis', 'spu_certidao_imoveis', 'sigef_parcelas', 'inpi_marcas_titular', 'bcb_valores_receber', 'participacao_societaria', 'jucesp_nire_socio', 'pgfn_devedores'],
        'fontes_empresas' => ['spu_dados_imoveis', 'sigef_parcelas', 'inpi_marcas_titular'],
    ],

    /*
    | R4 — Relatório do inquilino (docs/produtos/relatorios/r4-inquilino.md). Só admin no lançamento,
    | independente do R1. Bureau de crédito ACENDE o parecer (contrato licenciado, §3.1).
    */
    'inquilino' => [
        'liberado_para' => env('RELATORIOS_INQUILINO_LIBERADO_PARA', 'admin'),
        'precos' => ['PF' => 29.00, 'PJ' => 39.00, 'uf_extra' => 9.90],
        'renda_minima_multiplo' => 3,
        'aluguel_max' => 1000000,
        'finalidade_padrao' => 'Análise cadastral e de crédito para locação de imóvel',
        // Faixa do score (§5). O #49 devolve texto às vezes ("REGULAR"); o #88 só o número (0–1000).
        // O texto da origem prevalece; sem ele, o número decide (decisão de 2026-10-07).
        'score' => [
            'faixas_alto_risco' => ['Baixo'],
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

    'precos' => [
        'essencial' => (float) env('RELATORIOS_PRECO_ESSENCIAL', 39.00),
        'uf_extra' => (float) env('RELATORIOS_PRECO_UF_EXTRA', 9.90),
    ],

    // Teto de páginas buscadas por tribunal na etapa de processos. Acima, o relatório declara
    // "há mais N páginas" e o cliente compra o resto à parte (`ExpansaoPaginasService`).
    'paginas_max_por_tribunal' => (int) env('RELATORIOS_PAGINAS_MAX', 20),

    // Etapa que passa disto segue com o que respondeu; o resto vira "não respondeu".
    'etapa_timeout_min' => (int) env('RELATORIOS_ETAPA_TIMEOUT_MIN', 30),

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
        // Protesto nacional pela Sollos (2026-10-07): roda o RESUMO sem datas (R$ 0,28) e, só quando ele
        // dá positivo, a consulta COM datas (`protestos_datas`, R$ 1,80) na etapa de processos. Nada
        // consta é cobrado pela Sollos, então rodar a de datas em todo alvo seria R$ 1,52 jogado fora.
        // A primeira disponível da lista entra; a irmã de SP fica de reserva.
        'protestos' => ['protestos_resumo', 'cenprot_sp_protestos'],
        'protestos_datas' => 'protestos',
        'dividas' => [
            'PJ' => ['pgfn_devedores'],
            'PF' => ['pgfn_devedores'],
        ],
        'sancoes' => [
            'PJ' => ['ceis', 'cnep', 'improbidade', 'sit_trabalho_escravo', 'ofac_sancoes', 'onu_sancoes'],
            'PF' => ['ceis', 'cnep', 'improbidade', 'ofac_sancoes', 'onu_sancoes'],
        ],
    ],

    /*
    | UF → certidões e processos do Tribunal de Justiça. Preenchido em 2026-10-07 a partir das
    | fontes liberadas (`chavesDisponiveis()`), só com certidão de UMA etapa — as de pedido (TJSP
    | eproc, TJMS cível, TJSC) levam dias e o relatório sai em minutos.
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
            'certidoes' => ['civel' => [], 'criminal' => [], 'falencia' => ['certidao_tjms_falencia']],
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
        'PR' => ['certidoes' => [], 'processos' => ['tjpr_projudi_primeiro_grau', 'tjpr_projudi_segundo_grau']],
        'GO' => ['certidoes' => [], 'processos' => ['tjgo_projudi_processos']],
    ],

    // Processos da Justiça Federal por UF, rodados quando a certidão do TRF não sai negativa.
    'trf_processos' => [
        'PR' => ['trf4_processos_primeiro_grau', 'trf4_processos_segundo_grau'],
        'SC' => ['trf4_processos_primeiro_grau', 'trf4_processos_segundo_grau'],
        'RS' => ['trf4_processos_primeiro_grau', 'trf4_processos_segundo_grau'],
        'MG' => ['trf6_eproc_processos', 'trf6_eproc_segundo_grau'],
    ],
];
