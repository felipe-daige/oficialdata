---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, tjdft]
---

# TJDFT — memória de cobertura

[Estados](estados.md) · [Convenções e índice](README.md) · [Fontes nacionais](fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **DF**.

## Onde retomar

Há fontes específicas no inventário abaixo. Revisar contrato, fixture e ledger por operação antes de ampliar; disponibilidade não comprova todos os acervos.

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [certidao_tjdft_civel](../../../app/Services/Consultas/Fontes/Advocacia/TjdftCivelFonte.php) | `tjdft_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjdft_falencia](../../../app/Services/Consultas/Fontes/Advocacia/TjdftFalenciaFonte.php) | `tjdft_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjdft_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjdftCriminalFonte.php) | `tjdft_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjdft_especial](../../../app/Services/Consultas/Fontes/Advocacia/TjdftEspecialFonte.php) | `tjdft_certidoes` | Certidão | sim | — | — / — / — |
| [tjdft_pje_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjdftPjePrimeiroGrauFonte.php) | `pje_consulta_publica` | Processos / descoberta | sim | 1 | sim / sim / não |
| [tjdft_pje_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjdftPjeSegundoGrauFonte.php) | `pje_consulta_publica` | Processos / descoberta | sim | 2 | sim / sim / não |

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
