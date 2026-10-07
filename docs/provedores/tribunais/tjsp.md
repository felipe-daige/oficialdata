---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, tjsp]
---

# TJSP — memória de cobertura

[Estados](estados.md) · [Convenções e índice](README.md) · [Fontes nacionais](fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **SP**.

## Onde retomar

Separar e-SAJ, eproc por sessão, índice nominal de distribuições e certidões. Índice diário não é todo o acervo antigo; migração pode conservar o CNJ e congelar o histórico no sistema antigo. Não usar a OAB pessoal do Felipe. Decisão de unificar cards é de produto, não autorização para alterar a UI nesta organização.

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [certidao_tjsp](../../../app/Services/Consultas/Fontes/Advocacia/TjspPedidoCertidaoFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_civel_2grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspCertidaoCivelSegundoGrauFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_criminal_eproc](../../../app/Services/Consultas/Fontes/Advocacia/TjspCriminalEprocFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_criminal_2grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspCriminalSegundoGrauFonte.php) | `requerimento_email` | Certidão | não | — | — / — / — |
| [certidao_tjsp_falencias](../../../app/Services/Consultas/Fontes/Advocacia/TjspFalenciasFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_inventarios](../../../app/Services/Consultas/Fontes/Advocacia/TjspInventariosFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_civel](../../../app/Services/Consultas/Fontes/Advocacia/TjspCivelDistribuicaoFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjspCriminalFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_execucao_penal](../../../app/Services/Consultas/Fontes/Advocacia/TjspExecucaoPenalFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_falencias_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspFalenciasDiretaFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_inventarios_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspInventariosDiretaFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_civel_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspCivelDistribuicaoDiretaFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_criminal_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspCriminalDiretaFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_execucao_penal_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspExecucaoPenalDiretaFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspCivelEprocDiretaFonte.php) | `eproc_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_civel_2grau_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspCivelSegundoGrauEprocDiretaFonte.php) | `eproc_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjsp_criminal_eproc_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjspCriminalEprocDiretaFonte.php) | `eproc_certidoes` | Certidão | sim | — | — / — / — |
| [tjsp_esaj_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspEsajPrimeiroGrauFonte.php) | `esaj` | Processos / descoberta | sim | 1 | sim / sim / sim |
| [tjsp_esaj_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspEsajSegundoGrauFonte.php) | `esaj` | Processos / descoberta | sim | 2 | sim / sim / sim |
| [tjsp_eproc_distribuicao](../../../app/Services/Consultas/Fontes/Advocacia/TjspEprocDistribuicaoFonte.php) | `eproc_distribuicao` | Processos / descoberta | sim | 1, 2 | não / sim / não |
| [tjsp_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspPrimeiroGrauFonte.php) | `infosimples` | Processos / descoberta | sim | 1 | sim / sim / — |
| [tjsp_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjspSegundoGrauFonte.php) | `infosimples` | Processos / descoberta | sim | 2 | sim / sim / — |

## Contratos, provas e contexto

- [certidoes-distribuicao-tjsp.md](../../verticais/advocacia/certidoes-distribuicao-tjsp.md) (contexto datado; pode ser documento local não versionado).
- [trocas-de-card-tjmg-tjsp.md](../../produtos/monitoramento-processos/trocas-de-card-tjmg-tjsp.md) (contexto datado; pode ser documento local não versionado).
- [eproc-distribuicao-tjsp.md](../../produtos/monitoramento-processos/eproc-distribuicao-tjsp.md) (contexto datado; pode ser documento local não versionado).
- [Inventário documental completo](referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
