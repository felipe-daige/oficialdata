---
status: concluido
atualizado: 2026-07-15
owner: Codex
tags: [produtos, admin, comercial-full-width]
---

# Admin Comercial em largura total

> **Status:** concluído (2026-07-15)
> **Owner:** Codex
> **Backlog:** [`../../backlog.md`](../../backlog.md) → “Admin Comercial em largura total”

## Contexto

A tela `/app/admin/comercial` usa `max-w-5xl`, concentrando os parâmetros no centro e deixando uma
grande área ociosa em monitores largos. A composição também trata cada parâmetro como um card
isolado, sem o cabeçalho de seção do Design System DANFE Modernizado.

## Estado atual / Arquitetura

- View: `resources/views/autenticado/admin/comercial.blade.php`.
- Controller: `AdminComercialController`; nenhuma regra de negócio precisa mudar.
- Subnavegação compartilhada: `autenticado.admin.partials.nav`.
- Testes HTTP: `tests/Feature/Admin/AdminComercialPanelTest.php`.

## Gaps / Plano de fases

- [x] Fase 1 — remover o limitador central e ocupar toda a largura útil do conteúdo autenticado.
- [x] Fase 2 — agrupar os parâmetros em um bloco DANFE com header, divisórias e controles canônicos.
- [x] Fase 3 — preservar o empilhamento responsivo e adicionar regressões de markup.
- [x] Fase 4 — validar Blade, Pint e suíte focada.

## Testes

- A raiz da página usa `w-full max-w-none` e não contém `max-w-5xl`.
- A lista usa header de bloco e controles `.auth-control`.
- Acesso, atualização e reset continuam cobertos pela suíte existente.
- Suíte focada: **9 testes passaram / 22 asserções**.
- Build Vite concluído com a classe de grid responsivo incluída no CSS.

## Decisões já tomadas

- A largura total vale para esta superfície operacional, conforme pedido explícito; não altera as
  demais telas administrativas.
- Nenhuma mudança de controller, serviço, rota ou banco.
- Badges mantêm cores hex inline, conforme o Design System.

## Decisões em aberto

Nenhuma.

## Log de progresso

- 2026-07-15 — regressão `max-w-5xl` localizada e task iniciada.
- 2026-07-15 — view convertida para `w-full max-w-none`, parâmetros reunidos em bloco DANFE e controles padronizados.
- 2026-07-15 — render HTTP, regressões de markup, build Vite e `git diff --check` validados.
