---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, tjba]
---

# TJBA — memória de cobertura

[Estados](estados.md) · [Convenções e índice](README.md) · [Fontes nacionais](fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **BA**.

## Onde retomar

Há eproc, PJe, Projudi, SAJ histórico e listas derivadas de certidões; não tratar o tribunal como um sistema único. O contrato tem entregas posteriores ao antigo bloqueio da busca PJe por documento/OAB: consultar suas atualizações e o código antes de repetir a pendência. Eproc é piloto de competência delegada; SAJ é histórico. Homologação de carteira integral continua distinta da existência dessas fontes. Certidões e processos têm pendências próprias.

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [certidao_tjba_civel](../../../app/Services/Consultas/Fontes/Advocacia/TjbaCivelFonte.php) | `tjba_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjba_falencia](../../../app/Services/Consultas/Fontes/Advocacia/TjbaFalenciaFonte.php) | `tjba_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjba_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjbaCriminalFonte.php) | `tjba_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjba_criminal_2g](../../../app/Services/Consultas/Fontes/Advocacia/TjbaCriminalSegundoGrauFonte.php) | `tjba_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjba_juizado_civel](../../../app/Services/Consultas/Fontes/Advocacia/TjbaJuizadoCivelFonte.php) | `tjba_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjba_inventario](../../../app/Services/Consultas/Fontes/Advocacia/TjbaInventarioFonte.php) | `tjba_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjba_interdicao](../../../app/Services/Consultas/Fontes/Advocacia/TjbaInterdicaoFonte.php) | `tjba_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjba_eleitoral_2g](../../../app/Services/Consultas/Fontes/Advocacia/TjbaEleitoralSegundoGrauFonte.php) | `tjba_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjba_juizado_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjbaJuizadoCriminalFonte.php) | `tjba_certidoes` | Certidão | sim | — | — / — / — |
| [tjba_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjbaEprocPrimeiroGrauFonte.php) | `eproc` | Processos / descoberta | sim | 1 | sim / sim / sim |
| [tjba_saj_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjbaSajPrimeiroGrauFonte.php) | `tjba_saj` | Processos / descoberta | sim | 1 | sim / sim / sim |
| [tjba_saj_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjbaSajSegundoGrauFonte.php) | `tjba_saj` | Processos / descoberta | sim | 2 | sim / sim / sim |
| [tjba_pje_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjbaPjePrimeiroGrauFonte.php) | `tjba_pje` | Processos / descoberta | sim | 1 | sim / sim / sim |
| [tjba_pje_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjbaPjeSegundoGrauFonte.php) | `tjba_pje` | Processos / descoberta | sim | 2 | sim / sim / sim |
| [tjba_projudi_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjbaProjudiPrimeiroGrauFonte.php) | `tjba_projudi` | Processos / descoberta | sim | 1 | sim / sim / sim |
| [tjba_carteira_cnpj](../../../app/Services/Consultas/Fontes/Advocacia/TjbaCarteiraCnpjFonte.php) | `tjba_certidoes` | Processos / descoberta | sim | 1 | não / sim / não |
| [tjba_carteira_falencias_cnpj](../../../app/Services/Consultas/Fontes/Advocacia/TjbaCarteiraFalenciasCnpjFonte.php) | `tjba_certidoes` | Processos / descoberta | sim | 1 | não / sim / não |

## Contratos, provas e contexto

- [tjba-eproc — contrato](../tjba-eproc/README.md) · [smokes](../tjba-eproc/smokes.md)
- [certidoes-distribuicao-tjba.md](../../verticais/advocacia/certidoes-distribuicao-tjba.md) (contexto datado; pode ser documento local não versionado).
- [Inventário documental completo](referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
