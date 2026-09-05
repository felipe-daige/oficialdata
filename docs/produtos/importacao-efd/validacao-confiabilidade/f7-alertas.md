---
status: concluido
atualizado: 2026-06-03
owner: OficialData
tags: [produtos, importacao-efd, validacao-confiabilidade, f7-alertas]
---

# F7 — Auditoria dos Alertas (`NotasFiscaisAlertService` + `AlertaCentralService`)

> **Status:** ✅ corrigido (Eixo 1 — base canônica) — 2026-06-03 · Massa: HIDRATOP (user 1).
> **TDD:** `tests/Feature/NotasFiscaisAlertF7Test.php` (3/5) + `tests/Feature/AlertaCentralF7Test.php` (2/5).

## Decisão de escopo
Escolhido o **Eixo 1**: tornar os detectores à prova de peculiaridade (P1/P2/P4) reusando a regra canônica de dedup, matando os falsos-positivos. Os Eixos 2 (evidência/classe por alerta) e 3 (unificar contrato + persistir/priorizar por risco) ficam como **proposta de roadmap** (ver fim).

Introduzida a regra canônica como **scope reutilizável** `EfdNota::scopeDedupOrigem()` (espelha `EfdAgregadorService::notasDedup`), agora compartilhada pelos detectores.

## `NotasFiscaisAlertService` — detectores efêmeros

A base (`aplicarFiltros`) não excluía cancelada (P4) nem deduplicava origem (P1) → toda contagem herdava o erro. Os dois piores alertas eram **quase sempre falsos**:

### 🔴 F7-A1 — "Notas duplicadas" contava a gêmea de origem como duplicata (P1) — severidade ALTA
- **Medido:** 184 "grupos duplicados" → **161 (87%) eram só a mesma NF-e em fiscal+contribuicoes**. Duplicatas reais: **22**.
- **Fix:** `->dedupOrigem()` antes de agrupar por (numero, serie, participante, modelo). Agora só conta documentos realmente repetidos (mesmo número, chaves distintas).

### 🔴 F7-A2 — "Notas sem itens" disparava pra todo C100 do perfil B (P2)
- **Medido:** 3.726 notas "sem itens" → **3.674 (98,6%) têm C190** (perfil comercial detalha por consolidado, não C170). Realmente vazias: **0**.
- **Fix:** "sem itens" = sem C170 **E** sem C190 (`whereDoesntHave('itens')->whereDoesntHave('consolidados')`) + dedup origem. Usa a relação `EfdNota::consolidados()` criada na F5.

### 🟡 F7-A3 — `valor_zerado` / `sem_cnpj` contavam cancelada e dobravam (P1/P4)
- **Fix:** `cancelada=false` na base (`aplicarFiltros`, vale para todos os detectores) + `->dedupOrigem()` nos dois (não contar a NF-e zerada/sem-CNPJ 2×).

> `detectarPisCofinsIncompleto` já era origem-aware (escopo `contribuicoes`) e `detectarCfopsInconsistentes` conta `DISTINCT n.id` — mantidos; ambos ganham `cancelada=false` da base.

## `AlertaCentralService` — alertas persistidos (latentes na massa)
Toda a massa tem `situacao_cadastral = null` (n8n nunca enriqueceu) → estes detectores dão **0 hoje**; os bugs são reais mas latentes (disparam com dados enriquecidos). Corrigidos com TDD sintético.

### 🔴 F7-A4 — `detectarFornecedoresIrregularesComNotas` dobrava "valor em risco" (P1) + contava cancelada
- **Causa:** `SUM(n.valor_total)`/`COUNT(n.id)` sobre `efd_notas` cru → a mesma NF-e nas 2 origens soma 2× (e o valor aparece no **título** do alerta).
- **Fix:** `n.cancelada=false` + dedup de origem no join.

### 🟡 F7-A5 — `detectarSituacaoIrregular` tratava o código '02' (= ATIVA) como irregular
- **Causa:** usava `!= 'ATIVA'`, divergindo do critério de-facto `NOT IN ('02','ATIVA')` usado por `detectarFornecedoresIrregularesComNotas` e `BiService` (5×). O código **'02' da Receita É "ATIVA"** → participante regular era flagrado "irregular" (e inconsistente entre dois alertas do mesmo painel).
- **Fix:** `UPPER(situacao_cadastral) NOT IN ('', '02', 'ATIVA')`. (Não há classificador canônico implementado no `Participante` apesar de `project_criterio_situacao_regular`; `NOT IN ('02','ATIVA')` é o padrão de-facto.)

## Proposta de roadmap (Eixos 2 e 3 — não implementados)
- **Eixo 2:** cada alerta carrega classe (qualidade-importação / risco-fiscal / cadastral), evidência SPED (registro/origem) e ação sugerida; suprimir artefato estrutural por construção.
- **Eixo 3:** unificar os dois serviços sob um contrato/severidade único + registry de detectores; persistir também os de qualidade com status/dedup/tendência; **priorizar por risco ponderado** (fornecedor irregular com volume > NCM faltando); remover stubs "paid" sempre-zero do default.

**Arquivos:** `app/Services/NotasFiscaisAlertService.php`, `app/Services/AlertaCentralService.php`, `app/Models/EfdNota.php` (scope `dedupOrigem`). Sem regressão (F1–F7 = 34 verdes).
