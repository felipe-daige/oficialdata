---
status: concluido
atualizado: 2026-06-03
owner: OficialData
tags: [produtos, importacao-efd, validacao-confiabilidade, f9-ficha-participante]
---

# F9 — Auditoria da Ficha do participante (`BiService::getFichaParticipante` + `ParticipanteController::notas`)

> **Status:** ✅ corrigido — 2026-06-03 · Massa: HIDRATOP (user 1).
> **TDD:** `tests/Feature/FichaParticipanteF9Test.php` — 3 testes / 5 assertions.

## Descoberta-chave: dedup tem de ser ESCOPADO AO PARTICIPANTE
A atribuição de participante **difere entre as origens** para a mesma NF-e. Medido no participante 60: 7 notas fiscais + 482 de contribuicoes; **436 das de contribuicoes têm gêmea fiscal atribuída a OUTRO participante** (0 ao próprio p60). Aplicar o dedup **global** (por chave, ignorando participante) jogaria fora essas 436 → a ficha cairia de **489 para 53 notas (errado)**.

→ A regra correta aqui é `dedupParticipanteSql`: colapsa a mesma NF-e **só quando está sob o MESMO participante nas duas origens**. Validado na massa: p60 preservado em **489**; participante 92 (com dobra real) **180 → 173** (colapsou 7 gêmeas same-participante).

## Achados e fixes (`getFichaParticipante`)

### 🔴 F9-A1 — Resumo e evolução mensal dobravam (P1) + contavam cancelada (P4)
- **Causa:** `total_notas`/`total_entradas`/`total_saidas` e a série mensal somavam `efd_notas` cru.
- **Fix:** `cancelada = false` + `dedupParticipanteSql` (escopado) no resumo e na evolução.

### 🔴 F9-A2 — Carga tributária lia o imposto dos itens das 2 origens (P2/P8)
- **Causa:** `SUM(i.valor_icms + i.valor_pis + i.valor_cofins)` sobre `efd_notas_itens` de todas as origens — ICMS do item fiscal é ~0 (perfil B) e os itens fiscais de entrada carregam PIS/COFINS irrelevante.
- **Fix:** ICMS do **C190** + PIS/COFINS só dos itens **'contribuicoes'**, sobre as notas (não-canceladas) do participante. **Não** deduplica (tributo vive em origens diferentes da mesma NF-e).

### 🔴 F9-A3 — `ultimas_notas` duplicava a NF-e do mesmo participante nas 2 origens (P1)
- **Fix:** `cancelada = false` + `dedupParticipanteSql('n')` na listagem das últimas 10.

> `irregular` já usava o critério de-facto correto (`! in_array($situacao, ['02','ATIVA'])`) — mantido.

## `ParticipanteController::notas` — já coberto pela F5
Delega a `NotaFiscalService::listarUnificadas` com filtro `participante_id`, que **já recebeu dedup de origem + exclusão de cancelada na F5**. Sem mudança necessária. (A `listarUnificadas` usa dedup global por chave; para uma *listagem* de documentos isso é aceitável — não há agregação por participante a distorcer.)

## Follow-up registrado (fora do escopo F9)
A mesma divergência de atribuição de participante entre origens afeta as visões **globais por participante** do `BiService` (`getRankingParticipantes`/`getTopParticipantes`, corrigidas na F1 com dedup **global**): lá cada NF-e conta uma vez sob o participante da **escrituração fiscal** — defensável como visão canônica, mas um participante que só aparece na atribuição de contribuicoes perde volume no ranking. Avaliar se ranking deve usar atribuição fiscal (atual) ou união por participante. **Causa provável: duplicação/linking de participantes entre os dois SPED** (mesma entidade, linhas distintas) — investigar no master de participantes, fora desta frente de consumo.

**Arquivos:** `app/Services/BiService.php`. Sem regressão (F1–F9 = 38 verdes).
