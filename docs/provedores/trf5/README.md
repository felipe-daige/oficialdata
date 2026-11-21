---
status: em-andamento
atualizado: 2026-11-15
owner: OficialData
tags: [judicial, tribunal, trf5]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TRF5 — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Federal**. Recorte territorial para organizar o trabalho: **AL, CE, PB, PE, RN, SE**.

## Onde retomar

**PJe 2º grau NO AR — 15/11/2026:** `trf5_pje_segundo_grau` (provider `pje_legado`, portal
`pje2g.trf5.jus.br/pjeconsulta`, datacenter direto, R$ 0,00) por número e por CPF/CNPJ, com a
relação de 30 dividida por data. CNPJ positivo (BB, CEF) e CPF em laço fechado 3/3 no
[ledger](smokes.md). Entra na varredura e na busca processual nacional (AL, CE, PB, PE, RN, SE).
**1º grau só por NÚMERO (16/11/2026):** `trf5_pje_primeiro_grau` lê a ficha em ~3 s (monitoramento). Por documento
não: a relação renderiza uma linha só, fora de ordem de autuação. A consulta clássica `cp.trf5.jus.br/cp/` serve
só o acervo antigo por número; a busca por documento dela dá erro do servidor ([ledger](smokes.md)).

**Dossiê CNPJ — 01/11/2026:** `Trf5ProcessosFonte`/`trf5_processos` declara relação por
documento via InfoSimples `tribunal/trf5/processo`, fora de `FonteProcessual`. Não inferir
movimentos de todos os processos do drill do primeiro item. Kit mantém exclusão automática
com pendência `relacao_fora_roteador`: localizar prova CNPJ, alcance, limites e gates antes de
integrar descoberta; não confundir existência da classe com homologação.

Há fontes específicas no inventário abaixo. Revisar contrato, fixture e ledger por operação antes de ampliar; disponibilidade não comprova todos os acervos.

## Documentos neste diretório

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

- 2026-11-16 — PJe 1º grau ligado só por número (`trf5_pje_primeiro_grau`); consulta clássica e divisão por data medidas.
- 2026-11-15 — PJe 2º grau ligado (`trf5_pje_segundo_grau`); 1º grau medido e deixado fora (relação de uma linha na origem).
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
