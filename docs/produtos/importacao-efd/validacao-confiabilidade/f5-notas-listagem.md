---
status: concluido
atualizado: 2026-06-03
owner: OficialData
tags: [produtos, importacao-efd, validacao-confiabilidade, f5-notas-listagem]
---

# F5 — Auditoria do `NotaFiscalController` + `NotaFiscalService` (listagem + detalhe)

> **Status:** ✅ corrigido — 2026-06-03 · Massa: HIDRATOP (user 1).
> Listagem unificada XML+EFD (`/app/notas`), KPIs (operações/tributos), detalhe de nota.
> **TDD:** `tests/Feature/NotaFiscalF5Test.php` — 4 testes / 17 assertions.

## Causa raiz comum
`queryEfdBase` não filtrava origem nem cancelada → toda métrica de nota herdava a dobra (P1) e somava canceladas (P4). Os KPIs de tributo e o detalhe liam imposto de `efd_notas_itens` (P2/P8).

## Achados e fixes

### 🔴 F5-A1 — Listagem duplica a mesma NF-e e lista cancelada (P1/P4)
- **Causa:** `listarUnificadas` → `queryEfd` sem dedup de origem nem `cancelada=false`. A mesma NF-e (fiscal + contribuicoes) vira **2 linhas**.
- **Medido:** **10.118 linhas brutas → 7.488** (2.578 NF-e apareciam 2×) + **52 canceladas** listadas sem marca.
- **Fix:** `queryEfdBase` agora aplica `cancelada=false`; novo `aplicarDedupOrigem` (mesma regra de `EfdAgregadorService::notasDedup`: mantém fiscal, inclui só quem não tem gêmea fiscal por chave) aplicado em `queryEfd`. Dedup **só** em métricas de valor-de-nota.

### 🔴 F5-A2 — KPI de operações dobra entradas/saídas (P1/P4)
- **Causa:** `calcularOperacoesEfd` agrupava `efd_notas` por `tipo_operacao` sem dedup.
- **Medido:** saídas **q 7.280 / R$ 36.188.758,74 → q 4.659 / R$ 25.693.321,49**; entradas q 2.838 / 16.967.277,55 → q 2.829 / 16.937.771,84.
- **Fix:** base deduplicada (`aplicarDedupOrigem`) antes de agregar; devoluções idem.

### 🔴 F5-A3 — KPI de tributos lia imposto dos itens (P2/P8)
- **Causa:** `calcularTributosEfd` somava `efd_notas_itens.valor_icms/pis/cofins` de **ambas as origens** por `tipo_operacao`. ICMS dos itens fiscais é ~0 (real está no C190); os itens **fiscais de entrada** carregam PIS/COFINS irrelevante e inflam o **crédito**.
- **Medido:** crédito PIS **R$ 34.355,96 → R$ 168,46**, COFINS **R$ 158.919,87 → R$ 777,33** (~200×). ICMS débito passou a vir do C190 (R$ 414.824 dos itens por sorte ≈ C190; agora explícito).
- **Fix:** ICMS do **C190** (`efd_notas_consolidados`, entrada=crédito/saída=débito); PIS/COFINS **só de itens origem 'contribuicoes'**. Base **não** deduplicada (precisa das duas origens — ICMS na fiscal, PIS/COFINS na contribuicoes).

### 🔴 F5-A4 — Detalhe da nota mostra "Tributos ~R$ 0" numa NF-e fiscal (P2)
- **Causa:** `efd-nota.blade.php` e `efd-inline.blade.php` calculavam `$totalIcms = $nota->itens->sum('valor_icms')` → numa NF-e fiscal (perfil B) o C170 tem ICMS ~0, então o cabeçalho exibia tributo quase zero (ou "sem tributos") apesar do ICMS real estar no C190.
- **Fix:** nova relação `EfdNota::consolidados()` (C190); o header usa `consolidados->sum('valor_icms')` com fallback aos itens; controller faz eager-load de `consolidados`. Label ajustada para "ICMS do consolidado (C190) + PIS/COFINS dos itens".

## Pendências F5 (🟢)
- **`topCfops` computado mas não exibido:** a `index.blade.php` usa só `operacoes`/`tributos`; `top_cfops` (que lê itens, P2) é calculado e descartado. Remover a chamada (economia) ou, se for reexibido, ler do C190 como na F3-A3.
- **Tabela de itens no detalhe:** mostra `valor_icms` por item (raw C170, ~0 no perfil B). É o dado bruto do item — não é erro; só não representa o ICMS da operação (que é o C190, agora no header).

**Arquivos:** `app/Services/NotaFiscalService.php`, `app/Http/Controllers/Dashboard/NotaFiscalController.php`, `app/Models/EfdNota.php`, `resources/views/autenticado/importacao/efd-nota.blade.php`, `resources/views/autenticado/notas/partials/efd-inline.blade.php`. Sem regressão (F1–F5 = 25 testes verdes).
