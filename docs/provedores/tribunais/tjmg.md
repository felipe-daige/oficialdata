---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, tjmg]
---

# TJMG — memória de cobertura

[Estados](estados.md) · [Convenções e índice](README.md) · [Fontes nacionais](fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **MG**.

## Onde retomar

Eproc 1º/2º e certidões RUPE têm caminhos distintos. Documentos antigos que dizem que a fonte RUPE não existe divergem das classes de certidão registradas nesta leitura; conferir classe/config e provas antes de reabrir implementação.

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [certidao_tjmg_civel](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTjmgCivelFonte.php) | `rpa_tjmg` | Certidão | sim | — | — / — / — |
| [certidao_tjmg_criminal](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTjmgCriminalFonte.php) | `rpa_tjmg` | Certidão | sim | — | — / — / — |
| [tjmg_processos](../../../app/Services/Consultas/Fontes/Advocacia/TjmgProcessosFonte.php) | `infosimples` | Processos / descoberta | sim | — | — / — / — |
| [tjmg_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjmgEprocPrimeiroGrauFonte.php) | `eproc` | Processos / descoberta | sim | 1 | sim / sim / sim |
| [tjmg_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjmgEprocSegundoGrauFonte.php) | `eproc` | Processos / descoberta | sim | 2 | sim / sim / não |

## Contratos, provas e contexto

- [certidao-tjmg-rupe.md](../../verticais/advocacia/certidao-tjmg-rupe.md) (contexto datado; pode ser documento local não versionado).
- [trocas-de-card-tjmg-tjsp.md](../../produtos/monitoramento-processos/trocas-de-card-tjmg-tjsp.md) (contexto datado; pode ser documento local não versionado).
- [Inventário documental completo](referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
