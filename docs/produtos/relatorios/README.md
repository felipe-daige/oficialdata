---
status: em-andamento
atualizado: 2026-10-07
owner: Felipe
tags: [produtos, relatorios, dossie, due-diligence, comercial]
---

# Relatórios vendáveis (dossiês de due diligence)

> **Spec em construção.** Primeiro passo: o inventário do que já existe (§2). Os relatórios serão
> detalhados **um de cada vez** (§4), cada um com conteúdo, fontes, preço e entrega.
> Pesquisa de mercado que motivou: §3 (07/10/2026).

## Documentos neste diretório

| Status | Doc | Assunto |
|---|---|---|
| em-andamento | [`r1-pessoa-empresa.md`](r1-pessoa-empresa.md) | R1: Essencial construído (só admin), Completo "Em breve" |
| em-andamento | [`r3-busca-de-bens.md`](r3-busca-de-bens.md) | R3 construído, só admin; teste pago CPF/SP manual pelo usuário; caixa ONR liberado |
| em-andamento | [`r4-inquilino.md`](r4-inquilino.md) | R4 construído, só admin: parecer de locação, crédito Sollos (sem CCF/sócios) e despejo |

## 1. Contexto

Hoje vendemos **consulta avulsa por fonte** (R$ 2,99 a R$ 9,90 no Gratuito). O mercado vende
**relatório pronto**: várias fontes num PDF com resumo e semáforo de risco, por **10 a 1.000 vezes**
o preço de uma consulta. A pergunta desta spec: que relatórios montamos com as fontes que já temos,
para quem e por quanto.

## 2. O que já temos (conferido no código e no banco em 2026-10-07)

### 2.1 Relatórios em PDF já no ar

| Relatório | Rota | O que tem | Cobra? |
|---|---|---|---|
| **Dossiê investigativo** (canvas) | `POST /app/investigacao/{id}/dossie` | `.zip` com relatório de ~39 páginas, apresentação, `.docx`, PNG da rede, CSV/JSON, anexos e manifesto SHA-256, mais leitura por IA. Roda na fila (`GerarDossieInvestigacaoJob`) | **R$ 30,00** fixo (`DossiePedidoService::PRECO`); grátis só no `enterprise`. 4 pedidos feitos em produção |
| Dossiê do participante / cliente | `GET /app/participante/{id}/dossie` · `/app/cliente/{id}/dossie` (+ lote) | identificação, regularidade e score (CNPJ) ou risco de crédito (CPF), certidões e fontes, movimentação EFD, infográficos | não, é export |
| PDF da consulta (lote) | `GET /app/consulta/lote/{id}/baixar` | capa, panorama do lote, resultado por fonte, comprovantes, crédito da reforma | não, é export |
| Comprovante por fonte | `GET /app/consulta/resultado/{r}/comprovante/{fonte}` | PDF oficial da certidão arquivado | não |
| Relatório do processo | `GET /app/processos/{id}/relatorio.pdf` (+ lote até 40) | partes, valor atualizado, linha do tempo | não |
| Relatório de bens (acervo) | `GET /app/bens/relatorio.pdf` · `/app/bens/{tipo}/{id}/relatorio.pdf` | bens achados por período ou por alvo. Nenhuma tela aponta para ele | não |

O padrão visual é compartilhado (`App\Support\PdfReport` + `reports/layout`), com hash do
documento e senha de abertura opcional. Ver [`relatorios-pdf/pdf-executivo-redesign.md`](../relatorios-pdf/pdf-executivo-redesign.md).

### 2.2 Kits de consulta (pacote de fontes com desconto, tabela `consulta_kits`)

O kit é o **embrião** do relatório: já agrupa as fontes, mas entrega o resultado da consulta, sem
leitura consolidada.

| Kit (ativo) | Fontes | Desconto |
|---|---|---|
| Due Diligence do Vendedor (PJ) | cadastro, CND federal/estadual/municipal, PGFN, CNDT, CEAT TRT, TRF, STJ, improbidade, CEIS, CNEP | 15% |
| Due Diligence do Vendedor (PF) | cadastro PF, CND federal, CNDT, STJ, TRF, MPF, PGFN, MTE, improbidade, CEIS, CNEP | 15% |
| Locação — Inquilino | cadastro PF, CND federal, CNDT, PGFN | 10% |
| Kit Due Diligence (CNPJ) | 6 CNDs fiscais + STJ, TRF, TRT, MPT, MPF, TCU, improbidade, CEIS, CNEP, protestos, falências | 15% |
| Kit Contencioso | STJ, TRF, TRT, MPT, MPF, protestos, falências | 0% |
| Kit Licitação | CNDs + FGTS + CNDT + SINTEGRA + TCU + CEIS + CNEP | 10% |
| Busca de Bens | SPU, SIGEF, INPI, BCB valores a receber | 10% |
| Complemento São Paulo | TJSP e-SAJ 1º/2º grau, PGE-SP, CADIN SP, protestos SP | 10% |

Os kits fiscais do contador (gratuito, licitação, compliance) seguem fora deste escopo.

### 2.3 Peças prontas que um relatório reaproveita

- **Fontes:** cerca de 185 à venda, com custo quase zero nas nossas (robô e base própria). Processos
  por tribunal, certidões, sanções, PGFN em base própria, protestos, busca de bens (ONR, SPU,
  SIGEF, INPI, BCB), matrícula e inteiro teor (RI Digital), investigação de pessoa.
- **Rede do alvo:** `GrafoService`, `DossieDoNo` (8 blocos por documento + 7 correlações) e
  `RelacoesDoAlvo` (empresas, pessoas, contatos).
- **Score:** `participante_scores` (Score Fiscal) e `Participante::classificarSituacao`, que é o
  critério de "situação regular".
- **Leitura por IA:** `LeituraAssistida`.
- **Monitoramento contínuo** de CNPJ e de processo (base para vender "relatório + vigilância").

### 2.4 O que falta (lacunas medidas)

- Nenhum relatório é vendido como **produto com nome e preço** na vitrine. O dossiê de R$ 30 só
  aparece dentro do canvas.
- Não existe **semáforo de risco consolidado** por alvo (o mercado vende isso).
- O kit não gera relatório: o cliente recebe o lote, não um documento único com conclusão.
- O dossiê investigativo foi avaliado como "ruim, mas já é um começo" em 2026-08-28. O acabamento
  está pendente em [`investigacao/relatorio-investigativo-plano.md`](../investigacao/relatorio-investigativo-plano.md).
- ⚠️ `DossiePedidoService::precoPara` decide a gratuidade por `planFor()` e só para `enterprise`.
  Isso contraria a regra de `planoContratado()`, e o Comercial da escada 2026-10 fica de fora.
  Revisar quando o preço do dossiê for definido.

## 3. Mercado (pesquisa de 2026-10-07)

| Tipo | Faixa de preço | Exemplos |
|---|---|---|
| Pessoa ou empresa (processos, protestos, sanções) | R$ 15 a R$ 50 | Data Engine R$ 15/25 · CapScore R$ 29 · Detetive Jurídico R$ 49 · MonitorCNPJ R$ 49,90 |
| Compra de imóvel (vendedor + matrícula) | R$ 60 a R$ 1.600 | imóvelDoc R$ 60/pessoa · Análise Matrícula R$ 49,90 · Certidão Expressa R$ 1.298 · Regularizo R$ 1.587 |
| Busca de bens | R$ 5 a R$ 500 (plataforma) · até R$ 19 mil (analista) | eDossiê R$ 5 a R$ 500 · BuscaAtivos R$ 4.990 a R$ 18.990 |
| Corporativo | sob contrato | Kronoos, uplexis, Neoway, dbdireto |

O que eles vendem além do dado: semáforo ou score de risco, resumo com IA, fonte e data por dado,
monitoramento mensal (MonitorCNPJ R$ 29,90 por CNPJ/mês). Benchmark detalhado do dossiê
investigativo: [`investigacao/dossie-exportavel-prospeccao.md`](../investigacao/dossie-exportavel-prospeccao.md) §2.

## 4. Relatórios a detalhar (um de cada vez)

- [ ] **R1 — Dossiê de pessoa ou empresa** (due diligence de CPF/CNPJ). **Design aprovado em
      2026-10-07: [`r1-pessoa-empresa.md`](r1-pessoa-empresa.md)** — tela própria, não kit;
      Essencial R$ 39 (+ R$ 9,90/UF), Completo "Em breve".
- [ ] **R2 — Dossiê de compra de imóvel** (vendedor + matrícula). Ponto de partida: kits do
      vendedor PF/PJ + RI Digital. Âncora: R$ 149 a R$ 299 + emolumento.
- [ ] **R3 — Relatório de busca de bens** (execução). **Spec pronta em 2026-10-07:
      [`r3-busca-de-bens.md`](r3-busca-de-bens.md)** — R$ 99 + empresas extras + pesquisa de imóveis por UF.

### R1 — Dossiê de pessoa ou empresa (rascunho de 2026-10-07)

Pergunta que responde: **"posso fazer negócio com este CPF/CNPJ?"**

| # | Bloco | CNPJ | CPF | Temos? |
|---|---|---|---|---|
| 1 | **Resumo:** semáforo, 3 a 5 achados, leitura por IA | ✓ | ✓ | peças sim (`LeituraAssistida`, score); semáforo consolidado **não** |
| 2 | **Identificação** | cadastro RFB (situação, CNAE, capital, abertura, endereço, regime) | `cadastro_pf` (situação na Receita) | ✓ |
| 3 | **Vínculos societários** | QSA (sócios e administradores) | empresas em que é sócio (base RFB própria) | ✓ |
| 4 | **Processos** | TJ da UF + TRF + TRTs + STJ (polo, assunto, valor, distribuição) | idem | ✓, mas cobertura de TJ **varia por UF** |
| 5 | **Certidões** | CND federal/estadual/municipal, FGTS, CNDT, cível/criminal do TJ, TRF, STJ, MPF | CND federal, CNDT, cível/criminal do TJ, TRF, STJ, MPF | ✓ |
| 6 | **Dívidas e restrições** | dívida ativa PGFN (base própria), protestos, falência e recuperação, CADIN SP | PGFN, protestos, CADIN SP | ✓ (protestos é a mais cara) |
| 7 | **Sanções e compliance** | CEIS, CNEP, TCU, improbidade, trabalho escravo, OFAC, ONU, offshore, CVM, CARF | CEIS, CNEP, improbidade, OFAC, ONU | ✓ |
| 8 | **Proveniência** | fonte, data e comprovante de cada dado | idem | ✓ (comprovante arquivado) |

**O mercado tem e nós não temos:** score de crédito e renda presumida (bureau), lista de PEP e
mídia negativa.

**Bloco 9 — dados privados (proposta de 2026-10-07).** O pedido é usar bases privadas no
relatório, citadas como "base privada" sem nomear o fornecedor.

**Fornecedor escolhido: Consultei** (decisão do Felipe em 2026-10-07; Direct Data descartada para os
relatórios). Proposta comercial de 25/09/2026 para a AIVRA: API, pré-pago, sem setup nem
mensalidade, recarga mínima R$ 100, validade de 10 dias (vencida em 05/10). Site:
`iconsultei.com.br`. Original na raiz do repo: `Proposta-Consultei-AIVRA.pdf` (preços abaixo
conferidos no PDF; o `.md` irmão é OCR com erros).

| Serviço | CPF | CNPJ |
|---|---|---|
| Boa Vista + Score | R$ 2,90 | R$ 2,90 |
| Boa Vista SCPC | R$ 1,40 | R$ 1,40 |
| Boa Vista Acerta Mais Positivo | R$ 6,95 | — |
| Boa Vista Acerta Completo Positivo | R$ 7,95 | — |
| Boa Vista Define Negócio Positivo | — | R$ 7,95 |
| Boa Vista Define Limite Positivo | — | R$ 7,95 |
| Quod | R$ 3,20 | R$ 3,20 |
| Quod + Score | R$ 3,50 | R$ 3,50 |
| Quod + Renda / + Faturamento | R$ 1,29 (renda) | R$ 1,69 (faturamento) |
| Quod Cadastral | R$ 0,99 | R$ 1,29 |
| SCR + Score (Bacen) | R$ 5,90 | |
| CCF (cheque sem fundo) | R$ 1,50 | |
| CADIN PGFN | R$ 3,30 | |
| Protesto SP | R$ 0,36 | |
| Veículos por CPF/CNPJ | R$ 5,90 | |
| PEP | R$ 1,00 | |
| Bacen Sanções | R$ 1,00 | |
| Sanções OFAC, UE/Reino Unido, Brasil, Austrália, FBI, Suíça, Canadá, Offshore | R$ 1,00 cada | |

O que entra no R1: **score de crédito, renda/faturamento presumido, SCR, CCF, PEP e veículos** — as
lacunas do §R1. OFAC, ONU, offshore e PGFN já temos de graça ou mais barato (não comprar).

| Origem | Regra no relatório |
|---|---|
| **Consultei** (bureaus Boa Vista, Quod, SCR) | rotulada "base privada" e marcada como **indício**, nunca como registro oficial |
| **Skynet** (bot Telegram) | só na conta já habilitada (`advocacia.fontes_liberacao_por_conta`); o relatório **não pode** contornar esse gate |

Não nomear o fornecedor é prática do mercado. A linha que não se cruza é apresentar indício de base
privada como dado oficial. Antes de plugar: ler o contrato da Consultei sobre **revenda e
finalidade de uso** (dado de bureau costuma exigir finalidade de crédito declarada).

**Decisões do R1:** ver [`r1-pessoa-empresa.md`](r1-pessoa-empresa.md) §3 e §12.

**Bloco 9 — dados privados (proposta de 2026-10-07).** O pedido é usar bases privadas no
relatório, citadas como "base privada" sem nomear o fornecedor.

**Fornecedor escolhido: Consultei** (decisão do Felipe em 2026-10-07; Direct Data descartada para os
relatórios). Proposta comercial de 25/09/2026 para a AIVRA: API, pré-pago, sem setup nem
mensalidade, recarga mínima R$ 100, validade de 10 dias (vencida em 05/10). Site:
`iconsultei.com.br`. Original na raiz do repo: `Proposta-Consultei-AIVRA.pdf` (preços abaixo
conferidos no PDF; o `.md` irmão é OCR com erros).

| Serviço | CPF | CNPJ |
|---|---|---|
| Boa Vista + Score | R$ 2,90 | R$ 2,90 |
| Boa Vista SCPC | R$ 1,40 | R$ 1,40 |
| Boa Vista Acerta Mais Positivo | R$ 6,95 | — |
| Boa Vista Acerta Completo Positivo | R$ 7,95 | — |
| Boa Vista Define Negócio Positivo | — | R$ 7,95 |
| Boa Vista Define Limite Positivo | — | R$ 7,95 |
| Quod | R$ 3,20 | R$ 3,20 |
| Quod + Score | R$ 3,50 | R$ 3,50 |
| Quod + Renda / + Faturamento | R$ 1,29 (renda) | R$ 1,69 (faturamento) |
| Quod Cadastral | R$ 0,99 | R$ 1,29 |
| SCR + Score (Bacen) | R$ 5,90 | |
| CCF (cheque sem fundo) | R$ 1,50 | |
| CADIN PGFN | R$ 3,30 | |
| Protesto SP | R$ 0,36 | |
| Veículos por CPF/CNPJ | R$ 5,90 | |
| PEP | R$ 1,00 | |
| Bacen Sanções | R$ 1,00 | |
| Sanções OFAC, UE/Reino Unido, Brasil, Austrália, FBI, Suíça, Canadá, Offshore | R$ 1,00 cada | |

O que entra no R1: **score de crédito, renda/faturamento presumido, SCR, CCF, PEP e veículos** — as
lacunas do §R1. OFAC, ONU, offshore e PGFN já temos de graça ou mais barato (não comprar).

| Origem | Regra no relatório |
|---|---|
| **Consultei** (bureaus Boa Vista, Quod, SCR) | rotulada "base privada" e marcada como **indício**, nunca como registro oficial |
| **Skynet** (bot Telegram) | só na conta já habilitada (`advocacia.fontes_liberacao_por_conta`); o relatório **não pode** contornar esse gate |

Não nomear o fornecedor é prática do mercado. A linha que não se cruza é apresentar indício de base
privada como dado oficial. Antes de plugar: ler o contrato da Consultei sobre **revenda e
finalidade de uso** (dado de bureau costuma exigir finalidade de crédito declarada).

**A decidir:**
- Uma versão (completa) ou duas (essencial e completa)?
- O TJ consultado é o da UF do endereço, ou o cliente escolhe as UFs?
- Bens entram como bloco leve (SPU, SIGEF, INPI, BCB) ou ficam só no R3?
- Monitoramento mensal como adicional?
- Custo por relatório e preço por plano.

Para cada um: público · pergunta que responde · fontes obrigatórias e opcionais · leitura e semáforo ·
formato de entrega · prazo · preço por plano · custo · o que já existe e o que é novo.

## 5. Decisões

_(nenhuma ainda)_

## Log

- 2026-10-07 — spec aberta com inventário conferido no código e no banco e pesquisa de mercado.
- 2026-10-07 — R1 Essencial construído e no ar só para admin ([`r1-pessoa-empresa.md`](r1-pessoa-empresa.md) §14).
- 2026-10-07 — spec do R3 (busca de bens) escrita para execução ([`r3-busca-de-bens.md`](r3-busca-de-bens.md)).

- 2026-10-07 — R3 construído (admin), busca nacional, acervo próprio e estorno por UF; visual conferido, smoke SP bloqueado sem débito por caixa ONR (spec §15).

- 2026-10-07 — Tocantins incluído em “Completo” (processos e certidões): cível 1º/2º para PF/PJ e criminal 1º/2º para PF na composição do Essencial. Falência PJ com custas fica fora. Runtime PF/PJ confirmado, 10 testes/36 asserções e desktop/mobile claro/escuro validados; nenhuma emissão ou cobrança nova.

- 2026-10-07 — R3 entregue para teste manual CPF/SP pelo usuário; agente dispensado de chamada paga, instruções e bloqueio de caixa no §15 da spec.

- 2026-10-07 — Reserva MG após erro encerrada por autorização do usuário; pessoal R$ 20,46 livres, PJ R$ 76,92; R3 CPF/SP liberado para teste manual.
