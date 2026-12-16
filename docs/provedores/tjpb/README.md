---
status: pendente
atualizado: 2026-12-16
owner: OficialData
tags: [judicial, tribunal, tjpb]
---

# TJPB — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **PB**.

## Onde retomar

**PJe 1º grau NO AR para CNPJ — 16/11/2026** (Felipe autorizou resolver o desafio do Cloudflare):
`tjpb_pje_primeiro_grau` pela ponte do navegador; o desafio volta ao Laravel e se resolve no 2Captcha (~US$ 0,0075).
BB 30 com corte; vazio legível. Só CNPJ (a ficha imprime CPF só de advogado). 2º grau (`consultapublica-pjesg/pje2g`)
não respondeu à pesquisa — fora até medir de novo. [Ledger](smokes.md).

Nenhuma fonte específica deste tribunal foi identificada no recorte do registry inspecionado. Isso não prova ausência de software, acervo ou acesso público. Próximo passo: Fase 1, identificar sistemas e certidões antes de implementar.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- [Smokes](smokes.md): ledger das medições.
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

- 2026-12-16: 1º grau `degradado`, desafio passa mas a página estoura 45 s ([smokes](smokes.md)).
- 2026-11-16 — 2º grau remedido (125 s num vazio, fora); custo do desafio passa a ir para `provedor_custos`.
- 2026-11-16 — Desafio do Cloudflare resolvido na aba (autorizado); 1º grau por CNPJ no ar ([smokes](smokes.md)).
- 2026-11-16 — Consulta pública medida: desafio do Cloudflare não cede ao navegador honesto + residencial sem solver.
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
