---
status: concluido
atualizado: 2026-06-02
owner: OficialData
tags: [produtos, importacao-efd, validacao-confiabilidade, f2-resumo-fiscal]
---

# F2 — Auditoria do `ResumoFiscalService` (Resumo Fiscal)

> **Status:** ✅ corrigido — 2026-06-02 · Massa: HIDRATOP (user 1, cliente 82).
> **Método:** medir cada seção; as 4 primeiras leem direto da apuração declarada
> (`efd_apuracoes_*` / `efd_retencoes_fonte`) → sem risco de P1/P2/P3. A seção de
> **cruzamentos** (declarado × notas) e os **alertas** dela derivados eram o risco.

## Seções e veredito

| Seção | Fonte | Veredito |
|---|---|---|
| 1. Resumo Executivo | apuração `*_a_recolher` + F600 | ✅ declarado, correto |
| 2. Apuração ICMS/IPI | `efd_apuracoes_icms` (campos diretos) | ✅ declarado, correto |
| 3. Apuração PIS/COFINS | `efd_apuracoes_contribuicoes` | ✅ declarado, correto |
| 4. Retenções na Fonte | `efd_retencoes_fonte` (F600) | ✅ fonte direta (jan/#8 com 0 F600 é legítimo, `tem_dados=false`) |
| 5. **Cruzamentos (declarado × notas)** | apuração × notas | 🔴→✅ **corrigido** |
| 6. **Alertas Fiscais** | derivado de (5) | 🔴→✅ **corrigido** (eram 100% falsos) |

## 🔴 Achado F2-A1 — Cruzamento acusava divergência FALSA todo mês (CRÍTICO)

- **Linhas:** `ResumoFiscalService::getCruzamentosData` (5a ICMS, 5b PIS/COFINS).
- **Causa 1 (P2) — ICMS lido dos itens:** o lado "notas" do ICMS somava `efd_notas_itens.valor_icms` (origem fiscal). No perfil B o ICMS do item é ~0 (o valor real vive no C190). Resultado: `notas_debito ≈ 0` vs declarado real → **divergência 100% → semáforo VERMELHO + alerta alta todo mês**.
- **Causa 2 (PIS/COFINS) — fonte e base erradas:** somava `valor_pis/cofins` de **todos os itens** (fiscal + contribuicoes, entrada + saída) e comparava com `*_total_recolher` (que é **líquido de retenção**). Dois erros: notas infladas (itens de 2 origens, crédito+débito) e declarado líquido vs notas bruto → **divergência falsa de 35–52%**.
- **Evidência medida (massa real, antes):**

| Competência | ICMS deb decl | ICMS deb notas (itens) | div% | alertas falsos |
|---|---|---|---|---|
| 2024-02 | R$ 79.903,28 | **R$ 0,00** | 100% 🔴 | 4 |
| 2024-03 | R$ 85.182,49 | **R$ 0,00** | 100% 🔴 | 3 |

- **Impacto:** a tela "Cruzamentos e Divergências" e os "Alertas Fiscais" — exatamente as features que o contador usa pra confiar que a declaração bate — gritavam **divergência crítica vermelha em ICMS todo mês**, além de PIS/COFINS amarelo/vermelho. Tudo falso. Perda total de confiança ou caça a problema inexistente.

### Fix (gross × gross, fonte canônica via `EfdAgregadorService`)
- **ICMS:** lado "notas" = `tributarioCreditoDebito()` → débito do **C190 saída**, crédito do **C190 entrada**. Bate **1:1** com E110 (`icms_tot_debitos`/`icms_tot_creditos`).
- **PIS/COFINS:** lado "notas" = **débito-saída** (itens da origem `contribuicoes`); lado "declarado" = **devido bruto** `*_nao_cumulativo + *_cumulativo` (M200/M600), não o "a recolher" líquido.
- Labels da view ajustados: "PIS/COFINS a Recolher" → "PIS/COFINS Devido"; ICMS "Soma das Notas" → "Consolidado (C190)".

### Resultado medido (massa real, depois)

| Competência | ICMS deb decl × notas | PIS decl × notas | COFINS decl × notas | alertas |
|---|---|---|---|---|
| 2024-02 | 79.903,28 × 79.903,28 (0% ✅) | 7.272,96 × 7.273,34 (0,01%) | 33.567,51 × 33.567,89 (0% ✅) | **0** |
| 2024-03 | 85.182,49 × 85.182,49 (0% ✅) | 8.246,11 × 8.246,74 (0,01%) | 38.058,98 × 38.059,48 (0% ✅) | **0** |
| 2024-05 | 62.772,22 × 62.772,22 (0% ✅) | 9.761,33 × 9.761,62 (0% ✅) | 45.052,30 × 45.053,21 (0% ✅) | **0** |

O resíduo de 0,01% (≈ R$ 0,38) é arredondamento item × apuração — fica **verde** (≤1%). Todos os alertas falsos eliminados.

**TDD:** `tests/Feature/ResumoFiscalCruzamentoTest.php` — 3 testes / 13 assertions. Cenário sintético com ICMS no C190 + itens-lixo + PIS/COFINS líquido vs bruto prova que a divergência some.

**Arquivos:** `app/Services/ResumoFiscalService.php` (DI do `EfdAgregadorService`, `getCruzamentosData` reescrito, descrições de alertas), `resources/views/autenticado/resumo-fiscal/index.blade.php` (labels).

## 🔴 Achado F2-A2 — `saldo_liquido` subtraía a retenção em dobro (Resumo Executivo)

- **Linha:** `getResumoExecutivo` — `saldoLiquido = icms + pis + cofins - retencoesVal`.
- **Causa:** `pis_total_recolher`/`cofins_total_recolher` **já são líquidos** da retenção deduzida na apuração (M200/M600). O `saldo_liquido` subtraía a retenção F600 **de novo**.
- **Prova:** o F600 de fev (R$ 595,28) é **exatamente** a soma das retenções já deduzidas na apuração (pis `retencao_cum` 105,97 + cofins 489,31 = 595,28) → dupla subtração.
- **Impacto medido:** saldo fev **R$ 119.520,79 → R$ 120.116,07** (subestimava o que se deve pagar em R$ 595,28). KPI de capa "saldo a pagar" mentia pra menos.
- **Fix:** `saldo_liquido = icms_a_recolher + pis_total_recolher + cofins_total_recolher` (já líquidos). `retencoes_compensaveis` continua exibido como KPI informativo (não re-subtraído).
- **TDD:** caso `saldo_liquido não subtrai a retenção em dobro` no mesmo teste.

## Verificações adicionais (perguntadas explicitamente)
- **Janeiro (borda do vazamento de notas):** ✅ ICMS jan declarado = notas = R$ 36.640,20. As notas de 2023-12 que vazam pra imp #1 são entradas/sem-ICMS de débito; o débito de saída fica todo em jan. Cruzamento bate 0%.
- **Cruzamento 5c (retenções F600 × deduzido na apuração):** fontes declaradas (F600 vs `*_retencao_*`); `nao_compensado` = diferença. Correto.

**Sem pendências F2** — seções 1–4 declaradas/corretas; 5 (cruzamentos) e 1/6 (saldo + alertas) corrigidas. Reusou `tributarioCreditoDebito` do `EfdAgregadorService` (F1).
