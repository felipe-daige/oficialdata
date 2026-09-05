---
status: concluido
atualizado: 2026-06-03
owner: OficialData
tags: [produtos, importacao-efd, validacao-confiabilidade, f6-validacao-score]
---

# F6 — Auditoria do `ValidacaoContabilService` (Validação Contábil / Score / Clearance KPIs)

> **Status:** ✅ corrigido — 2026-06-03 · Massa: HIDRATOP (user 1).
> Alimenta o dashboard de Clearance (KPIs de status Receita, notas bloqueantes, últimas verificações) e o score por nota.
> **TDD:** `tests/Feature/ValidacaoContabilF6Test.php` — 4 testes / 11 assertions.

## Contexto da massa
`validacao` (jsonb com situação SEFAZ/score) está **null em toda a massa** — o clearance nunca rodou nela. Logo o número falso **medível hoje** é o **total de notas** (contadores de situação/classificação ficam em 0 até o clearance rodar). Mas a dobra P1 é estrutural: contaminaria todos os contadores assim que o clearance executar. Corrigido preventivamente.

## Achados e fixes

### 🔴 F6-A1 — Agregações de status dobram a NF-e das 2 origens e contam cancelada (P1/P4)
Três métodos deduplicavam EFD×XML (preferindo XML) mas **não** fiscal×contribuicoes, e não excluíam cancelada:
- `getEstatisticas` — `EfdNota::where(user)` cru. **total_notas 10.118 → 7.488.** `total`/`validadas`/`conforme`/`atencao`/`irregular`/`critico` todos dobrariam.
- `getKpisStatusReceita` — CTE `efd` só deduplicava contra XML. **total 10.118 → 7.488**; `autorizadas`/`canceladas`/`denegadas`/… dobrariam.
- `queryNotasUnificadasComSituacao` — feed de `getNotasComSituacaoBloqueante`/`getUltimasVerificacoes`: a mesma NF-e bloqueante apareceria 2× na lista.
- **Fix:** helper `efdOrigemDedupSql()` (mesma regra de `EfdAgregadorService::notasDedup`, mantém fiscal/órfã; usa `efd_notas.user_id` na subquery → sem bind extra) + `cancelada = false`, aplicado nos três. TDD comprova total=4 (não 6), denegada/irregular contam 1×, cancelada fora.

### 🔴 F6-A2 — Listagem de seleção do clearance lista a NF-e 2× (P1) — risco de **cobrança dupla**
- **Causa:** `ClearanceController::efdSubquery` (fonte única das linhas selecionáveis para validar) não deduplicava origem nem excluía cancelada. A mesma NF-e aparecia 2× → o usuário podia selecionar e **pagar 2×** a mesma validação, e a `validacao` podia cair em qualquer origem (quebrando o dedup de F6-A1).
- **Fix:** `cancelada = false` + dedup de origem (mantém fiscal/órfã) em `efdSubquery`. Garante uma origem canônica única → a `validacao` sempre cai na fiscal, tornando o dedup das KPIs sólido. TDD: `todos-ids` retorna 3 (A/B/C deduplicados; NFS-e e cancelada fora).

## Auditado e **limpo** (sem achado) — registrar

### ✅ Validadores por-nota são EFD-aware (não há falso-positivo de perfil B)
`contextoEfd` zera `icms_valor/pis_valor/cofins_valor/vTotTrib/vNF` (não lê item — evita P2) e os validadores tratam EFD explicitamente:
- `validarTributacao` (EFD) → **retorna 0**, só alerta `info` (`TRIBUTACAO_EFD_PARCIAL`). Não penaliza alíquota.
- `validarIntegridade` (EFD) → **retorna 0**, só `info` (`INTEGRIDADE_EFD_PARCIAL`).
- `validarNcm` → NCM ausente **não penaliza** em EFD (comentário explícito; só XML).
- `validarCfopCst` → só itera itens presentes (perfil B com C170 vazio = sem penalidade); checagens de UF ficam neutras (UF null no `contextoEfd`). Checagem de direção CFOP (entrada/saída) e CST-60 são regras legítimas, não artefato.

Conclusão: o score não penaliza nota legítima de EFD por dados de item vazios. **Frente de validadores não precisa de correção.**

## Pendências F6 (🟢)
- Quando o clearance rodar de fato na massa, revalidar os contadores de situação com dados reais (hoje todos 0 por `validacao` null).

**Arquivos:** `app/Services/ValidacaoContabilService.php`, `app/Http/Controllers/Dashboard/ClearanceController.php`. Sem regressão nas suítes F1–F6 (29 testes verdes). As falhas pré-existentes em `Clearance*Test`/`ValidacaoContabilTest` são ambientais (cópia stale no container — `tests/` não montado — + drift de schema/rota), não relacionadas a esta mudança.
