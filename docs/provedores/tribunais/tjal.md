---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, tjal]
---

# TJAL — memória de cobertura

[Estados](estados.md) · [Convenções e índice](README.md) · [Fontes nacionais](fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **AL**.

## Onde retomar

Há fontes específicas no inventário abaixo. Revisar contrato, fixture e ledger por operação antes de ampliar; disponibilidade não comprova todos os acervos.

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [certidao_tjal_civel](../../../app/Services/Consultas/Fontes/Advocacia/TjalCivelFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjal_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjalCriminalFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjal_falencia](../../../app/Services/Consultas/Fontes/Advocacia/TjalFalenciaFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [tjal_esaj_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjalEsajPrimeiroGrauFonte.php) | `esaj` | Processos / descoberta | sim | 1 | sim / sim / sim |
| [tjal_esaj_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjalEsajSegundoGrauFonte.php) | `esaj` | Processos / descoberta | sim | 2 | sim / sim / não |

## Contratos, provas e contexto

- [certidoes-distribuicao-tjal.md](../../verticais/advocacia/certidoes-distribuicao-tjal.md) (contexto datado; pode ser documento local não versionado).
- [Inventário documental completo](referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
