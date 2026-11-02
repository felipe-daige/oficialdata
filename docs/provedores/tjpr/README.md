---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [judicial, tribunal, tjpr]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJPR — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **PR**.

## Onde retomar

SCMPP e Projudi são portas distintas. A presença de relações Projudi e gate pronto não comprova leitura de movimentações nem carteira integral. Certidões de 1º grau podem depender do distribuidor da comarca e custas; a spec não é emissão homologada.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [tjpr-scmpp — contrato](scmpp.md) · [smokes](scmpp-smokes.md)
- [certidoes-distribuicao-tjpr.md](../../verticais/advocacia/certidoes-distribuicao-tjpr.md) (contexto datado; pode ser documento local não versionado).
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.

## CPF liberado nos dois graus do Projudi — 02/11/2026

`tjpr_projudi_primeiro_grau` (46 declarados, 20 na página 1) e `tjpr_projudi_segundo_grau` (40 e 20)
passaram a atender **CPF**, cada grau com prova própria. Relação PF grande cai na mesma paginação
paga da de CNPJ. [Provas](scmpp-smokes.md#2026-11-02--positivo-por-cpf-nos-dois-graus-do-projudi).
