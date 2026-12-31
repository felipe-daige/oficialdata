---
status: em-andamento
atualizado: 2026-12-20
owner: OficialData
tags: [provedor, catalogo, trf1]
---

# TRF1 — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Situação em **20/12/2026**. A disponibilidade exige conferir o canal, a manutenção,
a sessão e a saúde da fonte. O registro de uma chave não garante venda.

| Chave e implementação | Provider | Canal | Situação |
|---|---|---|---|
| [trf1_pje_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/Trf1PjePrimeiroGrauFonte.php) | `trf1_pje` | PJe 2.x, consulta própria | Independente do segundo grau |
| [trf1_pje_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/Trf1PjeSegundoGrauFonte.php) | `trf1_pje` | PJe 2.x, consulta própria | Em manutenção, HTTP 403 |
| [pdpj_processos_trf1_g2](../../../app/Services/Consultas/Fontes/Advocacia/PdpjProcessosFonte.php) | `pdpj` | Busca nacional por documento, quando falta só o segundo grau | [Amostra parcial confirmada](smokes.md#2026-12-20--segundo-grau-na-busca-nacional) |

A composição escolhe a reserva do [PDPJ](../cnj/README.md). Não há troca por
`CaminhoDiretoResolver`, nem consulta avulsa adicional. O [provider do TRF1](../../../app/Services/Consultas/Providers/Trf1PjeProvider.php)
e o [provider do PDPJ](../../../app/Services/Consultas/Providers/PdpjProvider.php) usam contratos independentes.
