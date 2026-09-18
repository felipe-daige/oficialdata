---
status: em-andamento
atualizado: 2026-09-12
owner: Felipe
tags: [verticais, imobiliaria, due-diligence, checklist-do-cliente]
---

# Checklist do cliente — Anexo I: DO IMÓVEL (urbano, SP)

> **O que é:** conversão fiel da planilha `Lista Padrão Imóvel Urbano SP.xlsx` que o cliente enviou — o checklist
> real que o escritório preenche numa due diligence. Cada linha da planilha vira uma linha aqui, com
> o número original (`A<n>` = linha da planilha) e o estado na plataforma.
>
> **Aba:** `Anexo I - Do Imóvel`
> **Análise linha a linha e histórico:** [`anexo-imovel-sp.md`](anexo-imovel-sp.md)

## Placar

| | |
|---|---|
| 🟢 **Temos** (✅ + ⚠️) | **25** |
| 🟠 **Parcial** (🔨 + 🟡) | **3** |
| 🔴 **Não temos** (❌ + ⛔ + 🔒 + 🟠) | **5** |

Detalhe: ✅ **23** · ⚠️ **2** · 🟡 **3** · ❌ **5** · 📥 **2**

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

### Anexo I – do Imóvel

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|

### Identificação do Imóvel

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A4** | Endereço Completo do Imóvel | 📥 | Entrada — dado que o CLIENTE fornece — não é consulta |
| **A5** | Código de Contribuinte (IPTU) | 📥 | Entrada — dado que o CLIENTE fornece; é a chave do bloco de IPTU |

### Dados do Registro de Imóveis

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A8** | Matrícula / Registro de Imóveis | ✅ | `registradores_matricula` — R$ 12,84 (visualização) · `registradores_certidao` inteiro teor R$ 96,83 |
| **A9** | Ano de Abertura da Matrícula | ✅ | `registradores_matricula` — sai da própria matrícula |
| **A10** | Data de Expedição da Matrícula | ✅ | `registradores_matricula` — sai da própria matrícula |
| **A11** | Endereço (conforme matrícula) | ✅ | `registradores_matricula` — sai da própria matrícula |
| **A12** | Origem e Cadeia Dominial | ✅ | `registradores_matricula` — cadeia dominial, da matrícula |
| **A13** | Loteamento e Restrições Construtivas | ✅ | `registradores_matricula` — da matrícula; a planilha já qualifica "conforme certificado pelo RI" |
| **A14** | Área do Terreno | ✅ | `registradores_matricula` — "conforme matrícula" |
| **A15** | Área Construída | ✅ | `registradores_matricula` — "conforme [Av. Nº] da matrícula" |
| **A16** | Proprietário(s) Tabular(es) | ✅ | `registradores_matricula` — proprietários tabulares |
| **A17** | Proprietário(s) Anterior(es) (últimos 10 anos) | ✅ | `registradores_matricula` — proprietários anteriores (10 anos) |
| **A18** | Título(s) Aquisitivo(s) (últimos 20 anos) | ✅ | `registradores_matricula` — títulos aquisitivos (20 anos) |
| **A19** | Gravame(s)/Restrição(ões) | ✅ | `registradores_matricula` — gravames e restrições |
| **A20** | Registro/Averbação do Instrumento de Ocupação na Matrícula | ✅ | `registradores_matricula` — averbação de ocupação |
| **A21** | Regularizações | ✅ | `registradores_matricula` — pendências de regularização de titularidade |

### Informações Fiscais

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A26** | Certidão de Histórico de Contribuinte | ❌ | portal **DUC**, exige login gov.br/Senhaweb |
| **A27** | Valor Venal – Para fins de cálculo do IPTU (2026) | ❌ | DUC com login. ⚠️ **não confundir com A28**, que é o ITBI |
| **A28** | Valor Venal de Referência – Para fins de cálculo do ITBI (2026) | ✅ | `pref_sp_valor_referencia` — R$ 1,00 |
| **A29** | Certidão de Débitos de Tributos Imobiliários | 🟡 | contrato fechado — a origem **não responde a ninguém**, nem a IP limpo com navegador real |
| **A30** | Extrato de Débitos de Tributos Imobiliários | 🟡 | contrato fechado — idem A29 |
| **A31** | Certidão de Multas Administrativas e Extrato de Débitos (UNAI) | ✅ | `pref_sp_multas_unai` — R$ 18,25 (taxa R$ 14,60/lauda + margem) |

### Tombamento e Desapropriação

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A35** | Consulta ao Instituto do Patrimônio Histórico e Artístico Nacional (IPHAN) | ✅ | `geosampa_tombamento` — tombamento federal |
| **A36** | Certidão de Tombamento Municipal e Estadual (CONPRESP e CONDEPHAAT) | ✅ | `geosampa_tombamento` — contorna o Imperva do portal estadual |
| **A37** | Certidão de Desapropriação Municipal (DESAP) | ✅ | `geosampa_desapropriacao` |
| **A38** | Certidão de Melhoramento Viário | ✅ | `geosampa_melhoramento_viario` |
| **A39** | Consulta de Desapropriação pelo Metrô | ⚠️ | `geosampa_metro_cptm` — **TRIAGEM, não o ofício** — a planilha pede "protocolo nº" |
| **A40** | Consulta de Desapropriação pela CPTM | ⚠️ | `geosampa_metro_cptm` — idem A39 |

### Consultas Ambientais

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A44** | Consulta realizada junto ao Geosampa com relação ao Imóvel | ✅ | `geosampa_geotecnico` |
| **A45** | Consulta realizada junto à CETESB com relação ao Imóvel | ✅ | `geosampa_areas_contaminadas` — **por imóvel**, não por nome |
| **A46** | Certidão de Autos de Infração e Denúncias Municipais – Secretaria Municipal do Verde e do Meio Ambiente (SVMA) | ✅ | `svma_certidao_ambiental` — atendimento assistido |

### Regularidade da Edificação

| Linha | O que a planilha pede | Temos? | Fonte / motivo |
|---|---|---|---|
| **A50** | Certidão de Histórico de Edificação | ❌ | documento é do **DUC** (login) |
| **A51** | Certificado de Conclusão da Obra (Habite-se) ou Certificado de Regularidade da Edificação | ❌ | idem A50 |
| **A52** | Certidão Negativa de Débitos Relativos às Contribuições Previdenciárias e às Contribuições de Terceiros (CND do INSS) relativa à obra | 🟡 | `cnd_obra` — construída 2026-09-09, **gateada**: falta CNO real. 🔴 sem porta oficial — ver nota |
| **A53** | Regularização(ões) da Edificação | ❌ | deriva de A50/A51, que estão no DUC |

---

## ⚠️ As três notas que mudam a leitura do placar

**1. A52 (CND de obra) não depende só de fonte — depende da ENTRADA.** A planilha pede a certidão
mas **não fornece o CNO**, e o CNO é a chave da consulta. Medido em 2026-09-12: **não existe porta
oficial automatizada** para ela — a API Consulta CND do SERPRO aceita só CNPJ/CPF/NIRF, o Integra
Contador tem 119 serviços e nenhum de obra, e o Sero é sistema do e-CAC sem API pública.
🔴 **E o CNO não se deriva de matrícula, SQL nem do CNPJ do incorporador.** A pergunta que destrava
é de negócio: *de onde o escritório tira o CNO hoje?*

**2. O bloco do DUC é decisão de produto, não engenharia.** A26, A27, A50, A51 e — por consequência
— A53 saem todos do mesmo portal, atrás de login gov.br/Senhaweb. São **5 das 33 linhas**: o maior
bloco vermelho, e ele cai inteiro se a decisão sobre usar credencial do cliente for tomada.

**3. A39/A40 entregam TRIAGEM, não o ofício.** A planilha pede *"protocolo nº"* do Metrô e da CPTM;
a camada municipal diz se vale abrir o requerimento. A ressalva vai em toda resposta, inclusive na
negativa.
