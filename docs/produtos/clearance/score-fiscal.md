---
status: pendente
atualizado: 2026-08-15
owner: OficialData
tags: [produtos, clearance, score-fiscal]
---

# Score Fiscal — Substituir Simulação por Dados Reais

> **Status:** pendente
> **Backlog:** `docs/backlog.md` → "Score Fiscal real"

## Contexto

Hoje `RiskScoreController` calcula o Score Fiscal por caminhos **simulados** — não há dado externo nem persistência real alimentando o produto. Score Fiscal não pode ser tratado como produto concluído enquanto depender de simulação.

## Decisão / Approach

Substituir os caminhos simulados por entrada real composta de:

1. **Sinais já persistidos no banco** — regularidade do participante (CNDs do Compliance), divergências do clearance (`xml_notas.divergencia_severidade`), notas frias/canceladas, exposição fiscal monetizada por divergência.
2. **Score derivado por user/participante**, não simulado por seed.
3. **Atualização incremental** — ao receber resultado de consulta CND ou snapshot SEFAZ, recalcular o score do participante afetado.

## Plano de fases

- [ ] Fase 0: definir o vetor de features de input (peso por sinal — CND positiva, divergência crítica, fornecedor frio, etc.)
- [ ] Fase 1: tabela `participantes_score` ou coluna `participantes.score_fiscal` (decidir entre persistência por evento ou snapshot)
- [ ] Fase 2: `ScoreFiscalCalculatorService` lendo sinais reais; remover paths simulados do `RiskScoreController`
- [ ] Fase 3: hook de recálculo após `DataReceiverController::receiveConsultasProgresso` (sucesso) e após upsert de snapshot SEFAZ
- [ ] Fase 4: UI `/app/risk/*` consumindo o score real, com breakdown dos sinais que compõem
- [ ] Fase 5: backfill — aplicar cálculo sobre histórico atual de consultas/clearance
- [ ] Fase 6: testes — score determinístico dado o mesmo conjunto de sinais; mudança de score quando sinal novo entra

## Decisões em aberto

- Score por **participante** (CNPJ) ou por **cliente do escritório**?
  - Recomendação: ambos. Por participante alimenta listagem; agregado por cliente alimenta dashboard executivo.
- Pesos fixos no código ou configuráveis por escritório?
  - Recomendação: fixos no MVP; configurabilidade vira feature pós-validação.
- Faixas de classificação (verde/amarelo/vermelho) — quais cortes?

## Testes

- Participante sem nenhum sinal → score neutro determinístico.
- Participante com CND positiva ativa → degradação esperada.
- Participante com divergência crítica em clearance → degradação maior.
- Recálculo após receber novo sinal → score muda na direção esperada.
- Backfill cobre 100% dos participantes existentes.
