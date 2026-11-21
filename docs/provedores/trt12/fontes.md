---
status: pendente
atualizado: 2026-11-13
owner: OficialData
tags: [judicial, tribunal, trt12]
---

# TRT12 — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

- **CEAT** (TRT12): física e digital pelo app de certidões do PJe (`ceat_trt_direta`, estratégia `pje`, e `ceat_trt_digital_direta`) — a CEAT oficial do TRT12 é o próprio app. Conferido em produção em 13/11/2026 (`pronta()` = `true`).
- **Processos:** `trt12_pje_consulta_api_primeiro_grau` / `_segundo_grau` (`Trt12PjeConsultaApi*GrauFonte`, família `PjeConsultaApiProcessosFonteBase`), com portal `aws_waf: true`. O token do AWS WAF vem do nó `rpa-tjes` e é preso à sessão residencial (`PassaporteAwsWaf`). Registradas em 13/11/2026, **não liberadas** (`pronta()` = `false` até entrar em `$fontesPublicasValidadas`). Ver [pje-consulta-aws-waf.md](pje-consulta-aws-waf.md).
- **CNDT** (TST, nacional) cobre débito trabalhista do país inteiro, não o acervo do tribunal.
