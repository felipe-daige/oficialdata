---
status: em-andamento
atualizado: 2026-11-01
owner: OficialData
tags: [judicial, tribunal, tse]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TSE — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Superior / nacional**. Recorte territorial para organizar o trabalho: **Nacional**.

## Onde retomar

**Dossiê CNPJ — revisão 01/11/2026:** `tse_processos` é uma quarta relação documental fora
de `FonteProcessual`, não mera fonte correlata. Implementação `TseProcessosFonte`, provider
InfoSimples, slug `tribunal/tse/pje`, entrada CNPJ e lista esperada `data[0].processos[]`;
essa forma positiva não foi comprovada pelo smoke de 10/09/2026, que retornou **603 sem
cobrança** (consulta não habilitada). O ledger do intermediário registra decisão permanente
de **não solicitar liberação à InfoSimples**: futura descoberta requer caminho nativo com
contrato e prova próprios. Não reabrir o gate nem propor novo smoke pago dessa revenda.
`quitacao_eleitoral` atende PF e fica para a etapa posterior; certidão não é carteira processual.
[Prova e decisão](../infosimples/smokes.md#2026-09-10--4-processuais-fechadas-quais-dá-para-abrir-r-048).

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

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
