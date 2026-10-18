---
status: concluido
atualizado: 2026-10-18
owner: Codex
tags: [produtos, cadastros, perfil-cliente-participante, cockpit-vertical-consistente]
---

# Cockpit vertical consistente — Empresa, Clientes e Participantes

> **18/10/2026 — contrato visual parcialmente substituído:** cliente e participante passaram ao [perfil executivo aprovado](README.md#perfil-executivo-e-todas-as-consultas--18102026), com resumo em duas colunas e consultas em página própria. As proibições de grid macro abaixo descrevem a entrega de julho, não estas duas fichas atuais. Empresa própria, listas e formulários conservam este contrato.

> **Status:** concluído (2026-07-15)
> **Owner:** Codex
> **Backlog:** expansão direta do padrão aprovado em `/app/minha-empresa`

## Contexto

O cockpit de Empresa Própria foi aprovado após abandonar grids assimétricos, cards de alturas
acopladas e estados que mudavam a posição das seções. Clientes e Participantes ainda mantêm três
implementações paralelas: cabeçalhos soltos, faixas de indicadores em grids diferentes e fichas
cadastrais montadas como mosaicos de cards.

Esta task transforma o desenho aprovado em componentes reutilizáveis e aplica o mesmo contrato às
listagens, formulários e fichas de Clientes/Participantes, preservando as diferenças funcionais.

## Contrato visual

1. Shell único em fluxo vertical, com identidade, badges, ação principal e ações secundárias.
2. Indicadores em faixa sem cards independentes; reflow mobile sempre em uma coluna.
3. Seções DANFE com header, subtítulo, ação/contagem e estado vazio no próprio bloco.
4. Dados cadastrais em linhas semânticas `dt/dd`, sem mosaico cuja altura dependa do conteúdo.
5. Sidebars de preview/assinatura deixam de controlar a largura do conteúdo principal.
6. Listas e formulários mantêm filtros/campos em grids quando isso melhora a tarefa; o grid proibido
   é o de composição macro que acopla blocos independentes.

## Plano de fases

- [x] Fase 1 — criar componentes canônicos de shell, indicadores, seção e lista de dados.
- [x] Fase 2 — refatorar Empresa Própria para consumir o shell/indicadores compartilhados.
- [x] Fase 3 — migrar listagem, formulário e ficha de Clientes.
- [x] Fase 4 — migrar listagem, formulário e ficha de Participantes.
- [x] Fase 5 — atualizar testes estruturais e validar desktop/mobile.

## Testes

- Estrutura compartilhada presente em Empresa Própria, Clientes e Participantes.
- Perfis não contêm mais o grid 7/5, mosaico cadastral ou sidebar macro.
- Listagens preservam filtros, seleção, colunas e ações existentes.
- Formulários preservam IDs e contratos JavaScript.
- Blade, Pint, Vite e suítes focadas verdes.

## Decisões já tomadas

- Componentes compartilhados vivem em `resources/views/components/cockpit/`.
- Partials fiscais, tabelas, gráficos e modais existentes continuam sendo fonte única do conteúdo.
- Nenhuma migration ou mudança de regra de negócio.

## Log de progresso

- 2026-07-15 — task iniciada após aprovação do cockpit vertical de Empresa Própria.
- 2026-07-15 — componentes `cockpit.layout`, `cockpit.indicadores`, `cockpit.secao` e
  `cockpit.dados` entregues; o layout anterior de listagens passou a compor essa base.
- 2026-07-15 — listagens, cadastros e fichas de Clientes/Participantes migrados. Preview dos
  formulários e assinatura ativa deixaram de criar colunas laterais.
- 2026-07-15 — validação visual concluída nas sete views afetadas em 1440×1100 e 390×1100;
  Blade, Vite e Pint verdes; suíte focada com 74 testes aprovados, 345 assertions e 1 skip
  preexistente.
