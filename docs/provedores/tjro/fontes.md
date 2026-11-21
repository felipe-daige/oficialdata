---
status: em-andamento
atualizado: 2026-11-14
owner: OficialData
tags: [judicial, tribunal, tjro]
---

# TJRO — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

| Chave | Sistema | Provider | Por número | Por CPF/CNPJ |
|---|---|---|---|---|
| `tjro_pje_primeiro_grau` | PJe 1.x 1º grau | `pje_legado` | sim | não (busca de 144 s) |
| `tjro_pje_segundo_grau` | PJe 1.x 2º grau | `pje_legado` | sim | sim |

Gates: `PJE_LEGADO_TJRO_HABILITADO`, `PJE_LEGADO_TJRO_BUSCA_DOCUMENTO`; liberação em
`advocacia.fontes_publicas_liberadas`. Fontes nacionais não são automaticamente homologação local.
