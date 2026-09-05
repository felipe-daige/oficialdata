---
status: concluido
atualizado: 2026-06-16
owner: OficialData
tags: [produtos, importacao-efd, validacao-confiabilidade]
---

# Validação de confiabilidade — features que consomem dados de EFD

> **Objetivo:** garantir que toda feature que se alimenta dos documentos fiscais (EFD ICMS/IPI + PIS/COFINS, e XML) entrega **número verdadeiro** pra um contador agir. O pilar de extração está auditado e fechado (ver `docs/importacao-efd/validacao-lote-14-efds.md`); agora validamos a **camada de consumo** — BI, Resumo Fiscal, Dashboards, Catálogo, Alertas, Score.
>
> **Premissa que disparou esta frente:** depois do fix `origem_arquivo` (a mesma NF-e agora coexiste em `fiscal` e `contribuicoes`), qualquer agregação ingênua sobre `efd_notas` que não filtre origem **dobra valores**. Já confirmamos isso na prática (ver Achados). O risco é sistêmico, não pontual.
>
> **Status:** ✅ F1–F9 CONCLUÍDAS (2026-06-02 → 2026-06-03) **+ VALIDADAS COM DADO REAL (2026-06-16)**. Todas as 9 frentes corrigidas com TDD (43 testes / 137 assertions verdes na árvore atual, **commitadas**). **Reconciliação computado×declarado contra a apuração SPED: ICMS 0,000%, PIS 0,03%, COFINS 0,02%, faturamento exato; "a recolher" bate ao centavo nos 7 meses; cruzamento 100% verde (máx 0,12%).** Detalhe: [`validacao-dado-real-2026-06-16.md`](validacao-dado-real-2026-06-16.md). Massa: user_id 1, cliente 3, 14 EFDs jan–jul/2024, comércio (perfil B). Falta só validação visual nas telas + perfis não-cumulativo/indústria (sem SPED real). Pendências menores 🟢 em cada `fN-*.md`.

---

## Como validar (fonte de verdade)

1. **SPED bruto** — `storage/app/private/SPED/EFD Fiscal/` e `.../EFD Contribuicoes/` **no host** (`storage/` não é montado no container; grep roda no host). Layout: 1ª linha `|0000|018|` = ICMS/IPI, `|0000|006|` = PIS/COFINS.
2. **Apuração declarada** — `efd_apuracoes_icms` (E110/E116/ST/IPI) e `efd_apuracoes_contribuicoes` (M). É o que o contador declarou ao fisco → referência pra "a feature bate com a declaração?".
3. **Consistência interna** — soma de notas/itens × apuração declarada; entradas × saídas; total por bloco.

## Peculiaridades dos dados (decoram tudo)

Estas são as armadilhas que fazem uma query "óbvia" mentir:

| # | Peculiaridade | Por que engana |
|---|---|---|
| P1 | **Mesma NF-e em 2 origens** | 2.578 chaves existem em `fiscal` E `contribuicoes`. `SUM(valor_total)` sem `WHERE origem_arquivo` **dobra**. |
| P2 | **Perfil comercial usa C190, não C170** | Fiscal tem 4.293 itens p/ 6.546 notas. ICMS/IPI por item está **vazio** nos itens; o valor real vive em `efd_notas_consolidados` (C190) e na apuração. Somar `efd_notas_itens.valor_icms` dá ~0. |
| P3 | **`LEFT JOIN efd_notas_itens` explode somas de nota** | `SUM(n.valor_total)` com join a itens conta a nota N vezes (1×/item). Faturamento infla pelo nº médio de itens. |
| P4 | **Notas canceladas/denegadas** | `efd_notas.cancelada` (cod_sit 02/03/04/05). Faturamento/carga **não** podem incluir. |
| P5 | **Entradas × saídas** | `efd_notas.tipo_operacao` ∈ {`entrada`,`saida`}. Faturamento = só `saida`. Crédito de ICMS/PIS vem de `entrada`. |
| P6 | **Devoluções** | CFOP de devolução (1.2xx/2.2xx/5.2xx/6.2xx) abate faturamento. XML usa `finalidade`; EFD precisa olhar CFOP no item/consolidado. |
| P7 | **NFS-e sem chave** | Bloco A (modelo 00). Em julho/#14, 170 NFS-e têm `chave_acesso = NULL` (provedor sem CHV_NFSE). Qualquer JOIN/dedup por chave precisa tolerar NULL. |
| P8 | **PIS/COFINS só na origem `contribuicoes`** | ICMS/IPI só em `fiscal`. Misturar tributo da origem errada zera ou duplica. |

---

## Frentes a validar

Cada frente: o que ela afirma → o que checar → status. Marcar ✅/🔴/⚠ e registrar evidência no fim.

### F1 — BI Fiscal (`BiService` + `BiController` + `/app/bi/*`) 🔴
25 métodos. Os de maior risco (agregam `efd_notas`/itens):
- `getFaturamentoPorPeriodo`, `getCargaTributaria`, `getEntradasVsSaidas`, `getDevolucoes`, `getFaturamentoPorUf`, `getTributosPorTipo*`, `getAliquotaEfetivaEfd`, `getTributarioMensalEfd`, `getTributarioPorRegime`, `getTopClientes/Fornecedores`, `getRankingParticipantes`, `getResumoGeral`, `getKpisEfd`, `getVolumePorBlocoEfd`, `getScoreCarteira`, `getFichaParticipante`.
- **Checar em cada um:** filtra `origem_arquivo`? (P1/P8) · usa C190/apuração p/ tributo em vez de itens? (P2) · tem `LEFT JOIN` que infla soma de nota? (P3) · exclui `cancelada`? (P4) · separa entrada/saída? (P5) · trata devolução? (P6).
- **Comparar:** faturamento de saídas × soma C100 saída no bruto; carga tributária × apuração declarada; alíquota efetiva plausível (não ~0%).

### F2 — Resumo Fiscal (`ResumoFiscalService` + `/app/resumo-fiscal/*`) 🔴
Resumo executivo, apuração ICMS, apuração PIS/COFINS, retenções, **cruzamentos (declarado × notas)**, alertas fiscais, semáforo de divergência.
- **Checar:** a apuração exibida bate 1:1 com `efd_apuracoes_*` do período? · o cruzamento "declarado × somado nas notas" usa a fonte certa pro lado "notas" (C190/consolidado, não itens vazios — P2)? · o semáforo de divergência não acusa divergência falsa por causa de P2/P3? · retenções batem com F600 (lembrar: jan/#8 tem 0 F600 legítimo).

### F3 — Dashboard de Notas Fiscais (`DashboardNotasFiscaisController`, 6 abas) 🔴
Visão Geral, CFOP, Participantes, Tributário, Alertas, Compliance — JSON + ApexCharts.
- **Checar:** aba Tributário (mesmos riscos de carga tributária) · aba CFOP (lê de item/consolidado? exclui cancelada?) · contadores de "qtd notas" batem com acervo sem dobra (P1) · filtros (período/cliente/tipo EFD/importação) não vazam entre origens.

### F4 — Catálogo (`CatalogoController` + `/app/catalogo`) 🔴
Movimentação dos itens 0200 × notas, valor movimentado, CFOP/CST, alíquota média, divergências NCM/unidade/alíquota.
- **Checar:** associação item-de-nota × catálogo por `user_id`+`codigo_item` (+`importacao_id` quando houver) · alíquota média não é ~0 por P2 · "item sem catálogo" não é falso-positivo por item ausente em perfil B · movimentação não dobra por P1.

### F5 — Notas Fiscais: listagem + detalhe (`NotaFiscalController` + `NotaFiscalService`) 🔴
Listagem unificada XML+EFD, detalhe de nota.
- **Checar:** a mesma NF-e em 2 origens **não aparece duplicada** na listagem (P1) · o detalhe mostra tributo correto (consolidado p/ fiscal, item p/ PIS/COFINS) · cancelada sinalizada.

### F6 — Validação Contábil / Score (`ValidacaoContabilService`) 🔴
Validação cadastral/tributação/CFOP-CST/integridade/NCM/operações; score; `getKpisStatusReceita`, `getNotasComSituacaoBloqueante`. Alimenta clearance e KPIs.
- **Checar:** `contextoEfd` lê tributo de onde? (P2) · regras de CFOP/CST/NCM não acusam erro falso por item vazio do perfil B · score não penaliza nota legítima · `queryNotasUnificadasComSituacao` não dobra (P1).

### F7 — Alertas de notas (`NotasFiscaisAlertService`) + Alertas central (`AlertaCentralService`) 🔴
Notas: duplicadas, valor zerado, sem CNPJ, CFOP inconsistente, **sem itens**, gap temporal, **PIS/COFINS incompleto**. Central: irregular, consulta vencida, nunca consultado, fornecedor irregular com notas, gap importações.
- **Checar (alto risco de falso-positivo):** "sem itens" vai disparar pra todo C100 de perfil B (P2) — é alerta verdadeiro ou ruído? · "duplicadas" não pode contar P1 (mesma NF-e em 2 origens) como duplicata · "PIS/COFINS incompleto" precisa olhar a origem certa (P8) · "valor zerado" tolera NFS-e? (P7).

### F8 — Dashboard inicial (`DashboardDataService::getKpis`) 🔴
KPIs da home, total participantes, última importação.
- **Checar:** total de participantes usa referenciados, não dobra; KPIs de notas/faturamento sem P1/P3.

### F9 — Ficha do participante (`BiService::getFichaParticipante` + `ParticipanteController::notas`) 🔴
Notas por participante, totais.
- **Checar:** notas do participante não dobram (P1) · totais por entrada/saída corretos · NFS-e sem chave aparecem.

---

## Achados (semeado em 2026-06-02 — confirmados com evidência)

> Estes são **bugs reais já confirmados**, não hipóteses. Servem de ponto de partida e provam que a frente é necessária.

### 🔴 A1 — `BiService::getFaturamentoPorPeriodo` dobra faturamento (CRÍTICO)
- **Causa:** query em `efd_notas` filtra `tipo_operacao='saida'` mas **não filtra `origem_arquivo`** (P1). A mesma NF-e de saída existe em `fiscal` e `contribuicoes`.
- **Evidência:** 5.138 notas de saída pertencem a chaves presentes nas 2 origens, somando **R$ 20.990.874,50** — ~R$ 10,5 mi é dobra indevida.
- **Impacto:** faturamento de EFD exibido ~2× o real. Contador vê receita inflada.
- **Fix provável:** filtrar `origem_arquivo='fiscal'` (escrituração fiscal é a base de saídas) OU dedup por `chave_acesso`. Decidir a canônica.

### 🔴 A2 — `BiService::getCargaTributaria` quebrada em 4 eixos (CRÍTICO) — **medido, pior que o estimado**
- **Causa 1 (P3):** `LEFT JOIN efd_notas_itens` faz `SUM(n.valor_total)` contar a nota 1×/item. **Medido na massa: método retorna faturamento R$ 195.189.627,95 vs canônico R$ 25.693.121,49 — inflado ~7,6× (660%)**, pior que os 2,4× estimados (soma itens das DUAS origens).
- **Causa 2 (P2/P8) — corrigida a evidência:** `SUM(efd_notas_itens.valor_icms)` **sem filtro de origem** retorna **R$ 416.578,69**, NÃO R$ 0,04. O R$ 0,04 é só dos itens de origem `fiscal`; os itens de origem `contribuicoes` (C170 do arquivo PIS/COFINS) **carregam ICMS** ≈ igual ao C190. Logo a feature mostra ICMS plausível **vindo da fonte errada** (arquivo PIS/COFINS, não C190 fiscal) — mais insidioso que mostrar zero. Declarado real (E110 débitos) = R$ 415.046,03 = **C190 saída** (gold).
- **Causa 3 (PIS/COFINS dupla-fonte):** PIS R$ 94.407,64 / COFINS R$ 436.067,88 (somam fiscal+contrib, misturam crédito/débito) vs canônico débito saída 60.051,68 / 277.148,01 — **+57%**.
- **Causa 4:** `icms_st`/`ipi` hardcoded a 0 (mascarado aqui pois ambos = 0 de verdade; quebraria em indústria/ST).
- **Impacto medido:** alíquota efetiva exibida = **0,49%** vs canônica **2,93%** (−83%). "Empresa quase não paga tributo" — falso.
- **Fix:** Q-CARGA (C190 p/ ICMS/ST/IPI saída; itens `contribuicoes` p/ PIS/COFINS saída) + Q-MOV p/ faturamento; remover join. Detalhe completo: [`f1-bi-service.md`](f1-bi-service.md).

### Padrão a procurar nas demais frentes
A1/A2 sugerem que **todo agregador de `efd_notas`/itens** no `BiService` (e provavelmente em `DashboardNotasFiscaisController`, `ValidacaoContabilService`, `CatalogoController`) repete um ou mais de: falta filtro de origem (P1), tributo via itens vazios (P2), join explosivo (P3). Varrer método a método.

---

## Progresso

| Frente | Status | Achados | Validado contra bruto/apuração |
|---|---|---|---|
| F1 BI Fiscal | ✅ A1–A11 corrigidos (A9b/A12/F9 pendentes) | **A1–A12 medidos**; `EfdAgregadorService` (Q-MOV/Q-CARGA/dedup/tributário) criado + TDD verde (**8/29**). Corrigidos: alíquota efetiva **0,49% → 2,93%**, faturamento **36,2mi → 25,69mi**, `notas_sem_itens` **3.726 → 0**, notas **10.118 → 7.488**, PIS/COFINS por tipo **−36%/−36%** p/ canônico, volume serviços **14,3mi → 3,78mi**, `getAliquotaEfetivaEfd` **tudo-zero → 25,7mi**, score base dedup. Zero regressão. Detalhe + pendentes em [`f1-bi-service.md`](f1-bi-service.md). | ✅ ground truth fechado: C190 saída ICMS = R$ 415.046,03 bate 1:1 com E110 declarado |
| F2 Resumo Fiscal | ✅ corrigido | **F2-A1 (CRÍTICO):** cruzamento declarado×notas acusava **100% vermelho em ICMS todo mês** (lia itens, P2) + PIS/COFINS falso (itens todas-origens vs "a recolher" líquido). Fix gross×gross via C190 + débito-saída + devido bruto (M200/M600). Alertas falsos **3-4/mês → 0**. **F2-A2:** `saldo_liquido` subtraía retenção em dobro (fev 119.520→120.116). TDD 4/15. [`f2-resumo-fiscal.md`](f2-resumo-fiscal.md) | ✅ ICMS/PIS/COFINS batem 0% com E110/M em jan–maio; saldo confere |
| F3 Dashboard Notas | ✅ corrigido | **F3-A1** dobra+cancelada (Visão Geral total_notas 10.118→7.488, saídas 36mi→25,69mi) via dedup só em 'todos'. **F3-A2** Tributário lia itens: crédito PIS **34.355→168**, COFINS **158.919→777**, saldo corrigido. **F3-A3** CFOP perdia CFOPs inteiros (5916=7,87mi); agora do C190. TDD 4/18. [`f3-dashboard-notas.md`](f3-dashboard-notas.md) | ✅ Visão Geral bate canônico; Tributário ICMS=C190; CFOP=C190 |
| F4 Catálogo | ✅ corrigido | **F4-A1 (P2):** alíquota cruzada contra zeros do C170 fiscal → `aliq_divergente` **1.223 → 406** (819 falsos, 67%); média por item **2,58% → 12,01%** (232 itens distorciam o badge "Divergente"). Fix: só `aliquota_icms > 0`. **F4-A2 (P4):** movimentação não excluía cancelada (latente, join + `cancelada=false`). **F4-A3:** drill-down `historico()` sem rota (404) → registrada + mesmo filtro P4. **Armadilha evitada (F4-T1):** itens fiscal×contrib são **disjuntos por chave** → `valor_movimentado` NÃO dobra; deduplicar subtrairia ~R$10,5mi reais. TDD 5/12. [`f4-catalogo.md`](f4-catalogo.md) | ✅ cod_item único (sem fan-out); divergência real = 406 itens tributados |
| F5 Notas listagem/detalhe | ✅ corrigido | **F5-A1** listagem duplicava NF-e (10.118 → 7.488) + 52 canceladas; dedup + `cancelada=false`. **F5-A2** KPI operações dobrava saídas (36,2mi → 25,69mi). **F5-A3** KPI tributos lia itens: crédito PIS **34.355 → 168**, COFINS **158.919 → 777**; ICMS do C190. **F5-A4** detalhe da NF-e fiscal mostrava "Tributos ~R$0" (itens, P2) → relação `consolidados` (C190) no header. Reusa `EfdAgregadorService` (regra de dedup). TDD 4/17. [`f5-notas-listagem.md`](f5-notas-listagem.md) | ✅ listagem dedup = 7.488 (= F3); tributos = canônico; detalhe ICMS = C190 |
| F6 Validação/Score | ✅ corrigido | **F6-A1** agregações de status (`getEstatisticas`, `getKpisStatusReceita`, `queryNotasUnificadasComSituacao`) dobravam NF-e das 2 origens + contavam cancelada → total **10.118 → 7.488** (helper `efdOrigemDedupSql` + `cancelada=false`). **F6-A2** listagem do clearance (`efdSubquery`) listava NF-e 2× → **risco de cobrança dupla**; dedup + cancelada (validação cai sempre na fiscal). **Validadores por-nota auditados e LIMPOS:** `contextoEfd` zera tributo, validadores são EFD-aware (não penalizam perfil B). TDD 4/11. [`f6-validacao-score.md`](f6-validacao-score.md) | ✅ total dedup = 7.488; validadores não geram falso-positivo |
| F7 Alertas | ✅ corrigido (Eixo 1) | **F7-A1** "duplicadas" contava gêmea de origem (severidade ALTA): 184 grupos → **161 (87%) falsos**, reais 22; dedup antes de agrupar. **F7-A2** "sem itens" disparava p/ todo C100 perfil B: 3.726 → **3.674 (98,6%) falsos** (têm C190); agora exige sem-C170 E sem-C190. **F7-A3** valor_zerado/sem_cnpj: +cancelada +dedup. **F7-A4** fornecedor irregular dobrava "valor em risco" (P1)+cancelada. **F7-A5** situacao_irregular tratava '02'(=ATIVA) como irregular. Scope canônico `EfdNota::dedupOrigem()`. TDD 5/10. [`f7-alertas.md`](f7-alertas.md) | ✅ duplicadas 184→22, sem-itens 3.726→0; central latente (situacao null) corrigido c/ TDD |
| F8 Dashboard inicial | ✅ corrigido | **F8-A1** manchete da home dobrava volume: notas **10.118 → 7.488**, valor **R$ 53,2mi → R$ 42,6mi** (P1+cancelada); fix reusa `EfdAgregadorService::notasDedup`. Resto (participantes/créditos/alertas) auditado e limpo. TDD 1/2. [`f8-dashboard-inicial.md`](f8-dashboard-inicial.md) | ✅ volume = 7.488/42,6mi (= canônico) |
| F9 Ficha participante | ✅ corrigido | **F9-A1** resumo/evolução dobravam (P1)+cancelada. **F9-A2** carga lia itens 2 origens (P2/P8) → C190 + contrib. **F9-A3** ultimas_notas duplicava. **Descoberta:** dedup tem de ser ESCOPADO ao participante — atribuição difere entre origens (p60: 436 notas com gêmea fiscal de OUTRO participante; dedup global dropparia → 489→53 errado). `dedupParticipanteSql`. TDD 3/5. [`f9-ficha-participante.md`](f9-ficha-participante.md) | ✅ p60 preservado 489; participante 92 colapsa dobra real 180→173 |

## 🔴 Achado transversal (2026-06-03) — `participante_id` ausente na escrituração fiscal

Durante a F9 descobrimos que **48% das notas (quase todas fiscais NF-e) estavam sem `participante_id`** — bug do Merge C100↔0150 do n8n fiscal (o dado existe no SPED; o link não era gravado). **`cliente_id` está 100%.** Corrigido no acervo por backfill Laravel (cobertura **48% → 99,5%**); raiz n8n ainda pendente. Docs: [`backfill-participante-id.md`](backfill-participante-id.md) + [`../../../_arquivo/n8n/extracao-efd-icms-ipi/participante-id-bug-2026-06-03.md`](../../../_arquivo/n8n/extracao-efd-icms-ipi/participante-id-bug-2026-06-03.md). Comando: `efd:backfill-participantes-fiscal` (TDD verde). **Rodar após cada importação fiscal até a raiz n8n ser corrigida.**

**Método sugerido:** atacar por consistência (estilo `feedback_auditoria_estilo_documentado`): documentar TODO achado (causa/impacto/severidade/evidência) **antes** de corrigir; fix com TDD mesmo de 1 linha; regra de negócio (CFOP/origem/perfil) com fonte SPED no comentário. Definir a query canônica de "faturamento EFD" e "carga tributária EFD" UMA vez e reusar (hoje cada método reimplementa e erra diferente).
