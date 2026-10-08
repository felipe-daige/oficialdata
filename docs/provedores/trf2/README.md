---
status: em-andamento
atualizado: 2026-10-08
owner: OficialData
tags: [judicial, tribunal, trf2]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TRF2 — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Federal**. Recorte territorial para organizar o trabalho: **ES, RJ**.

## Onde retomar

**Processos — eproc (JFRJ, JFES, 2º grau):** spec pronta para implementação,
[`eproc-trf2.md`](../../produtos/monitoramento-processos/eproc-trf2.md). Medido em 2026-10-07, sem
chamada paga: três hosts de consulta (`eproc-consulta.jfrj|jfes|trf2.jus.br`) abrem do datacenter,
Turnstile + imagem, busca por número, CPF/CNPJ, OAB e nome; nomes de campo sorteados a cada carga
(casar pelo rótulo); seção pelo número (origem `51…` RJ, `50…` ES). Próximo passo: Fase 1 da spec.
A revenda `trf2_processos` (InfoSimples) segue desligada desde 2026-07-28.

Há fontes específicas no inventário abaixo. Revisar contrato, fixture e ledger por operação antes de ampliar; disponibilidade não comprova todos os acervos.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [eproc-trf2.md](../../produtos/monitoramento-processos/eproc-trf2.md) (contexto datado; pode ser documento local não versionado).
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-08 — Onde retomar aponta a spec do eproc (JFRJ/JFES/2º grau) com o estado medido em 2026-10-07.
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
