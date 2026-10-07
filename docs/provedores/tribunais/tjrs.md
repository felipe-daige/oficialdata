---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, tjrs]
---

# TJRS — memória de cobertura

[Estados](estados.md) · [Convenções e índice](README.md) · [Fontes nacionais](fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **RS**.

## Onde retomar

Processos eproc: gates não prontos nesta leitura; prova de 403 também com Chrome honesto em 06/10 está no ledger. Frente encerrada após o bloqueio conforme orientação do usuário. Isso NÃO bloqueia automaticamente as certidões: há fontes próprias registradas prontas no mesmo tribunal.

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [certidao_tjrs_civel](../../../app/Services/Consultas/Fontes/Advocacia/TjrsCivelFonte.php) | `tjrs_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjrs_falencia](../../../app/Services/Consultas/Fontes/Advocacia/TjrsFalenciaFonte.php) | `tjrs_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjrs_familia](../../../app/Services/Consultas/Fontes/Advocacia/TjrsFamiliaFonte.php) | `tjrs_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjrs_orfanologica](../../../app/Services/Consultas/Fontes/Advocacia/TjrsOrfanologicaFonte.php) | `tjrs_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjrs_insolvencia](../../../app/Services/Consultas/Fontes/Advocacia/TjrsInsolvenciaFonte.php) | `tjrs_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjrs_execucao_patrimonial](../../../app/Services/Consultas/Fontes/Advocacia/TjrsExecucaoPatrimonialFonte.php) | `tjrs_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjrs_execucao_fiscal](../../../app/Services/Consultas/Fontes/Advocacia/TjrsExecucaoFiscalFonte.php) | `tjrs_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjrs_folha_corrida](../../../app/Services/Consultas/Fontes/Advocacia/TjrsAlvaraFolhaCorridaFonte.php) | `tjrs_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjrs_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjrsCriminalFonte.php) | `tjrs_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjrs_inelegibilidade_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjrsInelegibilidadeCriminalFonte.php) | `tjrs_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjrs_inelegibilidade_civel](../../../app/Services/Consultas/Fontes/Advocacia/TjrsInelegibilidadeCivelFonte.php) | `tjrs_certidoes` | Certidão | sim | — | — / — / — |
| [tjrs_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjrsEprocPrimeiroGrauFonte.php) | `eproc` | Processos / descoberta | não | 1 | sim / sim / não |
| [tjrs_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjrsEprocSegundoGrauFonte.php) | `eproc` | Processos / descoberta | não | 2 | sim / sim / não |

## Contratos, provas e contexto

- [tjrs-eproc — contrato](../tjrs-eproc/README.md) · [smokes](../tjrs-eproc/smokes.md)
- [certidoes-distribuicao-tjrs.md](../../verticais/advocacia/certidoes-distribuicao-tjrs.md) (contexto datado; pode ser documento local não versionado).
- [Inventário documental completo](referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
