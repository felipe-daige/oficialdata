---
status: concluido
atualizado: 2026-09-12
owner: Codex
tags: [produtos, admin, dashboard-visao-geral]
---

# Admin — visão geral útil e simples

> **Status:** concluído (2026-07-13)
> **Owner:** Codex
> **Backlog:** [`../../backlog.md`](../../backlog.md)

## Contexto

A rota `/app/admin` acumulou quatro gráficos para poucos dados e não destacava
problemas operacionais que exigem ação. A visão geral deve responder rapidamente:
como está o negócio, se há algo quebrado e quanto o produto está sendo usado.

## Objetivo

- Alinhar a tela ao Design System DANFE Modernizado.
- Remover ApexCharts e apresentar os indicadores em blocos compactos e legíveis.
- Destacar disco da VPS, pendências vencidas e integrações com problema.
- Preservar o filtro de 30/90/365 dias ou todo o histórico.

## Plano de fases

- [x] Fase 1: auditar métricas, consumidores e testes existentes.
- [x] Fase 2: simplificar o contrato de analytics e adicionar saúde operacional.
- [x] Fase 3: redesenhar a view com KPIs, alertas e blocos comercial/produto.
- [x] Fase 4: atualizar testes, documentação e validar Blade/Vite/Pint.

## Decisões

- A tela será um cockpit de leitura; ações continuam nas abas especializadas.
- O período afeta novos usuários, receita aprovada e volumes de uso. MRR,
  assinaturas, trials e saldos são fotografias ou acumulados e terão rótulo explícito.
- Saúde operacional terá três fontes: disco local, pendências admin e integrações.
- Gráficos e JavaScript específico saem; a simplicidade e a ação clara vencem
  visualizações que não acrescentam decisão com a massa atual.

## Testes

- Autorização admin e resposta parcial SPA.
- Semântica do filtro de período e agregados comerciais/de uso.
- Renderização dos alertas operacionais nos estados saudável e com problema.
- Ausência do ApexCharts e presença dos links para as áreas responsáveis.

## Log de progresso

- 2026-07-13 — contrato e tela atuais auditados; redesign iniciado.
- 2026-07-13 — quatro gráficos e o carregamento do ApexCharts removidos; a visão geral
  passou a exibir quatro KPIs executivos, saúde operacional acionável e resumos
  compactos de conversão e uso do produto.
- 2026-09-12 — os dois cards de dinheiro passaram a abrir auditoria linha por linha, e o MRR deixou de contar conta interna e assinatura vencida como receita de cliente. Regra em `AuditoriaReceitaService`; detalhe na seção "Auditoria dos cards de dinheiro" do [`README.md`](README.md).
- 2026-07-13 — contrato de analytics simplificado e ampliado com conversão de trial,
  última compra e indicadores de disco, pendências vencidas e integrações degradadas.
- 2026-07-13 — 14 testes focados passaram (75 asserções), incluindo autorização,
  parcial SPA, agregados, ausência das séries antigas e estados operacionais.
