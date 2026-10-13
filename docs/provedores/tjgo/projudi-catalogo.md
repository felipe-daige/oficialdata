---
status: em-andamento
atualizado: 2026-10-08
owner: OficialData
tags: [provedor, tjgo, catalogo]
---

# Catálogo — Projudi TJGO

| Fonte | Grau | Endereçamento | Custo | Estado |
|---|---|---|---|---|
| `tjgo_projudi_processos` | 1º e 2º (busca única, sem distinção por linha) | CPF/CNPJ positivos; nome/número corrigidos; OAB por inscrição completa com UF/complemento (ver [contrato](projudi.md)) | 1 token Turnstile (~R$ 0,03) via residencial | 🟢 **NO AR desde 2026-09-22** |

Base: `https://projudi.tjgo.jus.br`. `PROJUDI_TJGO_HABILITADO=true`, registrada em
`advocacia.fontes_publicas_liberadas`, escada de preço em `precos_por_plano` (mesma da família
Projudi/eproc: enterprise R$0, corporativo R$0,20, escritório R$0,30, profissional R$0,50,
essencial R$0,60 — decisão do Felipe, "o mesmo preço dos demais"). **Sem canário/breaker
próprio** — ver gap 4 do [README](projudi.md#gaps). Contrato completo: [README](projudi.md).
