---
status: concluido
atualizado: 2026-07-15
owner: Codex
tags: [produtos, cadastros, minha-empresa, remover-alteracao-empresa-propria]
---

# Remoção da alteração de empresa própria

> **Status:** concluído (2026-07-15)
> **Owner:** Codex
> **Backlog:** [`../../../backlog.md`](../../../backlog.md) → “Remover alteração de empresa própria”

## Contexto

A empresa própria já é criada no cadastro da conta e garantida pelo middleware
`EnsureEmpresaPropriaExists`. Mesmo assim, o cockpit “Minha Empresa” expõe uma ação para trocar a
empresa própria por qualquer cliente PJ, e o CRUD genérico de clientes aceita a mesma mudança pelo
campo `is_empresa_propria`.

Essa troca é redundante e perigosa: o campo identifica o titular da conta em importações, análises,
monitoramento e rotinas LGPD, portanto não deve ser uma preferência mutável do usuário.

## Estado anterior / Arquitetura

- `/app/minha-empresa` lista clientes PJ e permite escolher outra empresa.
- `POST /app/minha-empresa/definir-principal` desmarca a empresa atual e marca o cliente escolhido.
- O formulário e o controller de clientes também aceitam `is_empresa_propria` em criação e edição.
- A criação automática no signup e em `EnsureEmpresaPropriaExists` é independente desses fluxos.

Após a remoção, o cockpit mantém apenas dashboard, histórico e certificado. O CRUD de clientes cria
sempre clientes comuns e preserva a flag existente durante edições.

## Gaps / Plano de fases

- [x] Fase 1 — remover a ação e a tela de troca do cockpit.
- [x] Fase 2 — remover endpoints e métodos que reatribuem a empresa própria.
- [x] Fase 3 — tornar `is_empresa_propria` imutável pelo CRUD genérico de clientes.
- [x] Fase 4 — atualizar testes e validar as suítes focadas.

## Testes

- O cockpit não renderiza “Alterar empresa”.
- As URLs antigas de configuração e definição deixam de existir.
- Payload forjado no CRUD de clientes não cria, promove nem rebaixa uma empresa própria.
- A criação automática no signup/middleware permanece fora do escopo e intacta.
- Suítes focadas: **28 testes passaram / 85 asserções**, com 1 teste antigo intencionalmente ignorado.
- Pint em modo `--test`: **4 arquivos passaram**.
- `route:list` confirma somente 4 rotas de Minha Empresa; configuração e definição não estão registradas.

## Decisões já tomadas

- `is_empresa_propria` é um atributo estrutural da conta, não uma preferência editável.
- A empresa própria continua sendo criada automaticamente; nenhuma migration é necessária.
- Clientes comuns continuam cadastráveis e editáveis normalmente.

## Decisões em aberto

Nenhuma.

## Log de progresso

- 2026-07-15 — task iniciada; fluxo duplicado localizado no cockpit e no CRUD de clientes.
- 2026-07-15 — ação, view, endpoints e métodos removidos; CRUD endurecido contra payload forjado.
- 2026-07-15 — suítes focadas, Pint, lista de rotas e `git diff --check` validados.
