---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [judicial, tribunal, trt23]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TRT23 — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Trabalhista**. Recorte territorial para organizar o trabalho: **MT**.

## Onde retomar

**Frente MT — S3 (2026-10-16): processos por número (PJe).** A `pje-consulta-api` do TRT23 está
atrás do Anubis; o passaporte é renovado sozinho pelo `pje:anubis-renovar` ([contrato](pje-consulta-anubis.md)).
Ficha real provada nos dois graus (1º: 70 movimentações; 2º: 126, até 14/10). **Abertas em
2026-10-16** (fora de `fontes_em_manutencao`, com OK do dono). Pendente: registrar a primeira
varredura real de um processo TRT23 monitorado. Busca por CPF/CNPJ/OAB não existe sem login de advogado (`consultaterceiros`):
descoberta segue por DJEN e CEAT. CEAT do TRT23 sem Anubis, já direta.

Há fontes específicas no inventário abaixo. Revisar contrato, fixture e ledger por operação antes de ampliar; disponibilidade não comprova todos os acervos.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [PJe consulta atrás do Anubis](pje-consulta-anubis.md): desafio, prova, passaporte, renovação e runbook.
- [Contrato compartilhado PJe/TRTs e medições históricas](../../produtos/monitoramento-processos/proxy-residencial-e-os-24-trts.md).
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade — número ✅ 1º e 2º grau (2026-10-16); CPF/CNPJ/OAB só com login de advogado (`consultaterceiros`), descoberta por DJEN/CEAT.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
- 2026-10-16 — S3: Anubis na `pje-consulta-api` medido e resolvido; passaporte renovado pela agenda (prova técnica R$ 0); fontes ainda em manutenção até a ficha real.
- 2026-10-16 — Ficha real 1º/2º grau provada (R$ 0,015 cada) e fontes `trt23_pje_consulta_api_*` abertas com OK do dono.
