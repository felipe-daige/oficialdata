---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, tjrj]
---

# TJRJ — memória de cobertura

[Estados](estados.md) · [Convenções e índice](README.md) · [Fontes nacionais](fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **RJ**.

## Onde retomar

Há fontes específicas no inventário abaixo. Revisar contrato, fixture e ledger por operação antes de ampliar; disponibilidade não comprova todos os acervos.

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [certidao_tjrj_civel](../../../app/Services/Consultas/Fontes/Advocacia/TjrjCivelDiretaFonte.php) | `tjrj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjrj_falencia](../../../app/Services/Consultas/Fontes/Advocacia/TjrjFalenciaDiretaFonte.php) | `tjrj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjrj_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjrjCriminalDiretaFonte.php) | `tjrj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjrj_fazendaria](../../../app/Services/Consultas/Fontes/Advocacia/TjrjFazendariaDiretaFonte.php) | `tjrj_certidoes` | Certidão | sim | — | — / — / — |
| [tjrj_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjrjEprocPrimeiroGrauFonte.php) | `eproc` | Processos / descoberta | sim | 1 | sim / sim / sim |
| [tjrj_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjrjEprocSegundoGrauFonte.php) | `eproc` | Processos / descoberta | sim | 2 | sim / sim / não |
| [tjrj_processos](../../../app/Services/Consultas/Fontes/Advocacia/TjrjProcessosFonte.php) | `infosimples` | Processos / descoberta | não | 1 | não / sim / — |
| [tjrj_eproc_processos](../../../app/Services/Consultas/Fontes/Advocacia/TjrjEprocProcessosFonte.php) | `infosimples` | Processos / descoberta | sim | 1 | sim / sim / — |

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
