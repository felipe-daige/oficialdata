---
status: pendente
atualizado: 2026-11-13
owner: OficialData
tags: [judicial, tribunal, trt3]
---

# TRT3 — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

- **CEAT** (TRT3): física por `ceat_trt_direta` no sistema legado `certidao.trt3.jus.br` (captcha de imagem de 5 caracteres, OCR erra cerca de 2 em 4 e o auto-retry cobre); digital por `ceat_trt_digital_direta` (app de certidões do PJe). Conferido em produção em 13/11/2026 (`pronta()` = `true`).
- **Processos:** nenhuma fonte. Fora da família `PjeConsultaApiProcessosFonteBase` — `405` do CloudFront em `/consultaprocessual/` **e** em todo `/pje-consulta-api/`; `/pjekz/` responde `200` e `pje-comum-api` dá `404` (host vivo, rota errada). Remedido em 13/11/2026: é a ação CAPTCHA (imagem) do AWS WAF; Chrome honesto não passa (ver README).
- **CNDT** (TST, nacional) cobre débito trabalhista do país inteiro, não o acervo do tribunal.
