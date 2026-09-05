---
status: concluido
atualizado: 2026-07-10
owner: Codex
tags: [plataforma, design-system, filtros-mobile]
---

# Filtros responsivos em mobile

> **Status:** concluído (2026-07-10)
> **Owner:** Codex
> **Backlog:** tarefa transversal solicitada em 2026-07-10; sem entrada dedicada no backlog

## Contexto

As telas autenticadas possuem filtros GET, filtros client-side, buscas locais e seletores segmentados. A implementação cresceu em momentos diferentes e alguns controles ainda mantêm largura fixa, duas colunas em celulares estreitos ou alvos de toque pequenos.

## Estado atual / Arquitetura

- Views Blade em `resources/views/autenticado/` concentram a marcação dos filtros.
- Tailwind v4 trata o layout responsivo por classes utilitárias.
- `resources/css/app.css` contém utilitários globais compartilhados pelo app autenticado.
- Filtros JS mantêm os mesmos ids e atributos; a tarefa altera somente layout e acessibilidade responsiva.

## Gaps / Plano de fases

- [x] Fase 1: inventariar filtros GET, client-side, buscas locais e seletores segmentados.
- [x] Fase 2: padronizar altura de toque, tamanho de fonte e ações em mobile.
- [x] Fase 3: eliminar larguras/grades que causam overflow nas telas de notas e detalhes de importação.
- [x] Fase 4: validar build, sintaxe Blade/PHP e viewport mobile.

## Testes

- Build Vite (`npm run build`).
- Compilação das views Blade e lint PHP dos arquivos compilados.
- Busca estática por larguras fixas e grades de duas colunas dentro das áreas de filtro.
- Validação visual em viewport mobile quando o ambiente autenticado estiver disponível.

Resultado em 2026-07-10:

- Vite: concluído sem erros.
- `php artisan view:cache`: concluído sem erros.
- Pest focado: 48 testes, 166 assertions, todos verdes.
- Chromium 390 × 844: painel começa oculto, toggle visível, abre via `aria-expanded` e reinicializa após troca de conteúdo SPA.
- Chromium 1280 × 900: toggle mobile oculto e conteúdo preservado no desktop.

## Decisões já tomadas

- 2026-07-10 — Campos de filtro em mobile terão no mínimo 44 px e fonte de 16 px para evitar zoom automático no iOS.
- 2026-07-10 — Pares de ações usam toda a largura disponível; filtros segmentados preservam uma linha com rolagem horizontal quando não couberem.
- 2026-07-10 — O comportamento funcional, parâmetros e ids dos filtros não será alterado.

## Decisões em aberto

- Nenhuma.

## Log de progresso

- 2026-07-10 — Inventário concluído; identificados ajustes em Notas Fiscais, histórico de monitoramento, detalhes EFD/XML e barras segmentadas.
- 2026-07-10 — Comportamento compartilhado entregue em 25 blocos de filtros; Dashboard de Notas separado em filtros principais e avançados; validações concluídas.
