---
status: em-andamento
atualizado: 2026-10-25
owner: OficialData
tags: [judicial, tribunal, tjce]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJCE — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **CE**.

## Onde retomar

Há fontes específicas no inventário abaixo. Revisar contrato, fixture e ledger por operação antes de ampliar; disponibilidade não comprova todos os acervos.

**Dois sistemas processuais (24/10/2026):** o PJe numera `3…` (1º e 2º grau) e recebe do e-SAJ o `0…` migrado com o mesmo número; o e-SAJ fica com o `0…`. O PJe é lido por número pelas `tjce_pje_primeiro_grau`/`tjce_pje_segundo_grau`; o migrado sai do e-SAJ pela frase "Migrado para o PJe". Contrato, censo e a proteção contra rajada em [pje.md](pje.md).

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- [PJe 1.x por número](pje.md): contrato da consulta pública do PJe e o roteamento PJe × e-SAJ.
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

- [x] 2026-10-25 — Leitor compartilhado reconhece `ativo/passivo` do PJe e separa advogados/documentos; ficha destaca logo, localização e portal do grau/sistema salvo. Contrato em [pje.md](pje.md); conferência local no [ledger](smokes.md), sem reconsulta.
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
- 2026-10-24 — PJe por número, 1º e 2º grau (`tjce_pje_*`): o `3036376-49.2024`, monitorado desde 21/09 e "não localizado" no e-SAJ, passa a ser lido no PJe com a apelação no 2º grau. Medição gratuita no [ledger](smokes.md).
