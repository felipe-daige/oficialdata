---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, tjms]
---

# TJMS — memória de cobertura

[Estados](estados.md) · [Convenções e índice](README.md) · [Fontes nacionais](fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **MS**.

## Onde retomar

E-SAJ e eproc coexistem. Há modelos de certidão adicionais registrados e prontos nesta leitura; a spec antiga que dizia somente cível é histórica e não deve determinar o catálogo atual. Gate pronto não substitui smoke positivo por modelo.

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [certidao_tjms](../../../app/Services/Consultas/Fontes/Advocacia/TjmsPedidoFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjms_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjmsCivelDiretaFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjms_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjmsCriminalFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjms_falencia](../../../app/Services/Consultas/Fontes/Advocacia/TjmsFalenciaFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjms_crime_militar](../../../app/Services/Consultas/Fontes/Advocacia/TjmsCrimeMilitarFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjms_inventarios](../../../app/Services/Consultas/Fontes/Advocacia/TjmsInventariosFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [tjms_esaj_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjmsEsajSegundoGrauFonte.php) | `esaj` | Processos / descoberta | sim | 2 | sim / sim / sim |
| [tjms_esaj_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjmsEsajPrimeiroGrauFonte.php) | `esaj` | Processos / descoberta | sim | 1 | sim / sim / sim |
| [tjms_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjmsEprocPrimeiroGrauFonte.php) | `eproc` | Processos / descoberta | sim | 1 | sim / sim / sim |
| [tjms_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjmsEprocSegundoGrauFonte.php) | `eproc` | Processos / descoberta | sim | 2 | sim / sim / sim |

## Contratos, provas e contexto

- [tjms-eproc — contrato](../tjms-eproc/README.md) · [smokes](../tjms-eproc/smokes.md)
- [certidoes-distribuicao-tjms.md](../../verticais/advocacia/certidoes-distribuicao-tjms.md) (contexto datado; pode ser documento local não versionado).
- [Inventário documental completo](referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
