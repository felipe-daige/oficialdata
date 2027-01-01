---
status: em-andamento
atualizado: 2026-11-16
owner: OficialData
tags: [judicial, tribunal, tjrn]
---

# TJRN — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **RN**.

## Onde retomar

**PJe NO AR para CNPJ — 16/11/2026:** `tjrn_pje_primeiro_grau` e `tjrn_pje_segundo_grau` pela API PJe 2.x
(`pje{1,2}gconsulta-api.tjrn.jus.br`), atrás de Akamai, pela ponte do navegador honesto (`docker/rpa/ferramentas/pje-transporte-atendente.mjs`).
Teto 2.000 por busca; uma busca e uma ficha por consulta, trava de 90 s. CPF fora (documentos mascarados). Certidões
não tratadas nesta frente. [Ledger](smokes.md).

Nenhuma fonte específica deste tribunal foi identificada no recorte do registry inspecionado. Isso não prova ausência de software, acervo ou acesso público. Próximo passo: Fase 1, identificar sistemas e certidões antes de implementar.

## Documentos neste diretório

- [Certidão de distribuição cível para PF e PJ](certidoes.md) — medição por leitura de 31/12/2026.
- [Smokes](smokes.md): ledger das medições.
- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- Contrato específico ainda precisa ser consolidado; não criar parâmetros ou prometer cobertura com base apenas no nome do tribunal.
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-11-16 — PJe 2.x ligado para CNPJ nos dois graus, pela ponte do navegador ([smokes](smokes.md)).
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
