---
status: concluido
atualizado: 2026-06-03
owner: OficialData
tags: [produtos, importacao-efd, validacao-confiabilidade, f8-dashboard-inicial]
---

# F8 — Auditoria do Dashboard inicial (`DashboardDataService::getKpis`)

> **Status:** ✅ corrigido — 2026-06-03 · Massa: HIDRATOP (user 1).
> KPIs da home (`/app/dashboard`): volume de notas/valor, participantes, créditos, alertas.
> **TDD:** `tests/Feature/DashboardKpisF8Test.php` — 1 teste / 2 assertions.

## Achado e fix

### 🔴 F8-A1 — Manchete de volume dobrava a NF-e das 2 origens + contava cancelada (P1/P4)
- **Causa:** `volume_total_notas = EfdNota::where(user)->count()` e `volume_valor_total = EfdNota::where(user)->sum('valor_total')` — base crua, sem dedup de origem nem `cancelada=false`.
- **Medido (massa real):** notas **10.118 → 7.488**; valor **R$ 53.156.036,29 → R$ 42.631.093,33** (~R$ 10,5 mi inflado **na primeira tela** que o contador vê).
- **Fix:** reusa a base canônica `EfdAgregadorService::notasDedup($userId)` para contagem e soma (`SUM(n.valor_total)` de todas as operações, deduplicado, sem cancelada).

## Auditado e limpo (sem achado)
- `getTotalParticipantes` / `participantes_risco`: contam `participantes` (não `efd_notas`), excluindo a empresa própria (`origem_tipo != 'PROPRIO'`). Sem P1.
- `creditos` / `creditos_usados_mes`: somam `consulta_lotes`/`efd_importacoes` por período. Sem relação com a dobra de notas.
- `alertas_total` / `alertas_alta`: vêm de `AlertaCentralService::obterResumo` — já corrigido na **F7**.
- `getAtividadeRecente`, `isUsuarioNovo`, `getUltimaImportacao`, `getParticipantesPaginados`: operam sobre importações/participantes, sem agregação de notas EFD — sem P1/P2.

**Arquivo:** `app/Services/Dashboard/DashboardDataService.php`. Sem regressão (F1–F8 = 35 verdes).
