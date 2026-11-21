---
status: em-andamento
atualizado: 2026-11-14
owner: OficialData
tags: [judicial, tribunal, tjrr]
---

# TJRR — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

| Chave | Provider | Busca | Custo nosso | Estado |
|---|---|---|---|---|
| `tjrr_projudi_primeiro_grau` | `tjrr_projudi` (`TjrrProjudiProvider`) | número, CPF/CNPJ (varredura só PJ) | captcha Tencent ~R$ 0,04 por ~50 chamadas | 🟢 14/11/2026 |

Config: `consultas.providers.tjrr_projudi` (`habilitado`, `max_captchas` 6, `max_buscas` 300, `max_fichas` 3,
`tempo_max_s` 240). Liberada em `advocacia.fontes_publicas_liberadas` e na vitrine. Fontes nacionais não são
automaticamente homologação local.
