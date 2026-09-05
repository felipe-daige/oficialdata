---
status: concluido
atualizado: 2026-07-15
owner: Codex
tags: [produtos, notas-fiscais, detalhe-efd-refactor]
---

# Refactor do detalhe da nota EFD

> **Status:** concluído (2026-07-15)
> **Owner:** Codex
> **Backlog:** melhoria direta solicitada para `/app/notas/efd/{id}`

## Contexto

O detalhe EFD concentrava toda a marcação em um único Blade. O bloco de itens ficava isolado no fim
da página, depois das partes e do resumo tributário, e os cards de participante e cliente não
mostravam as certidões já consultadas para cada cadastro.

## Estado atual / Arquitetura

- Rota principal: `/app/notas/efd/{id}`.
- Controller: `NotaFiscalController::detalhes`.
- View: `resources/views/autenticado/importacao/efd-nota.blade.php`.
- Renderer canônico de certidões: `autenticado.consulta.partials.detalhe-blocos`, alimentado por
  `ResultadoDetalhePresenter`.
- Itens podem vir da própria nota ou da EFD PIS/COFINS gêmea por `EfdNota::itensDetalhe()`.

## Gaps / Plano de fases

- [x] Reorganizar a hierarquia para aproximar itens e resumo tributário do resumo do documento.
- [x] Exibir as últimas certidões consultadas em uma seção própria vinculada a participante e cliente.
- [x] Extrair seções grandes para partials menores, preservando o Design System.
- [x] Padronizar Cliente e Participante com tabela descritiva universal e contrato fixo de campos.
- [x] Cobrir o novo payload e a ordem visual com teste de feature.
- [x] Validar compilação Blade, lint e suíte direcionada.

## Testes

- Render HTTP autenticado com participante, cliente, itens e resultados de consulta distintos.
- Regressões existentes de detalhe EFD, catálogo período-fiel e fallback por nota gêmea.
- Compilação das views e verificação de sintaxe PHP.

## Decisões já tomadas

- 2026-07-15 — Reusar o partial canônico `detalhe-blocos`; não criar uma segunda apresentação de
  certidões.
- 2026-07-15 — Após revisão visual, o bloco de itens passou a ocupar toda a largura em fluxo
  documental; o resumo tributário virou uma faixa horizontal logo abaixo da lista.
- 2026-07-15 — Participante e cliente terão largura equivalente quando ambos existirem.
- 2026-07-15 — Os cards lado a lado ficam restritos à identificação cadastral. Ambos usam
  `<x-parte-operacao-card>` + `<x-dados-tabela>` com os mesmos nove campos, ordem e alturas;
  ausências aparecem como `—`. Certidões, cujo volume varia de zero a seis fontes por parte,
  ficam em um bloco DANFE separado e empilhado.

## Decisões em aberto

- Nenhuma.

## Log de progresso

- 2026-07-15 — Auditoria da view, controllers, presenter de consultas e padrões visuais concluída.
- 2026-07-15 — Itens promovidos ao conteúdo principal, resumo tributário lateral e cards das partes
  equilibrados; renderer canônico de certidões incluído em participante e cliente.
- 2026-07-15 — Blade compilado, assets Vite gerados e suíte direcionada verde: 19 testes / 96
  assertions.
- 2026-07-15 — Feedback visual incorporado: removido o mosaico de cards e a disputa entre as
  colunas de itens e tributos; itens agora são linhas contínuas separadas por divisores.
- 2026-07-15 — Feedback visual incorporado: a equalização por `items-stretch` gerava um vazio
  excessivo quando apenas uma parte tinha certidões. Regularidade foi desacoplada dos cards
  cadastrais e passou a seguir fluxo vertical, preservando os cards retráteis canônicos por fonte.
- 2026-07-15 — Segundo feedback visual incorporado: Cliente e Participante agora compartilham um
  componente único e uma tabela descritiva universal. O grid voltou a `items-stretch` sobre cards
  estruturalmente idênticos, sem altura condicionada à presença de dados no model.
- 2026-07-15 — O contrato de campos saiu da Blade para `ParteOperacaoPresenter`; a mesma solução
  foi propagada aos detalhes EFD/XML e aos perfis compartilhados do Clearance. Regressão
  transversal final: 32 testes / 227 assertions.
