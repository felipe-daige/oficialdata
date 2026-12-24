---
status: concluido
atualizado: 2026-12-23
owner: Felipe
tags: [provedor, sollos, catalogo, preco]
---

**Uso na OficialData em 20/12/2026.** A única consulta nacional de protestos é a #217 com datas.
Os IDs #39 e #40 foram retirados definitivamente. As listagens históricas abaixo reproduzem
o catálogo do fornecedor na data da coleta e não habilitam consultas no sistema.

> **Contrato técnico (auth, execução, códigos): [`README.md`](README.md).** Este arquivo é material
> de VENDA: serve para *localizar* a consulta e saber o **preço**. Não tem campo de resposta.
> **Nunca inferir contrato daqui.**

# Sollos Consultas — tabela de preços ("Tabela Oficial Data Crédito")

Transcrita em 2026-10-07 do PDF recebido da Sollos (gerado em **26/08/2026, 14:15**, 64 consultas,
5 categorias). O original está em `lista-consultas-parceiros/TABELA OFICIAL DATA CRÉDITO.pdf`; o
`.md` irmão naquele diretório é OCR com erros e sem a maioria dos preços — os valores abaixo foram
conferidos no PDF.

✅ **Confirmado em 2026-10-07 (`GET /consultas`, grátis):** o `#` da tabela é o `id` de
`POST /consultas/executar/{id}`. A conta tem **74 consultas** liberadas (a tabela de agosto lista 64),
todas `em_producao`, sem limite diário/mensal configurado. Lista completa da conta no fim deste
arquivo — ela vence a tabela do PDF onde as duas divergem.

Decisão de 2026-10-07 (Felipe): **Sollos substitui a Consultei** como fornecedor de crédito,
cadastral licenciado e veículos para os relatórios. A proposta da Consultei fica arquivada.

## Cadastral (4)

| # | Consulta | Alvo | Preço |
|---|---|---|---:|
| 139 | Localiza Bens Móveis — bens do CPF/CNPJ em nível nacional | PF/PJ | R$ 4,90 |
| 118 | Quod Cadastral PF — **no ar como `cadastro_quod`** | PF | R$ 0,59 |
| 127 | Antecedentes Criminais | PF | R$ 0,80 |
| 119 | Quod Cadastral PJ — **no ar como `cadastro_quod`** | PJ | R$ 0,79 |

## Compliance (6)

| # | Consulta | Alvo | Preço |
|---|---|---|---:|
| 81 | Consulta de Celular | — | R$ 0,12 |
| 82 | Busca Nome Avançado | — | R$ 0,15 |
| 83 | Classe Econômica e Renda PF — **no ar como `renda_presumida`** (cobre parte dos CPFs: 1 de 3 no smoke) | PF | R$ 0,12 |
| 56 | Classe Econômica + Renda PF | PF | R$ 0,15 |
| 80 | Localiza + Contatos + Sócios CPF (síntese completa + sócios) | PF | R$ 0,15 |
| 79 | Localiza + Contatos + Sócios CNPJ (síntese completa + sócios) | PJ | R$ 0,12 |

## Crédito — PF (20)

| # | Consulta | Preço |
|---|---|---:|
| 52 | Dívida Ativa CADIN Nacional PF — **no ar como `cadin_nacional`** | R$ 0,19 |
| 55 | CCF PF — smoke 2026-10-07: erro 500 | R$ 0,20 |
| 41 | SCPC Básico PF (SCPC Net) | R$ 0,20 |
| 39 | Protesto Nacional Provedor 01 PF | R$ 0,28 |
| 142 | Protesto Nacional New PF | R$ 0,49 |
| 32 | Consulta Quod PF (Restritivo + Ações; fonte interna `quod_restritivo_acoes`) | R$ 0,69 |
| 53 | Protesto Nacional + Informações PF | R$ 0,79 |
| 35 | Protesto Nacional Provedor 02 PF | R$ 0,79 |
| 49 | SCPC Net + Protesto + Score PF — **no ar como `credito_score_pf`** | R$ 0,89 |
| 77 | Boa Vista + Quod + Ações PF | R$ 1,25 |
| 50 | Acerta Essencial Positivo PF | R$ 1,29 |
| 54 | Rating Avançado + Restrições PF | R$ 1,75 |
| 85 | Motor de Crédito + Restritivo + Classificação Rating + Score PF | R$ 2,49 |
| 128 | Max Brasil Premium PF | R$ 4,90 |
| 42 | Crednet PF | R$ 5,49 |
| 135 | Serasa Ultra PF | R$ 5,49 |
| 115 | SPC + Serasa PF | R$ 5,49 |
| 109 | Crednet + Protesto PF Provedor 2 | R$ 5,90 |
| 138 | Serasa Contingência PF (quando as mais baratas estão indisponíveis) | R$ 8,90 |
| 125 | Raio-X Rating Premium PF | R$ 15,90 |

## Crédito — PJ (20)

| # | Consulta | Preço |
|---|---|---:|
| 59 | Dívida Ativa CADIN Nacional PJ — **no ar como `cadin_nacional`** | R$ 0,19 |
| 62 | CCF PJ — smoke 2026-10-07: erro 500 | R$ 0,20 |
| 40 | Protesto Nacional Provedor 01 PJ | R$ 0,28 |
| 60 | Protesto Nacional + Informações PJ | R$ 0,79 |
| 143 | Protesto Nacional New PJ | R$ 0,79 |
| 36 | Protesto Nacional Provedor 02 PJ | R$ 0,79 |
| 34 | Quod Restritivo PJ (Restritivo + Ações; fonte interna `quod_restritivo_acoes`) | R$ 0,89 |
| 58 | SCPC Net + Protesto PJ | R$ 0,89 |
| 88 | Define Risco Positivo + Score PJ — **no ar como `credito_score_pj`** | R$ 1,29 |
| 78 | Boa Vista + Quod + Ações PJ — **INATIVA** na tabela | R$ 1,75 |
| 61 | Rating Avançado + Restrições PJ | R$ 1,75 |
| 57 | Define Limite Premium + Restrições dos Sócios PJ — smoke 2026-10-07: erro 500 | R$ 2,49 |
| 84 | Motor de Crédito + Restritivo + Classificação Rating + Score PJ | R$ 2,49 |
| 136 | Serasa Ultra PJ | R$ 4,90 |
| 86 | Crednet + Protesto PJ Provedor 2 | R$ 5,49 |
| 116 | SPC + Serasa PJ | R$ 5,49 |
| 43 | Crednet PJ | R$ 5,90 |
| 129 | Max Brasil Premium PJ | R$ 5,90 |
| 124 | Raio-X Empresarial Rating Avançado | R$ 9,90 |
| 126 | Raio-X Empresarial Rating Premium | R$ 15,90 |

## Judicial (6)

| # | Consulta | Alvo | Preço |
|---|---|---|---:|
| 103 | Processos Judiciais Básico PF — nível nacional | PF | R$ 0,50 |
| 20 | Processos Judiciais Avançado PF | PF | R$ 0,80 |
| 19 | Processos Judiciais Completo PF | PF | R$ 1,40 |
| 104 | Processos Judiciais Básico PJ — nível nacional | PJ | R$ 0,50 |
| 21 | Processos Judiciais Avançado PJ | PJ | R$ 0,80 |
| 22 | Processos Judiciais Completo PJ — bases públicas ampliadas | PJ | R$ 1,40 |

## SCR — Banco Central (8)

| # | Consulta | Alvo | Preço |
|---|---|---|---:|
| 130 | SCR Bacen Credenciado PF | PF | R$ 1,75 |
| 9 | SCR Bacen PF | PF | R$ 1,75 |
| 16 | SCR Bacen Provedor 2 PF | PF | R$ 1,75 |
| 75 | SCR PF Auto 1 | PF | R$ 1,75 |
| 131 | SCR Bacen Credenciado PJ | PJ | R$ 1,75 |
| 10 | SCR Bacen PJ | PJ | R$ 1,75 |
| 17 | SCR Bacen Provedor 2 PJ | PJ | R$ 1,75 |
| 26 | SCR PJ Auto 1 | PJ | R$ 1,75 |

## Para que serve cada uma no produto (avaliação de 2026-10-07)

| Prioridade | Consultas | Lacuna que fecha |
|---|---|---|
| 1 | Protesto Nacional Completo + Data (#217) | Única consulta de protestos de cartório no R1, no Inquilino e na consulta avulsa de pessoa. |
| 2 | CADIN Nacional (#52/#59) | dívidas no R1 |
| 3 | Quod Cadastral PF (#118) | identificação licenciada no lugar da Skynet — ✅ avulsa `cadastro_quod` desde 2026-10-07 |
| 4 | Localiza Bens Móveis (#139) | veículos no R3 |
| 5 | Processos Judiciais Básico (#103/#104) | processos nas UFs sem tribunal online (como base agregada, não tribunal) |
| 6 | CCF, Classe Econômica e Renda, SCPC+Protesto+Score, Define Risco+Score, SCR | Completo do R1. ✅ Score PF/PJ (#49/#88) avulsas desde 2026-10-07 ([`credito-avulsas.md`](credito-avulsas.md)); renda (#83) também, com cobertura parcial; CCF (#55/#62) e restrições dos sócios (#57) deram erro 500 no smoke — pendentes |
| não agora | Antecedentes Criminais (#127) | dado sensível; exige base legal + DPIA (mesmo motivo de `antecedentes_pf` estar desligada) |
| não agora | Celular, Busca Nome, Localiza+Contatos+Sócios | mesmo papel e risco de origem da Skynet; só atrás de `fontes_liberacao_por_conta` |

## Lista da conta (`GET /consultas`, 2026-10-07) — fonte de verdade

Dump: `storage/app/arquivo-assets-20261015/historico-referencia/smokes/sollos-catalogo-20261007/consultas.json`. `produtos` é o produto de
origem por trás da consulta: **ids diferentes podem chamar o MESMO produto a preços diferentes**
(ex.: #39 a R$ 0,28 e #35 a R$ 0,79 são ambos `protestos-pf`).

Divergências com a tabela do PDF: **fora da conta** #21, #22 (processos PJ avançado/completo), #84,
#85 (motor de crédito) e #78 (já inativa); **#20** é `processos-basico-pf` a R$ 0,80 (o PDF chama de
"Avançado"); **novas na conta:** #146–#151, #185/#186 (protesto IEPTB), #187/#188, #216, #217, #219,
#224, #225. SCR #9/#10/#16/#17/#130/#131 exigem `referenceMonth` e `referenceYear`; #26 e #75
("auto") não.

| id | name (técnico) | parâmetros | produto(s) de origem | preço |
|---:|---|---|---|---:|
| 9 | `consulta-scr-pf` | `cpf`, `referenceMonth`, `referenceYear` | `scr-pf` | R$ 1,75 |
| 10 | `consulta-scr-pj` | `cnpj`, `referenceMonth`, `referenceYear` | `scr-pj` | R$ 1,75 |
| 16 | `consulta-scr-pf-2` | `cpf`, `referenceMonth`, `referenceYear` | `scr-pf` | R$ 1,75 |
| 17 | `consulta-scr-pj-2` | `cnpj`, `referenceMonth`, `referenceYear` | `scr-pj` | R$ 1,75 |
| 19 | `processos-ampliado-pf` | `cpf` | `processos-ampliados-pf` | R$ 1,40 |
| 20 | `processos-basico-pf` | `cpf` | `processos-basico-pf` | R$ 0,80 |
| 26 | `scr-pj-auto` | `cnpj` | `scr-pj` | R$ 1,75 |
| 32 | `QUOD RESTRITIVO + AÇÕES PF ` | `cpf` | `quod-pf` | R$ 0,69 |
| 34 | `QUOD RESTRITIVO + AÇÕES PJ` | `cnpj` | `quod-pj` | R$ 0,89 |
| 35 | `consulta-protestos-pf` | `cpf` | `protestos-pf` | R$ 0,79 |
| 36 | `consulta-protestos-pj` | `cnpj` | `protestos-pj` | R$ 0,79 |
| 39 | `protestos-2` | `cpf` | `protestos-pf` | R$ 0,28 |
| 40 | `protestos-pj-2` | `cnpj` | `protestos-pj` | R$ 0,28 |
| 41 | `scpc-basico-pf` | `cpf` | `restricoes-pf` | R$ 0,20 |
| 42 | `crednet-pf` | `cpf` | `serasa-score-oficial-pf` | R$ 5,49 |
| 43 | `crednet-pj` | `cnpj` | `serasa-score-oficial-pj` | R$ 5,90 |
| 49 | `scpc-score-pf` | `cpf` | `scpc-score` | R$ 0,89 |
| 50 | `BVS acerta-essencial-positivo` | `cpf` | `essencial-positivo-new-pf` | R$ 1,29 |
| 52 | `divida-ativa-cadin-pf` | `cpf` | `divida-ativa-completa-pf` | R$ 0,19 |
| 53 | `protesto-nacional-informacoes-pf` | `cpf` | `protesto-nacional-sintese-cadastral-pf` | R$ 0,79 |
| 54 | `rating-avancado-restricoes-pf` | `cpf` | `scpc-rating-risco-feature-pf` | R$ 1,75 |
| 55 | `ccf-pf` | `cpf` | `ccf-pf` | R$ 0,20 |
| 56 | `classe-economica-renda-pf` | `cpf` | `sintese-classe-renda-pf` | R$ 0,15 |
| 57 | `scpc-net-portal-restricoes-pj` | `cnpj` | `scpc-net-portal-restricoes-pj` | R$ 2,49 |
| 58 | `BVS SCPC NET + PROTESTO + SCORE PJ` | `cnpj` | `scpc-net-portal-pj` | R$ 0,89 |
| 59 | `divida-ativa-cadin-pj` | `cnpj` | `divida-ativa-completa-pj` | R$ 0,19 |
| 60 | `protesto-nacional-sintese-cadastral-pj` | `cnpj` | `protesto-nacional-sintese-cadastral-pj` | R$ 0,79 |
| 61 | `rating-avancado-restricoes-pj` | `cnpj` | `sintese-cadastral-pj` | R$ 1,75 |
| 62 | `ccf-pj` | `cnpj` | `ccf-pj` | R$ 0,20 |
| 75 | `scr-pf-auto` | `cpf` | `scr-pf` | R$ 1,75 |
| 77 | `boa-vista-quod-acoes-pf` | `cpf` | `quod-pf`, `scpc-net-protesto-nacional-pf` | R$ 1,25 |
| 79 | `CADASTRAL LOCALIZA + CONTATOS + SÓCIOS CNPJ` | `cnpj` | `sintese-completa-socios-pj` | R$ 0,12 |
| 80 | `CADASTRAL LOCALIZA + CONTATOS + SÓCIOS CPF` | `cpf` | `sintese-completa-socios-pf` | R$ 0,15 |
| 81 | `consulta-celular` | `telefone` | `consulta-de-celular` | R$ 0,12 |
| 82 | `consulta-nome` | `nome` | `nome-plus-avancado` | R$ 0,15 |
| 83 | `classe-economica-renda-pf` | `cpf` | `sintese-classe-renda-pf` | R$ 0,12 |
| 86 | `crednet-protesto-pj` | `cnpj` | `serasa-score-oficial-pj` | R$ 5,49 |
| 88 | `BVS Define Risco Positivo + score PJ` | `cnpj` | `scpc_net_portal_score_feature_pj_new` | R$ 1,29 |
| 103 | `PROCESSOS JUDICIAIS BASICO PF` | `cpf` | `processos-basico-pf` | R$ 0,50 |
| 104 | `PROCESSOS JUDICIAIS BASICO PJ` | `cnpj` | `processos-basico-pj` | R$ 0,50 |
| 109 | `crednet-protesto-pf` | `cpf` | `serasa-score-oficial-pf` | R$ 5,90 |
| 115 | `spc-serasa-pf` | `cpf` | `serasa-ultra-pf` | R$ 5,49 |
| 116 | `spc-serasa-pj` | `cnpj` | `serasa-ultra-pj` | R$ 5,49 |
| 118 | `quod-cadastral-pf` | `cpf` | `quod-cadastral-pf` | R$ 0,59 |
| 119 | `quod-cadastral-pj` | `cnpj` | `quod-cadastral-pj` | R$ 0,79 |
| 124 | `raio-x-rating-avancado-pj` | `cnpj` | `scpc_sintese_pj_new` | R$ 9,90 |
| 125 | `raio-x-rating-premium-pf` | `cpf` | `scpc_crednet_sintese_pf_new` | R$ 15,90 |
| 126 | `raio-x-empresarial-rating-premium` | `cnpj` | `scpc_crednet_sintese_pj_new` | R$ 15,90 |
| 127 | `antecedentes-criminais` | `cpf` | `antecedentes-criminais` | R$ 0,80 |
| 128 | `SERASA + SPC CDL - PF V2` | `cpf` | `max-brasil-premium-pf` | R$ 4,90 |
| 129 | `SERASA + SPC CDL - PJ V2` | `cnpj` | `max-brasil-premium-pj` | R$ 5,90 |
| 130 | `scr-credenciado-pf` | `cpf`, `referenceMonth`, `referenceYear` | `scr-pf` | R$ 1,75 |
| 131 | `scr-bacen-credenciado-pj` | `cnpj`, `referenceMonth`, `referenceYear` | `scr-pj` | R$ 1,75 |
| 135 | `serasa-ultra-pf` | `cpf` | `serasa-score-oficial-pf` | R$ 5,49 |
| 136 | `serasa-ultra-pj` | `cnpj` | `serasa-score-oficial-pj` | R$ 4,90 |
| 138 | `SERASA CONTIGÊNCIA PF` | `cpf` | `serasa-contigencia-pf` | R$ 8,90 |
| 139 | `LOCALIZA BENS MOVEIS` | `cpfCnpj` | `veiculo-por-cpf-cnpj` | R$ 4,90 |
| 142 | `PROTESTO BUREAU PF` | `cpf` | `protesto-nacional-new-pf` | R$ 0,49 |
| 143 | `PROTESTO BUREAU PJ ` | `cnpj` | `protesto-nacional-new-pj` | R$ 0,79 |
| 146 | `RELSERASA RELATORIO SIMPLES  PF + SCORE + DECISÃO` | `cpf` | `sintese-completa-socios-pf`, `serasa-relatorio-simples-pf-contigencia` | R$ 4,90 |
| 147 | `SERASA RELATORIO SIMPLES  PJ + SCORE + DECISÃO` | `cnpj` | `sintese-completa-socios-pj`, `serasa-relatorio-simples-pj-contigencia` | R$ 4,90 |
| 148 | `SERASA + SPC CDL - PF` | `cpf` | `spc-serasa-cdl-pf` | R$ 5,49 |
| 149 | `SERASA + SPC CDL - PJ` | `cnpj` | `spc-serasa-cdl-pj` | R$ 5,49 |
| 150 | `Serasa Relatório Simples + SCORE OFICIAL PF` | `cpf` | `sintese-completa-socios-pf`, `serasa-simples-score-v2-pf` | R$ 4,50 |
| 151 | `serasa-relatorio-simples+ SCORE OFICIAL PJ` | `cnpj` | `sintese-completa-socios-pj`, `serasa-simples-score-v2-pj` | R$ 4,50 |
| 185 | `protesto-nacional-iptb-pf` | `cpf` | `protesto-nacional-iptb-pf` | R$ 2,00 |
| 186 | `protesto-nacional-iptb-pj` | `cnpj` | `protesto-nacional-iptb-pj` | R$ 2,00 |
| 187 | `scpc-net-protesto-nacional-pf` | `cpf` | `scpc-net-protesto-nacional-pf` | R$ 0,68 |
| 188 | `scpc-net-protesto-nacional-pj` | `cnpj` | `scpc-net-protesto-nacional-pj` | R$ 0,68 |
| 216 | `protesto nacional exclusivo` | `cpfCnpj` | `protesto-nacional-novo` | R$ 1,40 |
| 217 | `protesto-nacional-completo-data` | `cpfCnpj` | `protesto-data-completo` | R$ 1,80 |
| 219 | `scpc-net-exclusiva-pf` | `cpf` | `scpc-net-exclusiva-pf` | R$ 0,45 |
| 224 | `serasa-relatorio-simples-pf-score-decisao-24h` | `cpf` | `sintese-completa-socios-pf`, `serasa-simples-score-v2-pf`, `serasa-relatorio-simples-padronizado-pf` | R$ 4,90 |
| 225 | `serasa-relatorio-simples-pj-score-decisao-24h` | `cnpj` | `sintese-completa-socios-pj`, `serasa-simples-score-v2-pj`, `serasa-relatorio-simples-padronizado-pj` | R$ 4,90 |
