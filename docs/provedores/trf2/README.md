---
status: em-andamento
atualizado: 2026-11-01
owner: OficialData
tags: [judicial, tribunal, trf2]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TRF2 — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Federal**. Recorte territorial para organizar o trabalho: **ES, RJ**.

## Onde retomar

**eproc NO AR — 16/11/2026** (Fase 1 paga, ~R$ 0,08). Três fontes: `trf2_eproc_rj_primeiro_grau` (origem `51…`),
`trf2_eproc_es_primeiro_grau` (`50…`), `trf2_eproc_segundo_grau`; nomes de campo sorteados casados pelo rótulo
(`App\Services\Consultas\Eproc\CamposSorteados`) antes de comprar captcha; Turnstile ~R$ 0,01 por busca.
**Número e CNPJ nas três** (vitrine, varredura e busca nacional): Caixa na JFRJ (14), Vale na JFES (401) e no 2º grau
(579). A busca casa o CNPJ exato do cadastro — Caixa/INSS/Petrobras deram zero na JFES (ente como entidade). CPF fora
(a ficha mascara o documento). Total ~R$ 0,10. [Ledger](smokes.md).

**Controle público pesquisado em 01/11/2026:** Caixa `00.360.305/0001-04`, processo
`5087667-95.2022.4.02.5101`, constam em [edital oficial da JFRJ/eproc](https://www.trf2.jus.br/sites/default/publico/jfrj/edital/2025-08/__%20510016823039%20-%20eproc%20-%20__.pdf).
É ocorrência de primeiro grau, não prova de indexação no serviço da revenda, cuja
[documentação pública](https://infosimples.com/consultas/tribunal-trf2-processo-eproc/)
aponta o eproc do TRF2. Não usar esse achado como positivo do segundo grau ou justificativa
para reabrir o gate. Fonte do controle e ressalva registradas na matriz privada; nenhuma API paga consultada.

**Dossiê CNPJ — 01/11/2026:** há também `Trf2ProcessosFonte`/`trf2_processos`, revenda
InfoSimples `tribunal/trf2/processo-eproc`, declarando relação por documento. Não implementa
`FonteProcessual` e não entra no roteador de monitoramento. A classe não é integração própria
eproc homologada. Seleção automática do kit permanece excluída: localizar prova positiva CNPJ,
limites e gates reais antes de integrar descoberta. Apolo é acervo separado. A composição
registra `relacao_fora_roteador`, evitando perder esta frente ao revisar só aquela interface.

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
