---
status: concluido
atualizado: 2026-05-04
owner: OficialData
tags: [produtos, consulta-cnpj, dashboard]
---

# Dashboard de Compliance

Entregue em `2026-05-04`.

## Objetivo

Criar uma home dedicada em `/app/consultas`, equivalente ao painel de `clearance`, para separar leitura operacional do fluxo transacional de `/app/consulta/nova`.

## Escopo entregue

- rota raiz `/app/consultas` redireciona para `/app/consultas`
- novo painel com KPIs de base consultável, lotes, saldo consumido e sinais de regularidade
- blocos de leitura para últimos lotes, últimos resultados e rollout das fontes do produto
- navegação atualizada na sidebar com entrada explícita `Dashboard`

## Fontes de dados

- `participantes` para universo consultável, excluindo `empresa própria`
- `consulta_lotes` para volume, status, retries e valor cobrado
- `consulta_resultados` para último snapshot bem-sucedido por participante
- `PricingCatalogService::getComplianceSources()` para o quadro de rollout das fontes

## Regras de leitura

- o painel usa apenas o **último resultado com sucesso por participante**
- sinais de pendência consideram, por enquanto, os blocos `cnd_federal`, `crf_fgts`, `cndt`, `cnd_estadual` e `cnd_municipal`
- a página não substitui `/app/consulta/nova`; ela funciona como ponto de entrada e acompanhamento

## Ajustes de layout

- em `2026-05-04`, o bloco `Últimos Resultados` foi limitado aos `4` resultados mais recentes na home para preservar a altura da faixa ao lado do card de planos
- o card `Planos Operacionais` não deve esticar para acompanhar listas mais longas ao lado; o grid dessa faixa usa alinhamento pelo topo
