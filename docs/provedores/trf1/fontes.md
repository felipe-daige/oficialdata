---
status: em-andamento
atualizado: 2026-12-20
owner: OficialData
tags: [judicial, tribunal, trf1]
---

# TRF1 — inventário de fontes

[Visão geral](README.md) · [Catálogo operacional](catalogo-operacional.md) · [PJe 1.x histórico](pje-consulta-publica.md)

| Chave | Provider | Implementação | Grau | Uso |
|---|---|---|---|---|
| `trf1_pje_primeiro_grau` | `trf1_pje` | `Trf1PjePrimeiroGrauFonte` e `Trf1PjeProvider` | 1º | PJe 2.x por documento ou número, sujeito à saúde da origem |
| `trf1_pje_segundo_grau` | `trf1_pje` | `Trf1PjeSegundoGrauFonte` e `Trf1PjeProvider` | 2º | PJe 2.x em manutenção desde 03/12 |
| `pdpj_processos_trf1_g2` | `pdpj` | `PdpjProcessosFonte` e `PdpjProvider` | 2º | Reserva na busca nacional por documento, com sessão válida |

O segmento é `4.01`. No PJe, a partição por data de autuação trata o limite de 300 resultados
por busca. No PDPJ, o filtro `401` devolve os graus juntos e a conferência é por tramitação.
Leia os [limites de cobertura](README.md) e a [prova por canal](smokes.md). A certidão unificada
`certidao_trf` pertence ao [CJF](../cjf/README.md).
