---
status: concluido
atualizado: 2026-06-04
owner: OficialData
tags: [produtos, notas-fiscais, resumo-fiscal, auditoria-sped-2026-06]
---

# Auditoria SPED-bruto × Resumo Fiscal — 2026-06-04 (Fase 0)

> Gate da refatoração. Verdade-base: `storage/app/private/SPED/` — CNPJ 97551165000193
> (HIDRATOP, `user_id=1`, `cliente_id=82`), EFD Fiscal + Contribuições, Jan→Jul/2024.
> Regime PIS/COFINS: **cumulativo** (Lucro Presumido) nos 7 meses.

## Método

- E110/E116 extraídos dos 7 `.txt` de EFD Fiscal; M200/M600 dos 7 de EFD Contribuições.
- Banco lido via `EfdApuracaoIcms`/`EfdApuracaoContribuicao`; tela via `ResumoFiscalService`
  (`getCruzamentosData`, `getResumoExecutivo`).

## Resultado por métrica

### ICMS apuração (E110) — banco × SPED: **OK nos 7 meses**

| Mês | Débito (SPED=banco) | Crédito | A recolher (310) | Débito especial (350) |
|---|---|---|---|---|
| 01 | 36.640,20 | 1.034,85 | 35.605,35 | 2.258,53 |
| 02 | 79.903,28 | 32,40 | 79.870,88 | 6.591,04 |
| 03 | 85.182,49 | 0,04 | 85.182,45 | 3.375,95 |
| 04 | 38.117,77 | 0,00 | 38.117,77 | 5.112,70 |
| 05 | 62.772,22 | 687,03 | 62.085,19 | 4.778,36 |
| 06 | 67.509,66 | 0,00 | 67.509,66 | 5.984,85 |
| 07 | 44.920,41 | 0,00 | 44.920,41 | **41.146,64** |

### PIS/COFINS (M200/M600) — banco × SPED: **OK nos 7 meses** (cumulativo)

Ex.: 01 PIS cum 7.822,65 / COFINS cum 36.104,54 — banco idêntico.

### Cruzamento declarado × notas — **verde nos 7 meses**

`declarado_debito` (E110) = `notas_debito` (C190) exatamente; PIS/COFINS notas ficam
centavos acima do declarado (arredondamento item a item), todos < 2% → `verde`.

## Achados

| # | Achado | Esperado | Apresentado | Causa | Severidade |
|---|---|---|---|---|---|
| A1 | Extração EFD correta | banco = SPED | igual | — | OK (blindar com teste) |
| A2 | Cruzamento correto | verde | verde | lógica F2 já correta | OK (dedup é manutenção, não bugfix) |
| A3 | **"A recolher" ignora guias 350/333** | total das guias E116/E250 | só `icms_a_recolher` (310) | KPI usa `icms_a_recolher` isolado | **ALTA** — Jul: mostra 44.920,41 de ~127k reais (310+350+ST) |
| A4 | **Obrigações renderizam vazio + alerta vencido nunca dispara** | guias com valor/venc | branco | view e `getAlertasFiscaisData` leem `dt_vcto`/`vl_or`; JSON real usa `ICMS_DATA_VENCIMENTO`/`ICMS_VALOR_OBRIGACAO`, data `DDMMYYYY` | **ALTA** |
| A5 | Massa só cobre regime cumulativo | — | — | Lucro Presumido | INFO — caminho não-cumulativo (M100/M500) não validado por esta massa |

## Decisões que a auditoria força (revisar plano)

1. **Quadro "A Recolher & Vencimentos" deve ser dirigido pelo E116 (`icms_obrigacoes`)
   e E250 (`st_obrigacoes`)**, não por `icms_a_recolher`. Cada item já traz
   `ICMS_COD_RECEITA` (310 normal / 350 especial), `ICMS_VALOR_OBRIGACAO`,
   `ICMS_DATA_VENCIMENTO` (`DDMMYYYY`). PIS/COFINS não têm E116 → mantém estimado 25/mm+1.
   → **Reescrever Task 7** do plano: ICMS/ST vêm das obrigações; rótulo por COD_RECEITA
   (310 "ICMS apuração", 350 "ICMS débito especial", 333 "ICMS-ST"); somar todas.
2. **Corrigir as chaves do E116** em `getAlertasFiscaisData` e na tabela de obrigações da
   view: ler `ICMS_*`/`ST_*` e parsear data com `Carbon::createFromFormat('dmY', ...)`.
   → **Nova Task** (Fase 2/3): bugfix de obrigações + alerta de vencido.
3. Saldo líquido do Resumo Executivo: hoje usa `icms_a_recolher` (310). Avaliar se o KPI
   passa a refletir o **total das guias** (310+350+ST) para não subestimar. Decidir junto
   com o usuário (muda o número exibido no topo).

## Log

- 2026-06-04 — Fase 0 concluída. Extração validada (A1/A2 OK). Achados A3/A4 (ALTA) sobre
  guias E116/E250 e chaves do JSON. Plano a ajustar nas Tasks 7/9 + nova task de bugfix.
