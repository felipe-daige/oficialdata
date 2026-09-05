---
status: concluido
atualizado: 2026-07-13
owner: OficialData
tags: [produtos, consulta-cnpj, monitoramento]
---

# Monitoramento contínuo

> **Status:** em produção
> **Owner:** OficialData
> **Backlog:** [`../../../backlog.md`](../../../backlog.md)

## Contexto

O produto executa consultas recorrentes de participantes, clientes e grupos reutilizando a pipeline Laravel de Consulta CNPJ. O painel autenticado centraliza monitorados, grupos, histórico e o freio de consumo automático.

## Estado atual / Arquitetura

- Painel: `/app/monitoramento` (era `/painel`, que responde 301 desde a F1 de 2026-08-17).
- View principal: `resources/views/autenticado/monitoramento/painel.blade.php`.
- O freio limita o consumo automático por ciclo através de `account_subscriptions.limite_consumo_automatico`.
- Alterações do teto usam `POST /app/monitoramento/limite-consumo`.

## Tasks

- [Freio de consumo retrátil](freio-consumo-retratil.md) — concluído em 2026-07-13.

## Testes

- `tests/Feature/Monitoramento/PainelMonitoramentoTest.php`.
- `tests/Feature/Entitlements/MonitoramentoFase5Test.php`.

## Decisões já tomadas

- 2026-07-13 — O resumo do freio permanece visível no painel; configuração e explicação ficam em uma seção retrátil nativa.

## Decisões em aberto

- Nenhuma para esta apresentação.
