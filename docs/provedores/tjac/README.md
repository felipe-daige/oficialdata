---
status: em-andamento
atualizado: 2026-11-01
owner: OficialData
tags: [judicial, tribunal, tjac]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJAC — memória de cobertura

## CPF liberado no 1º grau, e-SAJ e eproc — 02/11/2026

`tjac_esaj_primeiro_grau` entrou em **CPF** por laço fechado (o auto devolvido é o mesmo que o DJEN
publicou) e `tjac_eproc_primeiro_grau` por positivo de 2 autos, depois de um `retry` que não é
veredito. O **2º grau do e-SAJ deu vazio** e segue só CNPJ.
[e-SAJ](smokes.md#2026-11-02--positivo-por-cpf-no-e-saj-de-1º-grau-em-laço-fechado) ·
[eproc](eproc-smokes.md#2026-11-02--positivo-por-cpf-no-eproc-de-1º-grau).

## Revisão processual PF para o kit — 01/11/2026

As filhas e-SAJ e eproc aceitam PF pelo contrato compartilhado, mas as provas processuais examinadas são CNPJ/OAB/número. Não foi localizado positivo CPF por grau nos ledgers/contratos revisados; isto não afirma que nunca houve teste. Antes de admissão PF, localizar resposta positiva autorizada com identidade e alcance declarados.

Referências: [e-SAJ](../../produtos/monitoramento-processos/esaj-direto.md), [eproc](eproc.md) e [ledger eproc](eproc-smokes.md). Sem nova consulta, emissão, gasto, credencial ou ativação PF.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **AC**.

## Onde retomar

Há fontes específicas no inventário abaixo. Revisar contrato, fixture e ledger por operação antes de ampliar; disponibilidade não comprova todos os acervos.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [tjac-eproc — contrato](eproc.md) · [smokes](eproc-smokes.md)
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.

## Auditoria do kit CNPJ — 01/11/2026

CNPJ positivo e-SAJ 1º (106 em dois controles) e 2º (10).
Referência e limites registrados no [ledger](smokes.md#2026-11-01--auditoria-documental-do-kit-cnpj).
Não homologa CPF ou criminal; sem consulta nova e sem mudança das fontes avulsas.
