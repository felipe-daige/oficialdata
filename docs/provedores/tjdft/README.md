---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [judicial, tribunal, tjdft]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJDFT — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **DF**.

## Onde retomar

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

## Contrato defensivo PJe público — 15/10/2026

- [x] Auditoria de sessão/sinais e correção do monitor/contrato, preservando gates.

`PjeConsultaPublicaProvider` agora exige `result` como lista de linhas com `numeroProcesso`: null, texto, objeto e linhas de erro viram retry, nunca ausência de processos. Negativa explícita de lista vazia preservada. Testes simulados, sem consultar processo ou alterar cobertura/gates dos dois graus.

Ver [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).

Log 15/10/2026: contrato defensivo pje público revisado com implementação e produção; evidências e limites no ledger do órgão.

## CPF liberado no PJe de 1º grau — 02/11/2026

`tjdft_pje_primeiro_grau` passou a atender **CPF** por laço fechado: a busca devolveu o mesmo auto
publicado no DJEN (Vara Cível de Planaltina). O 2º grau deu vazio com o mesmo CPF e segue só CNPJ.
[Provas](smokes.md#2026-11-02--positivo-por-cpf-no-pje-de-1º-grau-em-laço-fechado). Teto por busca e
janelas de data continuam valendo.
