---
status: congelado
atualizado: 2026-12-10
owner: Codex
tags: [produtos, notas-fiscais]
---

# Detalhe de notas fiscais

> 🔴 **Área apagada em 10/12/2026** (reforma da navegação, entrega 3): rotas, telas, código e tabelas
> saíram da plataforma. Este documento ficou como registro histórico; não descreve nada que exista.
> Dump dos dados no servidor: `/root/backup-fiscal-20261210/fiscal.dump`.


## Leitura dos PDFs — 14/10/2026

- [x] Dashboard e fechamento fiscal em PDF: resultado primeiro e valores do resumo extraídos de kpi.valor. [Inventário, evidências e limites](../relatorios-pdf/pdf-executivo-redesign.md#revisão-integral-de-leitura--14102026).

Log: 14/10/2026 — Revisão PDF validada com exemplos renderizados locais; sem chamadas pagas ou substituição de documentos arquivados.


> **Status:** concluído (2026-07-15)
> **Owner:** Codex
> **Backlog:** melhoria direta solicitada para `/app/notas/efd/{id}`

## Contexto

As telas de detalhe reúnem o documento fiscal, suas partes, os itens escriturados e os cruzamentos
com catálogo e consultas externas. A view EFD segue o Design System DANFE Modernizado.

## Tasks

- [`detalhe-efd-refactor.md`](detalhe-efd-refactor.md) — reorganização geral do detalhe EFD,
  regularidade de participante/cliente e reposicionamento dos itens.
