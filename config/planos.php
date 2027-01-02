<?php

// Desconto por VOLUME no cartório (Felipe, 07/12/2026), no lugar do plano Integrador: taxa por ato,
// marginal, pela posição do ato no mês da conta inteira (tela e API somadas, mês de São Paulo).
// Padrão 1 a 10, Volume 11 a 50, Atacado 51 em diante. A Padrão É o preço cheio de hoje
// (`onr.taxas` lê daqui: um número só). Cadeia = 1,5× o inteiro teor em cada faixa.
// Contador: `App\Services\Consultas\VolumeMensal`. Spec: docs/superpowers/specs/2026-12-07-faixas-volume-cartorio-design.md.
$faixasVolumeCartorio = [
    'divisas' => ['padrao' => 10, 'volume' => 50],
    'taxas' => [
        'padrao' => ['pesquisa_previa_bens' => 29.90, 'registradores_matricula' => 29.90, 'registradores_certidao' => 39.90, 'registradores_cadeia_dominial' => 59.90],
        'volume' => ['pesquisa_previa_bens' => 14.90, 'registradores_matricula' => 14.90, 'registradores_certidao' => 19.90, 'registradores_cadeia_dominial' => 29.90],
        'atacado' => ['pesquisa_previa_bens' => 4.90, 'registradores_matricula' => 4.90, 'registradores_certidao' => 7.90, 'registradores_cadeia_dominial' => 11.90],
    ],
];

return [
    // ONR: desconto apenas na taxa de serviço; emolumento e execução não usam cotas.
    // Reajuste de 2026-10-14 (15/20/25 → 30/30/40), ainda abaixo do varejo: pesquisa prévia R$ 99,90
    // fixo (Cartório Fácil), visualização ~R$ 74 e inteiro teor SP R$ 169,90 nos intermediários.
    // 25/11/2026 (Felipe): 30/30/40 → 29,90/29,90/39,90, na tela e na API do Gratuito.
    //
    // Cadeia dominial (`registradores_cadeia_dominial`, Felipe, 26/11/2026): taxa PRÓPRIA, 1,5× a do
    // inteiro teor (39,90 → 59,90; degraus 14,90/9,90/7,90; Integrador 7,90; piso da API 29,90).
    // Até aqui ela pegava a do inteiro teor. Motivo: emolumento 2 a 4× maior, que sai dos nossos
    // créditos ONR antes do PDF, e operação mais longa (orçamento, aprovação, até 5 dias úteis,
    // conferência humana na quitação). Varejo medido em 26/11: Certidão Expressa R$ 370 a R$ 398
    // fixo; o orçamento real de Taquaritinga (R$ 153,96) + 59,90 dá R$ 213,86. Ela NÃO entra em
    // `PrecoOnr::FONTES` (textos e cotação das três seguem iguais); ver `PrecoOnr::FONTES_COM_TAXA`.
    'onr' => [
        // Faixa Padrão das faixas de volume (07/12/2026): o preço cheio, na tela e na API.
        'taxas' => $faixasVolumeCartorio['taxas']['padrao'],
        'faixas_volume' => $faixasVolumeCartorio,
        // Taxa por degrau da escada, tela e API, SEMPRE — o cartório é extraordinário desde
        // 31/10/2026 e não gasta cota ({@see \App\Support\Planos\EscadaPlanos::cartorioNaCota}).
        // Vale o maior degrau cuja cota o plano alcança (`EscadaPlanos::degrauCartorio`). Soma-se o
        // emolumento; a execução fica por nossa conta.
        //
        // 🔴 Nome antigo: `taxas_na_cota`. Trocado porque a cota saiu da equação — a cota é
        // escolhida por PREÇO (custo ≤ `reserva_ordinaria`, R$ 0,05) e as três do ONR nunca
        // passaram nesse teste: são repasse, com emolumento de R$ 10 a R$ 77.
        'taxas_por_degrau' => [
            'essencial' => ['pesquisa_previa_bens' => 6.0, 'registradores_matricula' => 8.0, 'registradores_certidao' => 10.0, 'registradores_cadeia_dominial' => 14.90],
            // Reajuste de 31/10/2026 (Felipe): 3/4/5 → 4/5/7. Mantém a ordem da escada (abaixo do
            // Essencial 6/8/10, acima do Escritório 2/2/3) e segue acima do Integrador (2,90/3,90/4,90).
            'profissional' => ['pesquisa_previa_bens' => 4.0, 'registradores_matricula' => 5.0, 'registradores_certidao' => 7.0, 'registradores_cadeia_dominial' => 9.90],
            // 31/10/2026 (Felipe): o Escritório em diante passa a ter a MESMA taxa do Integrador —
            // 2/2/3 → 2,90/3,90/4,90. Os dois são o piso da escada e empatam de propósito; o que
            // diferencia o Integrador é a mensalidade de R$ 197, a API aberta pelo plano e a
            // ausência de cota. Não há crédito de volta.
            'escritorio' => ['pesquisa_previa_bens' => 2.90, 'registradores_matricula' => 3.90, 'registradores_certidao' => 4.90, 'registradores_cadeia_dominial' => 7.90],
        ],
        // Taxa de cartório COMBINADA por conta (`PrecoOnr::taxaCombinadaDaConta`): vale na TELA e na
        // API, fora da cota, com a execução por nossa conta. Fonte ausente no mapa da conta segue o
        // preço normal. Não confundir com o piloto da API (`api.piloto_contas`), que desde 10/11/2026
        // concede a taxa do Integrador abaixo por prazo, nem com o acordo personalizado, que troca a
        // tabela de preço inteira.
        'taxas_por_conta' => [
            // MULT GESTÃO E SISTEMAS (appconsultaai, Gustavo) — combinado por WhatsApp/reunião em
            // 29/10/2026, REAJUSTADO em 09/11/2026 (Felipe): 2/2/3 → 2,90/3,90/4,90, a taxa do
            // Integrador e do Escritório em diante, em qualquer canal e sem assinatura.
            //
            // O 2/2/3 espelhava o degrau do Escritório de 29/10; o degrau subiu para 2,90/3,90/4,90
            // em 31/10 e a conta ficou mais barata que TODA a escada — a pendência que o backlog
            // daquele dia registrou. Isto é reajuste, não cortesia: nada desce em troca. A conta
            // segue sem plano, então as consultas não-cartório pela API continuam no avulso
            // (`api.faixa_propria_avulsa` / `api.preco_revenda_avulsa`), não na faixa do Integrador,
            // que depende da categoria do plano contratado ({@see \App\Support\Api\FaixaPrecoApi}).
            101 => ['pesquisa_previa_bens' => 2.90, 'registradores_matricula' => 3.90, 'registradores_certidao' => 4.90],
            // José (conta 86) SAIU daqui em 10/11/2026 (Felipe): ele cancelou o Escritório e pediu
            // para voltar a pagar a API pelo preço do Gratuito. O cartório ao custo (taxa 0) da
            // proposta de 15/10 acabou junto; a conta segue a tabela normal. Não recolocar.
        ],
        // ⚠️ LEGADO. Valia dentro da cota, que o cartório deixou de usar em 31/10/2026 — a promessa
        // do José mora agora em `taxas_por_conta`. Fica só para pedidos protocolados antes da
        // virada, cuja marca congelada no alvo do job ainda é lida pelo estorno.
        'cota_sem_taxa_contas' => [
            86, // José (Escritório) — preço de custo prometido na proposta da API (15/10/2026)
        ],
    ],
    'legado_acordos' => ['fontes_inclusas' => ['participacao_societaria', 'tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau', 'tjal_esaj_primeiro_grau', 'tjce_esaj_primeiro_grau', 'tjac_esaj_primeiro_grau', 'tjam_esaj_primeiro_grau', 'cndt', 'certidao_tjmg_civel', 'certidao_tjmg_criminal', 'cetesb_licenciamento', 'cetesb_areas_contaminadas', 'siam_processos', 'cnd_municipal_direta', 'cnd_estadual_direta_mg', 'cnd_federal', 'certidao_tcu', 'tcu_cni_inidoneo', 'tcu_cni_inabilitado', 'ceaf'], 'oabs_monitoradas' => 10, 'certidoes_inclusas_mes' => 200, 'consultas_inclusas_mes' => 200, 'protesto_divida_inclusas_mes' => 100, 'processos_monitorados_inclusos' => 150],
    // 🔴 Fonte nova NÃO precisa entrar aqui (Felipe, 16/12/2026): quem decide a cota é o custo, em
    // `EscadaPlanos::ordinaria()`. Esta lista (fechada de 09/10 a 16/12/2026) só admite o que o custo
    // não admite sozinho: fonte sensível, como as de localização na cota mensal de acordo.
    // Barata que não deve entrar na cota: `fora_da_cota_do_dia`, logo abaixo.
    'ordinarias' => [
        'busca_cpf_por_nome',
        'titular_telefone',
        'titular_email',
        'investigativa_cpf',
        'certidao_tjgo_civel_1g_pf',
        'certidao_tjgo_criminal_1g_pf',
        'certidao_tjgo_civel_2g_pf',
        'certidao_tjgo_criminal_2g_pf',
        'certidao_tjgo_civel_2g_pj',
        'certidao_tjgo_criminal_2g_pj',
        'certidao_tjto_civel_1g',
        'certidao_tjto_criminal_1g',
        'certidao_tjto_falencia_1g',
        'certidao_tjto_execucao_fiscal_1g',
        'certidao_tjto_geral_1g',
        'certidao_tjto_tutela_curatela_1g',
        'certidao_tjto_civel_2g',
        'certidao_tjto_criminal_2g',
        'certidao_tjto_geral_2g',
        'certidao_stj',
        'certidao_trf',
        'certidao_trf_criminal',
        'certidao_trf_eleitoral',
        'ceat_trt',
        'ceat_trt_digital',
        'certidao_mpt',
        'certidao_mpf',
        'certidao_tjms',
        'certidao_tjms_criminal',
        'certidao_tjms_falencia',
        'certidao_tjms_crime_militar',
        'certidao_tjms_inventarios',
        'certidao_tjal_civel',
        'certidao_tjal_criminal',
        'certidao_tjal_falencia',
        'certidao_tjrs_civel',
        'certidao_tjrs_falencia',
        'certidao_tjrs_familia',
        'certidao_tjrs_orfanologica',
        'certidao_tjrs_insolvencia',
        'certidao_tjrs_execucao_patrimonial',
        'certidao_tjrs_execucao_fiscal',
        'certidao_tjrs_folha_corrida',
        'certidao_tjrs_criminal',
        'certidao_tjrs_inelegibilidade_criminal',
        'certidao_tjrs_inelegibilidade_civel',
        'certidao_tjdft_civel',
        'certidao_tjdft_falencia',
        'certidao_tjdft_criminal',
        'certidao_tjdft_especial',
        'certidao_trf3',
        'certidao_trf3_criminal',
        'certidao_trf3_eleitoral',
        'certidao_tjrj_civel',
        'certidao_tjrj_falencia',
        'certidao_tjrj_criminal',
        'certidao_tjrj_fazendaria',
        'certidao_tjsp_falencias',
        'certidao_tjsp_inventarios',
        'certidao_tjsp_civel',
        'certidao_tjsp_criminal',
        'certidao_tjsp_execucao_penal',
        'certidao_mpsp_civel',
        'certidao_mpsp_criminal',
        'certidao_trf6_civel',
        'certidao_trf6_criminal',
        'certidao_trf6_eleitoral',
        'certidao_tjmg_civel',
        'certidao_tjmg_criminal',
        'certidao_tjba_civel',
        'certidao_tjba_falencia',
        'certidao_tjba_criminal',
        'certidao_tjba_criminal_2g',
        'certidao_tjba_juizado_civel',
        'certidao_tjba_inventario',
        'certidao_tjba_interdicao',
        'certidao_tjba_eleitoral_2g',
        'certidao_tjba_juizado_criminal',
        'certidao_tjmt_civel',
        'certidao_tjmt_criminal',
        'certidao_tjmt_civel_2g',
        'certidao_tjmt_criminal_2g',
        'certidao_tjmt_eleitoral_1g',
        'certidao_tjmt_eleitoral_2g',
        'certidao_tcu',
        'tcu_cnp',
        'tcu_cni_inidoneo',
        'tcu_cni_inabilitado',
        'tcu_contas_irregulares',
        'tcu_contas_irregulares_eleitoral',
        'improbidade',
        'ceis',
        'cnep',
        'cepim',
        'leniencia',
        'ceaf',
        'cetesb_licenciamento',
        'cetesb_areas_contaminadas',
        'siam_processos',
        'bcb_valores_receber',
        'inpi_marcas_titular',
        'participacao_societaria',
        'confirmacao_veicular',
        'spu_dados_imoveis',
        'geosampa_melhoramento_viario',
        'geosampa_tombamento',
        'geosampa_areas_contaminadas',
        'geosampa_geotecnico',
        'geosampa_desapropriacao',
        'geosampa_metro_cptm',
        'geosampa_imovel_notificado',
        'geosampa_tca',
        'geosampa_vegetacao_significativa',
        'sigef_parcelas',
        'sigef_detalhes_parcela',
        // CAR (20/10/2026): o imóvel saiu da revenda (R$ 0, WFS do SICAR). O demonstrativo fica na
        // lista e só passa a contar quando o custo dele cair abaixo da reserva (`ordinaria()`).
        'car_imovel',
        'car_demonstrativo',
        'tjsp_esaj_primeiro_grau',
        'tjsp_esaj_segundo_grau',
        'tjal_esaj_primeiro_grau',
        'tjce_esaj_primeiro_grau',
        'tjac_esaj_primeiro_grau',
        'tjam_esaj_primeiro_grau',
        'tjms_esaj_primeiro_grau',
        'tjal_esaj_segundo_grau',
        'tjce_esaj_segundo_grau',
        'tjac_esaj_segundo_grau',
        'tjam_esaj_segundo_grau',
        'tjms_esaj_segundo_grau',
        'trf6_eproc_processos',
        'trf6_eproc_segundo_grau',
        'tjto_sproc_historico',
        'tjto_eproc_primeiro_grau',
        'tjmg_eproc_primeiro_grau',
        'tjsc_eproc_primeiro_grau',
        'tjmg_eproc_segundo_grau',
        'tjsc_eproc_segundo_grau',
        'tjrj_eproc_primeiro_grau',
        'tjrj_eproc_segundo_grau',
        'tjac_eproc_primeiro_grau',
        'tjac_eproc_segundo_grau',
        'tjpr_eproc_primeiro_grau',
        'tjpr_eproc_segundo_grau',
        'tjsp_eproc_primeiro_grau',
        'tjsp_eproc_segundo_grau',
        'tjms_eproc_primeiro_grau',
        'tjms_eproc_segundo_grau',
        'tjse_eproc_primeiro_grau',
        'tjba_eproc_primeiro_grau',
        'tjba_saj_primeiro_grau',
        'tjba_saj_segundo_grau',
        'tjba_projudi_primeiro_grau',
        'tjba_carteira_cnpj',
        'tjba_carteira_falencias_cnpj',
        'trf4_processos_primeiro_grau',
        'trf4_processos_segundo_grau',
        'tjsp_eproc_distribuicao',
        'tjsp_eproc_distribuicao_primeiro_grau',
        'tjsp_eproc_distribuicao_segundo_grau',
        'tjpr_projudi_primeiro_grau',
        'tjpr_projudi_segundo_grau',
        'tjgo_projudi_processos',
        'tjgo_projudi_processos_primeiro_grau',
        'tjgo_projudi_processos_segundo_grau',
        'tjmt_processos',
        'tjmt_processos_primeiro_grau',
        'tjmt_processos_segundo_grau',
        'trf1_pje_primeiro_grau',
        'trf1_pje_segundo_grau',
        'tjdft_pje_primeiro_grau',
        'tjdft_pje_segundo_grau',
        'sefaz_mg_protesto',
        'pgfn_devedores',
        'mte_certidao_debitos',
        'pge_sp_divida_ativa',
        'pref_sp_cadin',
        'cadastro',
        'cnd_estadual',
        'cnd_municipal',
        // Certidão de IPTU do imóvel (29/11/2026): robôs próprios, custo de captcha até R$ 0,04.
        'cnd_imovel_municipal',
        'situacao_fiscal_imovel',
        'imoveis_iptu',
        'crf_fgts',
        'cndt',
        'ccc_ie',
        'jucesp_nire_socio',
        'pm_sp_licenca_bombeiros',
        'avcb_imovel',
    ],
    // Fontes que custam quase nada e mesmo assim ficam FORA da cota. As três listas novas (28/12/2026)
    // ainda não estão à venda: tirar daqui ao liberar, se a decisão for incluí-las na cota.
    'fora_da_cota_do_dia' => ['pep_cgu', 'ue_sancoes', 'uk_sancoes', 'serasa'],
    'custo_max_ordinaria' => 0.10,
    'reserva_ordinaria' => 0.05,
    'custo_max_parte_verificacao' => 0.08,
    'verificacoes_parte_ciclo' => 6,
    'relatorios_custo_max' => ['essencial' => 3.23, 'completo' => 5.27],
    // Escada 2026-10-14: cotas 15/35/100/320 — preço por consulta cai a cada degrau
    // (3,27 / 3,11 / 2,97 / 2,81), então N assinaturas de um plano menor nunca rendem mais
    // consultas que o plano maior de mesmo preço. Empresarial/Parceiro: 480 (`config/ofertas.php`).
    // `desconto` (2026-10-14) é UM número por plano: vale para consultas fora da cota (`margem_avulsa`,
    // gravada pelo seeder) e para relatórios além dos incluídos (`desconto_relatorios_pct`).
    // 🔴 `processos` = processos acompanhados INCLUSOS no plano (Felipe, 2026-10-31). Até esta data a
    // chave não existia e `EscadaPlanos::capabilities()` zerava a cota em `array_replace`, por cima
    // do 10/25/60/150 que o seeder declarava — por isso a produção tinha 0 nos quatro planos pagos e
    // toda verificação era cobrada. O valor da cota mora AQUI, com as outras cotas da escada; o
    // preço do excedente mora no `preco_mensal_processo` de cada plano no seeder.
    //
    // Custo nosso dos inclusos na cadência de teto (R$ 0,06/leitura, 5,25 leituras/mês): R$ 1,60 ·
    // 4,70 · 12,60 · 31,50 por mês, ou 3,3% · 4,3% · 4,2% · 3,5% da mensalidade.
    'escada' => [
        'essencial' => ['consultas' => 15, 'partes' => 1, 'processos' => 5, 'essencial' => 0, 'completo' => 0, 'desconto' => 15],
        'profissional' => ['consultas' => 35, 'partes' => 2, 'processos' => 15, 'essencial' => 0, 'completo' => 0, 'desconto' => 30],
        'escritorio' => ['consultas' => 100, 'partes' => 3, 'processos' => 40, 'essencial' => 0, 'completo' => 0, 'desconto' => 50],
        'corporativo' => ['consultas' => 320, 'partes' => 5, 'processos' => 100, 'essencial' => 1, 'completo' => 0, 'desconto' => 80],
    ],

    // Cota DIÁRIA de consultas (Felipe, 08/12/2026; contrato em
    // docs/plataforma/camada-consultas/cota-diaria.md). Os quatro planos da escada vendem "N
    // consultas por dia" no lugar da cota mensal de `escada.*.consultas`: dentro da cota R$ 0, fora
    // `excedente` na tela (na API vale a faixa do canal), revenda pelo preço do Gratuito (sem
    // `margem_avulsa`) e cartório com a taxa do degrau, com atos diários sem taxa no Escritório e no
    // Comercial. Mudar número aqui exige `db:seed --class=SubscriptionPlanSeeder --force`.
    // Conta com acordo personalizado ou Parceiro segue a cota MENSAL que contratou.
    'cota_diaria' => [
        // R$ por consulta da cota além do dia, na tela. Nunca acima do preço do Gratuito da fonte.
        'excedente' => 0.50,
        // Tribunais do mesmo alvo, no mesmo pedido, que cabem em 1 consulta da cota (Felipe,
        // 16/12/2026). Eram todos: marcar os 47 gastava 1 consulta e custava ~R$ 0,56.
        'tribunais_por_consulta' => 5,
        // Pior caso (cota cheia 30 dias a R$ 0,04 + cartório a R$ 0,05 o ato) medido em 08/12/2026:
        // lucro de R$ 29,65 · 62,65 · 157,95 · 287,15 por mês depois de 15% de impostos e taxas.
        'escada' => [
            'essencial' => ['consultas_dia' => 10, 'cartorio_dia' => 0],
            'profissional' => ['consultas_dia' => 25, 'cartorio_dia' => 0],
            'escritorio' => ['consultas_dia' => 75, 'cartorio_dia' => 3],
            'corporativo' => ['consultas_dia' => 175, 'cartorio_dia' => 8],
        ],
        // Cota ESPECIAL por mês (Felipe, 16/12/2026): a fonte que custa dinheiro por consulta, mas
        // pouco, entra no plano com cota própria, mensal (`EixoFranquia::ESPECIAIS`). Depois dela,
        // preço do Gratuito. Lida por `EntitlementService::especiaisInclusasMes` (capability
        // `especiais_inclusas_mes` primeiro, depois esta tabela pelo código do plano).
        'especiais_mes' => ['essencial' => 10, 'profissional' => 25, 'escritorio' => 75, 'corporativo' => 150],
        // O trial manual tem a mesma do plano do teste (Felipe, 16/12/2026), contada desde o início dele,
        // mas trava quando o NOSSO custo nelas soma isto (R$): o card mostra "Limite do teste".
        'teto_custo_especiais_trial' => 30.00,
        // Entra na especial a fonte de custo conhecido até isto, ou listada abaixo.
        'especial_custo_maximo' => 2.00,
        // Listadas à mão: localização (mensalidade fixa da ponte, custo 0 no registro) e o PJe do TJBA
        // (custo varia até R$ 1,60 com o captcha).
        // Provedor cuja consulta vai sempre para a especial (Felipe, 16/12/2026): a Skynet só custa a
        // mensalidade fixa, então fonte nova dela já nasce aqui.
        'provedores_especiais' => ['skynet'],
        'especiais_listadas' => ['investigativa_cpf', 'busca_cpf_por_nome', 'titular_telefone', 'titular_email', 'confirmacao_veicular',
            'tjba_pje_primeiro_grau', 'tjba_pje_segundo_grau'],
        // Mensalidade do Comercial com a cota diária (era R$ 899): lida pelo seeder.
        'mensal_corporativo' => 59900,
        // Vigia `planos:vigiar-cota-diaria`: avisa (não bloqueia) a conta que passa disso no dia.
        'alarme' => ['unidades_caras_dia' => 50, 'dias_cota_cheia' => 5],
        // Degrau de cartório PRÓPRIO do Comercial (até aqui ele herdava o do Escritório). Fica fora de
        // `onr.taxas_por_degrau` de propósito: lá ele valeria também com a flag desligada.
        // `EscadaPlanos::taxasPorDegrau()` junta os dois.
        'taxas_cartorio_corporativo' => ['pesquisa_previa_bens' => 1.90, 'registradores_matricula' => 1.90, 'registradores_certidao' => 2.90, 'registradores_cadeia_dominial' => 4.90],
    ],

    // Planos INVESTIGATIVOS (2026-10-14, spec docs/superpowers/specs/2026-10-14-planos-investigativos-design.md):
    // Base = Gratuito + estas cotas. `localizacao_dia` renova à meia-noite de São Paulo;
    // acima da cota vale o preço da fonte com o desconto do plano. Crédito por mês.
    // `localizacao` (mensal) e `teto_dia` (uso justo) permanecem para planos legados.
    'investigativos' => [
        'investigacao_50' => ['nome' => 'Investigação 5', 'mensal' => 4900, 'localizacao' => null, 'localizacao_dia' => 5, 'teto_dia' => null, 'credito' => 10, 'assentos' => 1, 'desconto' => 15, 'desconto_consultas' => 30, 'ordem' => 10],
        'investigacao_100' => ['nome' => 'Investigação 15', 'mensal' => 9900, 'localizacao' => null, 'localizacao_dia' => 15, 'teto_dia' => null, 'credito' => 30, 'assentos' => 2, 'desconto' => 30, 'desconto_consultas' => 50, 'ordem' => 11],
        'investigacao_ilimitado' => ['nome' => 'Investigação 50', 'mensal' => 19900, 'localizacao' => null, 'localizacao_dia' => 50, 'teto_dia' => null, 'credito' => 60, 'assentos' => 3, 'desconto' => 50, 'desconto_consultas' => 70, 'ordem' => 12],
    ],
    // As 5 fontes da ponte Skynet. Atos com emolumento usam a lista separada abaixo.
    'fontes_localizacao' => ['investigativa_cpf', 'busca_cpf_por_nome', 'titular_telefone', 'titular_email', 'confirmacao_veicular'],

    // Na tela dos investigativos, usa localização e mantém o repasse ao cartório.
    'cartorio_na_localizacao' => ['pesquisa_previa_bens'],

    // Planos INTEGRADORES (Felipe, 2026-10-30): quem revende cartório, não quem usa a tela. Base =
    // Gratuito, sem cota ordinária — o que o plano vende é a TAXA de atacado do cartório, válida na
    // tela e na API, somada ao emolumento, com a execução por nossa conta.
    //
    // 🔴 FORA DA VENDA desde 07/12/2026 (Felipe): a mensalidade ficava menor que o desconto que ela
    // liberava a partir de poucos atos. No lugar entrou o desconto por volume no mês
    // (`onr.faixas_volume` e `api.faixas_volume`). O plano fica inativo no catálogo e esta config
    // segue só para a assinatura existente (conta 140), até a fase 2 apagar o código.
    //
    // Novas assinaturas: R$ 197/mês, sem crédito de volta. Taxas iguais às do Escritório e
    // inferiores às do Profissional (4/5/7). Cartório não consome cota em nenhum dos planos.
    // O avulso da API é a âncora: desde 25/11/2026 (Felipe) é a taxa da tela do Gratuito,
    // 29,90/29,90/39,90 (`PrecoOnr::taxaAvulsaApi`; era `api.onr_taxas`, 9,90/14,90/19,90). Descontos de
    // 90%, 86% e 87%, sempre calculados a partir da configuração, com arredondamento para baixo; o card
    // anuncia o menor, 86% (Felipe aceitou em 25/11/2026 em vez de baixar a matrícula para 3,80).
    'integradores' => [
        'integrador' => [
            // As recorrências existentes conservam o preço contratado no Asaas.
            'nome' => 'Integrador', 'mensal' => 19700, 'rollover' => 0, 'assentos' => 1, 'ordem' => 20,
            'taxas' => ['pesquisa_previa_bens' => 2.90, 'registradores_matricula' => 3.90, 'registradores_certidao' => 4.90, 'registradores_cadeia_dominial' => 7.90],
        ],
    ],

    // Preços finais em reais para os quatro planos da Ficha, sem somar o desconto percentual.
    'consultas_ficha' => [
        'empresas-socio' => 0.99,
        'certidao-trabalhista' => 3.49,
    ],

    // Ficha do Imóvel (Felipe, 02/12/2026): a mensalidade compra crédito em reais (`credito`, maior
    // que a mensalidade) que paga só a parte nossa dos pedidos; o cartório sai do Pix ou do saldo
    // depositado. As consultas com preço exclusivo seguem a tabela acima. Sobra de um ciclo passa para o
    // seguinte e a de antes disso vence (rollover 1x). Valores em centavos e reais, como os outros.
    'ficha' => [
        'ficha_entrada' => ['nome' => 'Essencial', 'ordem' => 201, 'mensal' => 9900, 'credito' => 129, 'assentos' => 1, 'desconto' => 10],
        'ficha_corretor' => ['nome' => 'Corretor', 'ordem' => 202, 'mensal' => 14900, 'credito' => 199, 'assentos' => 1, 'desconto' => 15],
        'ficha_imobiliaria' => ['nome' => 'Imobiliária', 'ordem' => 203, 'mensal' => 34900, 'credito' => 499, 'assentos' => 3, 'desconto' => 20],
        'ficha_rede' => ['nome' => 'Empresarial', 'ordem' => 204, 'mensal' => 79900, 'credito' => 1199, 'assentos' => 10, 'desconto' => 25],
    ],
];
