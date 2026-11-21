---
status: em-andamento
atualizado: 2026-11-13
owner: OficialData
tags: [provedor, evidencias, trt12]
---

# TRT12 — provas e smokes

[Visão geral](README.md) · [Fontes](fontes.md) · [AWS WAF](pje-consulta-aws-waf.md)

Ledger append-only. Nunca salvar token, sessão ou credencial aqui.

## 2026-11-13 — `trt12_pje_consulta_api_primeiro_grau`, processo `0001082-19.2026.5.12.0027`

- Autorização: OK do Felipe para 1 smoke.
- 1ª tentativa: `retry` em 11,6 s, sem captcha PJe e sem custo. A conferência do token levou `403`
  porque faltavam os client hints (`sec-ch-ua`, `Sec-Fetch-*`). Diagnóstico por GETs grátis no
  mesmo IP residencial; corrigido em `PjeConsultaApiProvider::cabecalhosDeNavegador()`.
- 2ª tentativa: **sucesso em 25,3 s** (passaporte ~11 s + 3 chamadas da família), ATSum da 2ª Vara
  do Trabalho de Criciúma, partes, valor e movimentações. Custo: 1 captcha PJe (~R$ 0,015) +
  ~0,6 MB de residencial.
