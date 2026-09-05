---
status: concluido
atualizado: 2026-06-03
owner: OficialData
tags: [produtos, importacao-efd, validacao-confiabilidade, f4-catalogo]
---

# F4 — Auditoria do `CatalogoController` (`/app/catalogo`)

> **Status:** ✅ corrigido — 2026-06-03 · Massa: HIDRATOP (user 1, 3.636 itens 0200).
> Cruza catálogo 0200 (`efd_catalogo_itens`) × itens de nota (`efd_notas_itens`) por `user_id` + `cod_item`.
> **TDD:** `tests/Feature/CatalogoF4Test.php` — 4 testes / 10 assertions.

## Mapa de risco (peculiaridades aplicáveis)
`cod_item` é **único por usuário** (medido: 3.636 linhas = 3.636 cod_item distintos, 1 versão cada) → o JOIN catálogo×item é 1:1, **sem fan-out de versão**. Os riscos reais foram P2 (alíquota) e P4 (cancelada).

## Achado-armadilha evitado (NÃO é bug) — registrar para não "corrigir" errado depois

### ⚪ F4-T1 — `valor_movimentado` **não** dobra por origem (P1)
- **Hipótese inicial:** somar `efd_notas_itens` das duas origens dobraria a movimentação (mesma NF-e em `fiscal` e `contribuicoes`).
- **Medido:** as chaves **com itens** são **disjuntas** por origem — fiscal 2.107 chaves, contribuicoes 3.402, **zero interseção**. A mesma NF-e nunca detalha C170 nas duas origens (no perfil B o C170 fiscal é esparso; o detalhe de item vive no arquivo PIS/COFINS). Logo somar as duas origens **não** conta a mesma linha 2×.
- **Por que importa:** aplicar o dedup de nota (Q-MOV, "prefere fiscal") aqui **subtrairia ~R$ 10,5 mi** de itens reais de contribuicoes cuja gêmea fiscal só tem C190 (sem C170) → criaria um bug de subcontagem. **Decisão: não deduplicar origem na movimentação de itens.** Comentário fixado no código.

## Achados corrigidos

### 🔴 F4-A1 — Alíquota poluída por itens de alíquota-zero do C170 fiscal (P2)
- **Causa:** no perfil comercial o C170 da EFD ICMS/IPI **não carrega alíquota de ICMS** (medido: 4.293 itens fiscais, só **1** com `aliquota_icms > 0`). Cruzar a alíquota do catálogo (ex.: 18%) contra esses zeros sempre "diverge".
- **Medido (massa real):**
  - KPI `aliq_divergente`: **1.223 → 406** (819 falsos-positivos, **67%**, eram itens fiscais com alíquota 0).
  - Coluna `aliq_icms_media_notas` (tabela + badge "Divergente" da view): média **com** zeros = **2,58%** vs **só tributados** = **12,01%**; **232 cod_item** tinham média distorcida → badge "Divergente" falso mesmo quando o item real bate com o catálogo.
- **Fix:** comparar/médiar só itens efetivamente tributados (`ni.aliquota_icms > 0`). Exoneração legítima (alíquota 0 real) é divergência de **CST/operação**, não de alíquota numérica — não é escopo deste KPI. Fonte no comentário do código.

### 🟡 F4-A2 — Movimentação não excluía notas canceladas (P4)
- **Causa:** as queries de KPI/tabela/charts tocavam só `efd_notas_itens`, sem join a `efd_notas` → impossível filtrar `cancelada`.
- **Medido:** **0** na massa atual (HIDRATOP não tem cancelada) — **latente**, mas entregaria valor inflado em qualquer base com cancelamento.
- **Fix:** `INNER JOIN efd_notas n ON n.id = ni.efd_nota_id AND n.cancelada = false` em `com_movimentacao`, `valor_movimentado`, `aliq_divergente`, nas 3 subqueries da tabela (`total_movimentacoes`/`valor_movimentado`/`aliq_icms_media_notas`) e nos charts CFOP/CST.

### 🟡 F4-A3 — Drill-down `historico()` sem rota (404) + mesmo gap P4
- **Causa:** o método `CatalogoController::historico()` existe e a view o chama via JS (`fetch('/app/catalogo/historico/'+codItem)`), mas **não havia rota registrada** (`route:list` só tinha `app.catalogo.index`) → o "Ver detalhes" de cada item retornava **404**. Além disso as queries de números do detalhe (resumo fiscal entradas/saídas, lista de notas) não filtravam `cancelada` (P4).
- **Fix:** registrada `Route::get('app/catalogo/historico/{codItem}', ...)->where('codItem', '.*')` (cod_item pode ter `/`); adicionado `AND n.cancelada = false` no resumo fiscal e na lista das últimas 10 notas.
- **Pendência 🟢:** a lista "últimas 10 notas" usa `SELECT DISTINCT n.id`; a mesma NF-e em 2 origens tem `id` distinto → pode aparecer 2× na amostra (P1 a nível de nota). Cosmético, não afeta números; tratar no acabamento de listagem (F5).

## Pendências F4 (🟢)
- **P5 entrada×saída:** `valor_movimentado` soma entrada + saída (movimentação total do item) — intencional para "giro"; se a UI precisar separar, expor as duas pontas.

**Arquivo:** `app/Http/Controllers/Dashboard/CatalogoController.php`. Sem regressão.
