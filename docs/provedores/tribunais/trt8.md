---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, trt8]
---

# TRT8 — memória de cobertura

[Estados](estados.md) · [Convenções e índice](README.md) · [Fontes nacionais](fontes-nacionais.md)

Ramo: **Trabalhista**. Recorte territorial para organizar o trabalho: **AP, PA**.

## Onde retomar

Há fontes específicas no inventário abaixo. Revisar contrato, fixture e ledger por operação antes de ampliar; disponibilidade não comprova todos os acervos.

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [trt8_pje_consulta_api_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/Trt8PjeConsultaApiPrimeiroGrauFonte.php) | `pje_consulta_api` | Processos / descoberta | sim | 1 | sim / não / — |
| [trt8_pje_consulta_api_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/Trt8PjeConsultaApiSegundoGrauFonte.php) | `pje_consulta_api` | Processos / descoberta | sim | 2 | sim / não / — |

## Contratos, provas e contexto

- [Contrato compartilhado PJe/TRTs e medições históricas](../../produtos/monitoramento-processos/proxy-residencial-e-os-24-trts.md).
- [Inventário documental completo](referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
