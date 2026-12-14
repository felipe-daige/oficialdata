---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [judicial, tribunal, trf1]
---

# TRF1 — inventário de fontes

[Visão geral](README.md) · [Catálogo operacional](catalogo-operacional.md) · [Contrato do PJe 1.x](pje-consulta-publica.md)

## Fontes verificadas no código e runtime

| Chave | Provider | Implementação | Configuração | Graus / J.TR | Estado |
|---|---|---|---|---|---|
| `trf1_pje_primeiro_grau` | `trf1_pje` | `Trf1PjePrimeiroGrauFonte` + `Trf1PjeProvider`, núcleo `PjeLegado\RichFacesPje` (compartilhado com o TJBA) | `consultas.providers.trf1_pje` | 1 e 2 (card único) / `4.01` | à venda desde 2026-10-16 (Consulta Processual) |
| `trf1_pje_segundo_grau` | `trf1_pje` | `Trf1PjeSegundoGrauFonte` + `Trf1PjeProvider`, núcleo `PjeLegado\RichFacesPje` (compartilhado com o TJBA) | `consultas.providers.trf1_pje` | 1 e 2 (card único) / `4.01` | à venda desde 2026-10-16 (Consulta Processual) |

Busca por CPF/CNPJ com partição por data de autuação contra o teto de 30; ficha e monitoramento
por número. Certidão do TRF1: pela Unificada do CJF (`certidao_trf`), fora deste diretório.
Fontes nacionais não são automaticamente homologação local.
