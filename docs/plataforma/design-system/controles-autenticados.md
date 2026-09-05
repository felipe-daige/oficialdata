---
status: concluido
atualizado: 2026-07-13
owner: Codex
tags: [plataforma, design-system, controles-autenticados]
---

# Padronização de controles autenticados

> **Status:** concluído (2026-07-13)
> **Owner:** Codex
> **Backlog:** tarefa transversal solicitada em 2026-07-13; sem entrada dedicada no backlog

## Contexto

Botões de exportação e campos `select` cresceram com combinações diferentes de padding e tipografia nas views autenticadas. O mesmo tipo de controle variava entre aproximadamente 28 e 42 px, inclusive quando aparecia no cabeçalho de telas equivalentes.

## Estado atual / Arquitetura

- `resources/views/autenticado/layouts/app.blade.php` delimita a área com `.auth-ui`.
- `resources/css/app.css` define o tamanho compartilhado fora das cascade layers, prevalecendo sobre utilities antigas de padding.
- A classe `.auth-control` identifica ações regulares, incluindo o componente de exportação.
- Selects simples dentro de `.auth-ui` recebem o contrato automaticamente; selects múltiplos ou com `size` explícito não são alterados.

## Gaps / Plano de fases

- [x] Fase 1: inventariar as variações de botões de exportação e selects.
- [x] Fase 2: definir altura canônica de 40 px no desktop e 44 px no mobile.
- [x] Fase 3: remover as variantes `sm`/`lg` do botão de exportação.
- [x] Fase 4: aplicar `.auth-control` às exportações avulsas e ações do mesmo grupo.
- [x] Fase 5: validar build, renderização Blade e testes focados.
- [x] Fase 6: alinhar “Saldo” e “Verificar nota” ao botão “Exportar” no cabeçalho do dashboard de Clearance.

## Testes

- Build Vite (`npm run build`).
- Cache/compilação das views Blade.
- `tests/Feature/ExportarBotaoUnicoTest.php` e testes de renderização das telas afetadas.

Resultado em 2026-07-13:

- Vite e cache Blade concluídos sem erros.
- 80 testes focados passaram, com 448 assertions.

## Decisões já tomadas

- 2026-07-13 — Controle regular autenticado tem 40 px no desktop e 44 px no mobile.
- 2026-07-13 — Selects simples são padronizados pelo escopo do layout para evitar repetição de classes em todas as views.
- 2026-07-13 — Controles densos de tabela, paginação e botões apenas com ícone não são redimensionados automaticamente.

## Decisões em aberto

- Nenhuma.

## Log de progresso

- 2026-07-13 — Contrato compartilhado criado e exportações/selects normalizados na área autenticada.
- 2026-07-13 — Botão “Personalizar” do Dashboard incluído no mesmo contrato de tamanho.
- 2026-07-13 — Controles “Saldo” e “Verificar nota” do dashboard de Clearance passaram a usar o contrato canônico.
