---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [judicial, tribunal, tjal]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJAL — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **AL**.

## Onde retomar

Há fontes específicas no inventário abaixo. Revisar contrato, fixture e ledger por operação antes de ampliar; disponibilidade não comprova todos os acervos.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [certidoes-distribuicao-tjal.md](../../verticais/advocacia/certidoes-distribuicao-tjal.md) (contexto datado; pode ser documento local não versionado).
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.

## Fonte do eproc criada, fechada por egresso — 02/11/2026

O tribunal migra para o **eproc** unidade por unidade desde 20/07/2026 (1º Juizado Especial Cível da
Capital primeiro), e a própria certidão do TJAL declara que não contempla processos do eproc: o
acervo está partido e a descoberta por documento falava só com o e-SAJ.

`tjal_eproc_primeiro_grau` e `tjal_eproc_segundo_grau` existem desde hoje e **nascem fechadas**: o
balanceador do tribunal devolve 403 em todo caminho para o nosso egresso, enquanto o TJAC responde
200 do mesmo lugar. Falta uma corrida pela saída residencial — o caminho que o TJSE e o TJRJ `-cp`
já usam em produção. Gate: `EPROC_TJAL_1G_HABILITADO` / `_2G_`, mais liberação da chave.
[Medição e contrato](eproc-smokes.md#2026-11-02--fonte-criada-fechada-balanceador-recusa-o-nosso-egresso).

## CPF liberado nos dois graus do e-SAJ — 02/11/2026

`tjal_esaj_primeiro_grau` (10 autos) e `tjal_esaj_segundo_grau` (1 auto) passaram a atender **CPF**
na varredura judicial, cada grau com positivo próprio medido.
[Provas](smokes.md#2026-11-02--positivo-por-cpf-nos-dois-graus-do-e-saj). Limites do acervo e-SAJ e
a paginação sob demanda não mudaram.
