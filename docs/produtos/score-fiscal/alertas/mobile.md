---
status: concluido
atualizado: 2026-07-13
owner: Codex
tags: [produtos, score-fiscal, alertas, mobile]
---

# Central de Alertas no mobile

> **Status:** concluído em 2026-07-13
> **Owner:** Codex
> **Backlog:** melhoria responsiva solicitada em 2026-07-13; sem nova entrada no roadmap

## Contexto

A Central de Alertas (`/app/alertas`) combina ações globais, KPIs, gráfico,
abas roláveis, filtros, agrupamentos expansíveis, tabelas e ações em lote. A
view possuía responsividade parcial, mas não havia uma revisão ponta a ponta
em viewport de celular nem cobertura dos contratos mobile.

## Requisitos da revisão

- [x] Cabeçalho e ações globais compactos, sem overflow e com alvos de toque confortáveis.
- [x] KPIs e faixa de valor em risco legíveis em 320–430 px.
- [x] Gráfico, abas e filtros navegáveis sem rolagem horizontal da página.
- [x] Cabeçalhos de grupos e cards de alerta sem colisão entre título, badges e contadores.
- [x] Detalhes, tabelas e grids internos empilhados de forma legível.
- [x] Ações individuais, paginação e barra em lote utilizáveis com toque.
- [x] Validação visual em massa sintética e testes automatizados verdes.

## Estratégia de validação

- Ambiente de teste isolado com alertas sintéticos; nenhum dado real de cliente.
- Viewports alvo: 320×700, 390×844 e 430×932.
- Auditoria de `scrollWidth`, elementos fora do viewport e screenshots completas.

## Decisões

- Preservar o design system DANFE e usar cores de badge em hexadecimal inline.
- Não duplicar DOM desktop/mobile; adaptar os mesmos componentes com classes responsivas.
- Manter filtros recolhíveis pelo contrato compartilhado `data-mobile-filters`.

## Log de progresso

- 2026-07-13 — auditoria estática iniciada; pontos de densidade e overflow mapeados.
- 2026-07-13 — layout adaptado para celular: cabeçalho, KPIs, gráfico, abas, filtros,
  grupos, cards, detalhes, paginação e ações em lote.
- 2026-07-13 — validação visual concluída em 320×700, 390×844 e 430×932, com
  `scrollWidth` igual à largura do viewport nos três tamanhos. Também foram validados
  filtros e detalhes expandidos e a barra de ações em lote.
- 2026-07-13 — suíte `tests/Feature/Alertas` verde: 47 testes e 156 asserções;
  Pint, verificação do JavaScript inline, `git diff --check` e build Vite aprovados.
