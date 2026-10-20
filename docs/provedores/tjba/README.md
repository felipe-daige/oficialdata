---
status: em-andamento
atualizado: 2026-10-20
owner: OficialData
tags: [judicial, tribunal, tjba]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJBA — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **BA**.

## Onde retomar

Há eproc, PJe, Projudi, SAJ histórico e listas derivadas de certidões; não tratar o tribunal como um sistema único. O contrato tem entregas posteriores ao antigo bloqueio da busca PJe por documento/OAB: consultar suas atualizações e o código antes de repetir a pendência. Eproc é piloto de competência delegada; SAJ é histórico. Homologação de carteira integral continua distinta da existência dessas fontes. Certidões e processos têm pendências próprias.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [tjba-eproc — contrato](sistemas.md) · [smokes](smokes.md)
- [certidoes-distribuicao-tjba.md](../../verticais/advocacia/certidoes-distribuicao-tjba.md) (contexto datado; pode ser documento local não versionado).
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-20 — Monitoramento por número: `80…` passa ao PJe (eproc só `5…`); sete processos PJe da conta u583 tinham ido ao eproc em 19/10 e terminado "sem resposta". PJe achou o primeiro no smoke pago; contrato em [sistemas](sistemas.md), prova em [smokes](smokes.md#2026-10-19--roteamento-por-número-u583).
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
