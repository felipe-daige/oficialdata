---
status: concluido
atualizado: 2026-05-02
owner: Codex
tags: [produtos, consulta-cnpj, parecer-regime-atual]
---

# Parecer fiscal — badge só para regime atual

> **Status:** concluído (2026-05-02)
> **Owner:** Codex
> **Backlog:** `docs/backlog.md` → "Consulta CNPJ — parecer mostra só o regime atual"

## Contexto
O parecer resumido estava emitindo o badge `Histórico Simples`, o que adicionava ruído operacional após a consulta.

O uso desejado é mais direto:
- se o regime atual for `Simples Nacional`, mostrar esse badge;
- se o regime atual for `MEI`, mostrar esse badge;
- nos demais casos, deixar o regime apenas no campo `Regime Tributário`.

## Decisão / Approach
Remover a regra de `historico_simples` do `ParecerFiscalService` e reaproveitar o item `regime_tributario` no resumo apenas quando o regime atual exigir badge explícito (`Simples Nacional` ou `MEI`).

## Plano de fases
- [x] Fase 0: remover `Histórico Simples` do parecer
- [x] Fase 1: exibir badge só para `Simples Nacional` e `MEI`
- [x] Fase 2: alinhar catálogo e testes

## Testes
Cobertura principal em `tests/Unit/Services/ParecerFiscalServiceTest.php`.

## Decisões em aberto
Nenhuma.
