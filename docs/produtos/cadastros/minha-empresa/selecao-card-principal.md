---
status: congelado
atualizado: 2026-08-15
owner: Codex
tags: [produtos, cadastros, minha-empresa, selecao-card-principal]
---

# Minha Empresa — seleção da empresa principal pelo card

> **Status:** 🧊 congelado — **documento histórico**. O fluxo foi removido em 2026-07-15 e o
> código sumiu junto: `definirPrincipal` não existe mais em `app/`, `resources/` nem `routes/`, e
> `minha-empresa/configurar.blade.php` também não (conferido em 2026-08-15). Tudo abaixo descreve
> algo que **não está no ar** — a decisão de remover está em
> [`remover-alteracao-empresa-propria.md`](remover-alteracao-empresa-propria.md).
> **Owner:** Codex
> **Backlog:** [`../../../backlog.md`](../../../backlog.md) → "Minha Empresa — redesign (cockpit fiscal)"

## Contexto

> **Nota histórica:** a seleção de empresa principal foi removida. Ver
> [`remover-alteracao-empresa-propria.md`](remover-alteracao-empresa-propria.md).

Em `/app/minha-empresa`, o clique no nome ou em outra área de um card apenas aplicava o destaque visual. A persistência da empresa principal acontecia somente pelo botão **Selecionar**, embora todo o card apresentasse cursor de ação.

## Estado atual / Arquitetura

- View e JavaScript inline: `resources/views/autenticado/minha-empresa/configurar.blade.php`.
- Endpoint existente: `POST /app/minha-empresa/definir-principal`.
- Controller: `MinhaEmpresaController::definirPrincipal`.

## Fluxo

O card de uma empresa não ativa e o botão **Selecionar** devem chamar a mesma função. Ela destaca o card, bloqueia reenvios, mostra o estado de carregamento no botão, persiste a seleção e navega para `/app/minha-empresa`.

## Gaps / Plano de fases

- [x] Fase 1 — localizar a divergência entre clique no card e clique no botão.
- [x] Fase 2 — unificar a ação de persistência e remover a dependência implícita de `window.event`.
- [x] Fase 3 — validar o markup renderizado e a suíte focada de Minha Empresa.

## Testes

- Regressão em `tests/Feature/MinhaEmpresaTest.php` verifica que o card renderizado chama `definirPrincipal(...)` e não a antiga ação apenas visual.
- Suíte focada executada no container `oficialdata-app-test-1`: **21 testes passaram / 59 asserções**, com 1 teste antigo intencionalmente ignorado.
- `git diff --check` sem erros.

## Decisões já tomadas

- O card da empresa já principal não dispara nova requisição.
- Empresas não ativas são acionáveis também por teclado (`Enter` e espaço).
- O botão interno continua disponível e compartilha exatamente o mesmo fluxo do card.
- Os estados “Principal” e “Selecionar” têm as mesmas dimensões; “Principal” usa verde (`#166534`) para se diferenciar da ação disponível em cinza-escuro.

## Decisões em aberto

Nenhuma.

## Log de progresso

- 2026-07-13 — clique do card ligado ao fluxo persistente do botão; suporte a teclado e bloqueio de reenvio incluídos; suíte focada e diff validados.
- 2026-07-13 — incidente 500 após a edição diagnosticado no log: arquivos compilados do Blade estavam como `root:root`, impedindo a recompilação pelo PHP (`www-data`). Cache limpo e recompilado como `www-data`; ownership de `storage/framework/views` normalizado.
- 2026-07-13 — badge “Principal” igualado ao tamanho do botão “Selecionar” e diferenciado em verde.
- 2026-07-15 — tela, endpoint e seleção removidos; documento preservado apenas como histórico.
