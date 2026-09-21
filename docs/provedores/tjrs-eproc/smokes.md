---
status: em-andamento
atualizado: 2026-09-20
owner: OficialData
tags: [provedor, tjrs, smokes]
---

# Evidência operacional — TJRS

Ledger append-only. **Nenhuma consulta positiva ou CAPTCHA pago.**

- 2026-09-20 — GET dos formulários `eproc1g`/`eproc2g`: HTTP 403. Pelo container: 403, 9 bytes. Repetição do 1º grau via proxy residencial configurado: 403, 9 bytes. Sem processo consultado. A medição histórica de acesso por proxy não se reproduziu.

- 2026-09-20 — Reprodução independente da medição relatada por Claude às 21:40: GET direto em `eproc1g` e `eproc2g`, UA `Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36`: **403, 9 bytes nos dois**. User-Agent de navegador não removeu a recusa. Nenhum CAPTCHA ou consulta processual; R$ 0. Evidência temporária `/tmp/recheck-sul-results.json`.
