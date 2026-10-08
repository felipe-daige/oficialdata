---
status: em-andamento
atualizado: 2026-09-12
owner: Felipe
tags: [verticais, imobiliaria, due-diligence, checklist-do-cliente]
---

# Checklist do cliente — Anexo III: DO(S) ANTECESSOR(ES) (SP)

> **O que é:** conversão fiel da planilha `Lista Padrão Antecessor(es) SP.xlsx` que o cliente enviou — o checklist
> real que o escritório preenche numa due diligence. Cada linha da planilha vira uma linha aqui, com
> o número original (`A<n>` = linha da planilha) e o estado na plataforma.
>
> **Aba:** `Anexo IV - Antecessor(es)`
> **Análise linha a linha e histórico:** [`anexo-antecessores-sp.md`](anexo-antecessores-sp.md)

## Placar

| | |
|---|---|
| 🟢 **Temos** (✅ + ⚠️) | **74** |
| 🟠 **Parcial** (🔨 + 🟡) | **6** |
| 🔴 **Não temos** (❌ + ⛔ + 🔒 + 🟠) | **6** |

Detalhe: ✅ **72** · ⚠️ **2** · 🔨 **2** · 🟡 **4** · 🟠 **2** · 🔒 **2** · ⛔ **2** · 📥 **2**

| Símbolo | Significa |
|---|---|
| ✅ | **temos** — vendendo na vitrine hoje |
| ⚠️ | temos, com ressalva que muda o que o cliente recebe |
| 🔨 | construída, aguardando a 1ª entrega real |
| 🟡 | parcial — falta um passo conhecido |
| 🟠 | caminho achado, falta construir |
| 🔒 | bloqueada por credencial de terceiro |
| ❌ | **não temos** — sem caminho hoje |
| ⛔ | impossível por desenho |
| 📥 | entrada: dado que o cliente fornece |

## As demandas, linha a linha

## 👤 Bloco 1 — Antecessor PESSOA FÍSICA (A3–A66)

### Anexo III – Do(s) Antecessor(es)

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A3** | [NOME COMPLETO] / CPF nº [-] \| RG nº [-] SSP/[-] / Domicílio: [-] | 📥 | Entrada — identificação da PF — dado que o CLIENTE fornece |

### Documentos Pessoais

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A6** | Situação Cadastral (CPF) | ✅ | `cadastro_pf` |

### Consultas Societárias

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A9** | Certidão de Participação Societária (JUCESP) | 🟠 | JUCESP Online, *Certidão Específica … Participação Societária* (`IDProduto=13`) — caminho achado, falta construir |
| **A10** | Certidão de Participação Societária (Cartório Civil de Pessoa Jurídica – SP) | 🟡 | `cartorio_pj_certidao` — construída (assistida) — falta medir o emolumento na central |
| **A11** | Consulta de Sócios (JUCESP) | ✅ | `jucesp_nire_socio` |

### Documentos Fiscais

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A14** | Ficha do CCM (Município de SP) | ✅ | `pref_sp_ccm` |
| **A15** | CND da Receita Federal (RFB/PGFN) | ✅ | `cnd_federal` — 🔴 hoje pela InfoSimples (R$ 0,30); robô próprio barrado pelo `023` — ver `rpa/cnd-federal.md` |
| **A16** | Certidão Fiscal Estadual da Dívida Ativa (SP) | ⚠️ | `pge_sp_cndt` — e-CRDA — **vende sem nunca ter emitido** |
| **A17** | Certidão Fiscal Estadual de Débitos Não Inscritos em Dívida Ativa (SP) | ✅ | `cnd_estadual` |
| **A18** | Certidão Negativa de Débitos Municipais (SP) | ✅ | `cnd_municipal` |
| **A19** | Consulta ao CADIN Estadual (SP) | ✅ | `sefaz_sp_cadin` |
| **A20** | Consulta ao CADIN Federal | ⛔ | **impossível sobre terceiro** — só o contribuinte, com gov.br Prata/Ouro dele |
| **A21** | Certificado de Regularidade do FGTS (CEF) | ✅ | `crf_fgts` |
| **A22** | Consulta à Lista de Devedores da Procuradoria Geral da Fazenda Nacional | ✅ | `pgfn_devedores` |

### Certidões Ambientais

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A25** | Certidão de Regularidade (IBAMA) | ✅ | `ibama_regularidade` |
| **A26** | Certidão Negativa de Débitos (IBAMA) | ✅ | `ibama_debitos` |
| **A27** | Certidão Negativa de Embargos (IBAMA) | ✅ | `ibama_embargos` |
| **A28** | Certidão Negativa (CETESB/SP) | ✅ | `cetesb_cnd` — assistida, R$ 192,10 |
| **A29** | Certidão Negativa de Multas de Auto de Infração Ambiental (AIASIGAM/SP) | 🔒 | Portal AIA atrás do **login SEMIL** (credencial de terceiro) |
| **A30** | Certidão de Autos de Infração e Denúncias (SVMA/SP) | ✅ | `svma_certidao_ambiental` — assistida, exige documento do imóvel |

### Protestos

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A33** | Consulta de Protestos – CENPROT Nacional | ✅ | `protestos` — base nacional |
| **A34** | Certidão de Protestos (SP) | ✅ | `cenprot_sp_protestos` |

### Ministério Público

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A37** | Certidão Cível (MPSP) | ✅ | `certidao_mpsp_civel` — robô próprio |
| **A38** | Certidão Criminal (MPSP) | ✅ | `certidao_mpsp_criminal` — robô próprio |
| **A39** | Certidão de Proc. Adm., Inquéritos Civis e Investigações Criminais (MPF) | ✅ | `certidao_mpf` |
| **A40** | Certidão Negativa de Feitos para Fins Gerais (MPT 2ª Região) | ✅ | `certidao_mpt` — cobre PRT1–24 numa chamada |

### Certidões Forenses Estaduais Cíveis

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A43** | Certidão de Distribuição de Ações Cíveis 1º Grau - E-SAJ (TJSP) | ✅ | `certidao_tjsp_civel` — `modelo=4` |
| **A44** | Certidão de Distribuição de Ações Cíveis 2º Grau - E-SAJ (TJSP) | ✅ | `certidao_tjsp_civel_2grau` — `instancia=2` |
| **A45** | Certidão de Distribuição de Ações Cíveis 1º Grau - E-PROC (TJSP) | ✅ | `certidao_tjsp` — religada 2026-09-10 |
| **A46** | Certidão de Distribuição de Ações Cíveis 2º Grau - E-PROC (TJSP) | ✅ | `certidao_tjsp_civel_2grau` — o PDF declara "SAJ **e eproc**" |

### Certidões Forenses Estaduais Criminais

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A49** | Certidão de Distribuição de Ações Criminais 1º Grau - E-SAJ (TJSP) | ✅ | `certidao_tjsp_criminal` — `modelo=6` |
| **A50** | Certidão de Distribuição de Ações Criminais 2º Grau - E-SAJ (TJSP) | 🔨 | `certidao_tjsp_criminal_2grau` — construída 2026-09-10; requerimento por e-mail, aguarda 1º deferimento |
| **A51** | Certidão de Execuções Criminais - ESAJ (TJSP) | ✅ | `certidao_tjsp_execucao_penal` — `modelo=7` |
| **A52** | Certidão de Distribuição de Ações Criminais 1º Grau - E-PROC (TJSP) | ✅ | `certidao_tjsp_criminal_eproc` — vendendo desde 2026-09-10 |

### Certidões Forenses Federais Cíveis

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A55** | Certidão Forense da Justiça Federal 1º Grau – Cível (SP) | ✅ | `certidao_trf` — o documento do CJF sai **unificado** por região |
| **A56** | Certidão Forense da Justiça Federal 2º Grau – Cível (SP) | ✅ | `certidao_trf` — mesma peça de A55 |

### Certidões Forenses Federais Criminais

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A59** | Certidão Forense da Justiça Federal 1º Grau – Criminal (SP) | ✅ | `certidao_trf_criminal` — `tipo=2` |
| **A60** | Certidão Forense da Justiça Federal 2º Grau – Criminal (SP) | ✅ | `certidao_trf_criminal` — mesma peça de A59 |


## 🏢 Bloco 2 — Antecessor PESSOA JURÍDICA (A68–A132)

### Certidões Trabalhistas

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A63** | Certidão Forense Trabalhista – Processos Físicos (TRT 2ª Região) | ✅ | `ceat_trt` |
| **A64** | Certidão Forense Trabalhista – Processos Eletrônicos (TRT 2ª Região) | ✅ | `ceat_trt_digital` — vende em PF e PJ |
| **A65** | CND Trabalhista (TST) | ✅ | `cndt` — API JSON própria |
| **A66** | Certidão de Débitos e Consulta de Autos de Infração Trabalhista (SIT/MTE) | ✅ | `mte_certidao_debitos` |
| **A68** | [RAZÃO SOCIAL] / CNPJ nº [-] \| NIRE nº [-] / Sede: [-] | 📥 | Entrada — identificação da PJ — dado que o CLIENTE fornece |
| **A70** | Comprovante de Inscrição no CNPJ | 🟡 | `cadastro` — entrega os DADOS; o papel oficial (`receita-federal/cnpj`) foi decidido "não implementar" em 2026-08-20 |
| **A71** | Certidão Simplificada (JUCESP) | ✅ | `jucesp_simplificada` |
| **A72** | Ficha Cadastral Completa (JUCESP) | ✅ | `jucesp_completa` |
| **A73** | Última Alteração e Consolidação do Contrato Social / Estatuto Social (JUCESP) | ✅ | `jucesp_documentos` — relação de atos → inteiro teor |
| **A74** | Certidão de Participação Societária (JUCESP) | 🟠 | = A9 — JUCESP Online, caminho achado, falta construir |
| **A75** | Certidão de Participação Societária (Cartório Civil de Pessoa Jurídica – SP) | 🟡 | `cartorio_pj_certidao` — = A10 |
| **A76** | Consulta de Sócios (JUCESP) | ✅ | `jucesp_nire_socio` — = A11 |
| **A77** | Comprovante de Inscrição no CNPJ | 🟡 | `cadastro` — = A70 (a planilha repete a linha) |

### Documentos Fiscais

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A80** | Ficha do CCM (Município de SP) | ✅ | `pref_sp_ccm` — = A14 |
| **A81** | CND da Receita Federal (RFB/PGFN) | ✅ | `cnd_federal` — = A15 — hoje pela InfoSimples (R$ 0,30); robô próprio barrado pelo `023` |
| **A82** | Certidão Fiscal Estadual da Dívida Ativa (SP) | ⚠️ | `pge_sp_cndt` — = A16 — **vende sem nunca ter emitido** |
| **A83** | Certidão Fiscal Estadual de Débitos Não Inscritos em Dívida Ativa (SP) | ✅ | `cnd_estadual` — = A17 |
| **A84** | Certidão Negativa de Débitos Municipais (SP) | ✅ | `cnd_municipal` — = A18 |
| **A85** | Consulta ao CADIN Estadual (SP) | ✅ | `sefaz_sp_cadin` — = A19 |
| **A86** | Consulta ao CADIN Federal | ⛔ | = A20 — **impossível sobre terceiro** |
| **A87** | Certificado de Regularidade do FGTS (CEF) | ✅ | `crf_fgts` — = A21 |
| **A88** | Consulta à Lista de Devedores da Procuradoria Geral da Fazenda Nacional | ✅ | `pgfn_devedores` — = A22 |

### Certidões Ambientais

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A91** | Certidão de Regularidade (IBAMA) | ✅ | `ibama_regularidade` — = A25 |
| **A92** | Certidão Negativa de Débitos (IBAMA) | ✅ | `ibama_debitos` — = A26 |
| **A93** | Certidão Negativa de Embargos (IBAMA) | ✅ | `ibama_embargos` — = A27 |
| **A94** | Certidão Negativa (CETESB/SP) | ✅ | `cetesb_cnd` — = A28 — assistida, R$ 192,10 |
| **A95** | Certidão Negativa de Multas de Auto de Infração Ambiental (AIASIGAM/SP) | 🔒 | = A29 — Portal AIA atrás do **login SEMIL** |
| **A96** | Certidão de Autos de Infração e Denúncias (SVMA/SP) | ✅ | `svma_certidao_ambiental` — = A30 — assistida |

### Protestos

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A99** | Consulta de Protestos – CENPROT Nacional | ✅ | `protestos` — = A33 — base nacional |
| **A100** | Certidão de Protestos (SP) | ✅ | `cenprot_sp_protestos` — = A34 |

### Ministério Público

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A103** | Certidão Cível (MPSP) | ✅ | `certidao_mpsp_civel` — = A37 — robô próprio |
| **A104** | Certidão Criminal (MPSP) | ✅ | `certidao_mpsp_criminal` — = A38 — robô próprio |
| **A105** | Certidão de Proc. Adm., Inquéritos Civis e Investigações Criminais (MPF) | ✅ | `certidao_mpf` — = A39 |
| **A106** | Certidão Negativa de Feitos para Fins Gerais (MPT 2ª Região) | ✅ | `certidao_mpt` — = A40 — cobre PRT1–24 numa chamada |

### Certidões Forenses Estaduais Cíveis

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A109** | Certidão de Distribuição de Ações Cíveis 1º Grau - E-SAJ (TJSP) | ✅ | `certidao_tjsp_civel` — = A43 |
| **A110** | Certidão de Distribuição de Ações Cíveis 2º Grau - E-SAJ (TJSP) | ✅ | `certidao_tjsp_civel_2grau` — = A44 |
| **A111** | Certidão de Distribuição de Ações Cíveis 1º Grau - E-PROC (TJSP) | ✅ | `certidao_tjsp` — = A45 — religada 2026-09-10 |
| **A112** | Certidão de Distribuição de Ações Cíveis 2º Grau - E-PROC (TJSP) | ✅ | `certidao_tjsp_civel_2grau` — = A46 — o PDF declara "SAJ **e eproc**" |

### Certidões Forenses Estaduais Criminais

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A115** | Certidão de Distribuição de Ações Criminais 1º Grau - E-SAJ (TJSP) | ✅ | `certidao_tjsp_criminal` — **vende em PJ** desde 2026-09-10 — certidão 4557964 |
| **A116** | Certidão de Distribuição de Ações Criminais 2º Grau - E-SAJ (TJSP) | 🔨 | `certidao_tjsp_criminal_2grau` — = A50 — aguarda o 1º deferimento |
| **A117** | Certidão de Execuções Criminais - ESAJ (TJSP) | ✅ | `certidao_tjsp_execucao_penal` — **vende em PJ** — certidão 4558014 |
| **A118** | Certidão de Distribuição de Ações Criminais 1º Grau - E-PROC (TJSP) | ✅ | `certidao_tjsp_criminal_eproc` — = A52 — vendendo desde 2026-09-10 |

### Certidões Forenses Federais Cíveis

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A121** | Certidão Forense da Justiça Federal 1º Grau – Cível (SP) | ✅ | `certidao_trf` — = A55 — documento do CJF sai **unificado** por região |
| **A122** | Certidão Forense da Justiça Federal 2º Grau – Cível (SP) | ✅ | `certidao_trf` — = A56 — mesma peça |

### Certidões Forenses Federais Criminais

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A125** | Certidão Forense da Justiça Federal 1º Grau – Criminal (SP) | ✅ | `certidao_trf_criminal` — = A59 |
| **A126** | Certidão Forense da Justiça Federal 2º Grau – Criminal (SP) | ✅ | `certidao_trf_criminal` — = A60 — mesma peça |

### Certidões Trabalhistas

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A129** | Certidão Forense Trabalhista – Processos Físicos (TRT 2ª Região) | ✅ | `ceat_trt` — = A63 |
| **A130** | Certidão Forense Trabalhista – Processos Eletrônicos (TRT 2ª Região) | ✅ | `ceat_trt_digital` — = A64 — vende em PF e PJ |
| **A131** | CND Trabalhista (TST) | ✅ | `cndt` — = A65 — API JSON própria |
| **A132** | Certidão de Débitos e Consulta de Autos de Infração Trabalhista (SIT/MTE) | ✅ | `mte_certidao_debitos` — = A66 |

---

## ⚠️ Notas

**1. A planilha tem dois blocos espelhados:** antecessor **pessoa física** (A3–A66) e **pessoa
jurídica** (A68–A132), com a mesma lista. O deslocamento é de **+66 linhas** — por isso as
observações apontam "= A<n>" quando a fonte é a mesma.

**2. Divergência dentro do próprio arquivo:** a célula de título diz *"ANEXO III"*, mas a aba se
chama *"Anexo IV - Antecessor(es)"*. Mantido como veio; nossos docs tratam como **Anexo III**.

**3. A20/A86 (CADIN Federal) é impossível por desenho**, não é falta de construção: consulta sobre
terceiro não existe como serviço — só o próprio contribuinte, com gov.br Prata/Ouro dele.

**4. A16/A82 (e-CRDA da PGE-SP) vende sem nunca ter emitido.** É a única linha ⚠️ por risco de
entrega, não por escopo — vale conferir antes de prometer ao cliente.

**5. A15/A81 (CND da Receita) sai HOJE pela InfoSimples a R$ 0,30.** O robô próprio está barrado
pelo `023`; existe porta oficial (API Consulta CND do SERPRO, que consulta terceiros e usa o
e-CNPJ que já temos), pendente de cotação. Ver [`../../plataforma/rpa/cnd-federal.md`](../../provedores/receita-federal/cnd-federal.md).
