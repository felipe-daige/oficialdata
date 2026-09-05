---
status: concluido
atualizado: 2026-07-13
owner: Codex
tags: [produtos, consulta-cnpj, monitoramento, freio-consumo-retratil]
---

# Freio de consumo retrátil

> **Status:** concluído (2026-07-13)
> **Owner:** Codex
> **Backlog:** tarefa transversal solicitada em 2026-07-13; sem entrada dedicada no backlog

## Contexto

O card “Freio de consumo do auto-monitor” exibia permanentemente explicação, três indicadores, projeção e formulário. Embora importante, a configuração é consultada com menor frequência que a lista de monitorados e ocupava muito espaço vertical no painel.

## Estado atual / Arquitetura

- O bloco usa `<details>`/`<summary>`, sem JavaScript adicional e compatível com as navegações SPA.
- O resumo sempre visível informa consumo, teto e percentual do ciclo para contas com assinatura.
- Para contas sem assinatura, o resumo informa a disponibilidade e a expansão preserva a explicação comercial.
- Indicadores completos, projeção e formulário permanecem dentro da área expandida.

## Gaps / Plano de fases

- [x] Fase 1: preservar no estado fechado o contexto necessário para entender o freio.
- [x] Fase 2: mover detalhes e edição para uma seção nativa retrátil.
- [x] Fase 3: manter acessibilidade por teclado e responsividade sem JS.
- [x] Fase 4: validar renderização e testes de monitoramento/entitlements.

## Testes

- `tests/Feature/Entitlements/MonitoramentoFase5Test.php` cobre as variantes com e sem assinatura.
- `tests/Feature/Monitoramento/PainelMonitoramentoTest.php` cobre indicadores e formulário do freio.

Resultado em 2026-07-13:

- Vite e cache Blade concluídos sem erros.
- 26 testes focados passaram, com 99 assertions.

## Decisões já tomadas

- 2026-07-13 — Retrátil foi escolhido em vez de modal porque o freio pertence ao contexto do painel e seu resumo deve continuar visível.
- 2026-07-13 — O estado inicial é fechado; nenhuma preferência adicional é persistida.
- 2026-07-13 — O controle usa HTML nativo para não criar dependência do lifecycle JS da SPA.

## Decisões em aberto

- Nenhuma.

## Log de progresso

- 2026-07-13 — Bloco convertido para resumo compacto com detalhes expansíveis.
