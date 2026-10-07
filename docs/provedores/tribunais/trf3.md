---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, trf3]
---

# TRF3 — memória de cobertura

[Estados](estados.md) · [Convenções e índice](README.md) · [Fontes nacionais](fontes-nacionais.md)

Ramo: **Federal**. Recorte territorial para organizar o trabalho: **MS, SP**.

## Onde retomar

Há fontes específicas no inventário abaixo. Revisar contrato, fixture e ledger por operação antes de ampliar; disponibilidade não comprova todos os acervos.

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [certidao_trf3](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf3Fonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_trf3_direta](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf3DiretaFonte.php) | `rpa_trf3` | Certidão | sim | — | — / — / — |
| [certidao_trf3_criminal](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf3CriminalFonte.php) | `rpa_trf3` | Certidão | sim | — | — / — / — |
| [certidao_trf3_eleitoral](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf3EleitoralFonte.php) | `rpa_trf3` | Certidão | sim | — | — / — / — |

## Contratos, provas e contexto

- Contrato específico ainda precisa ser consolidado; não criar parâmetros ou prometer cobertura com base apenas no nome do tribunal.
- [Inventário documental completo](referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
