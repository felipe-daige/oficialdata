---
status: em-andamento
atualizado: 2026-11-13
owner: OficialData
tags: [provedor, evidencias, trt3]
---

# TRT3 — provas e smokes

[Visão geral](README.md) · [Fontes](fontes.md)

Ledger append-only. Nunca salvar token, sessão ou credencial aqui.

## 2026-11-13 — consulta processual atrás do CAPTCHA do AWS WAF, voucher pago

- Autorização: Felipe ("quero que faça o trt3").
- Caminho: Chrome honesto do `rpa-tjes` + residencial (mesma sessão para o 2Captcha), voucher
  `AmazonTask` por `ceat/comum.js` (`passarAwsDoCorpo`, depois `passarAws`).
- Resultado: 3 vouchers pedidos; 1 sem solução em 120 s; 2 aplicados (`submitCaptcha` ok) e a
  página voltou ao CAPTCHA após o reload nas duas vezes. API `/pje-consulta-api/api/propriedades`
  seguiu `405`. Custo: até 2 vouchers AmazonTask (centavos).
- Leitura: sem caminho hoje. Não repetir sem hipótese nova.
