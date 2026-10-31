---
status: pendente
atualizado: 2026-10-30
owner: OficialData
tags: [provedor, evidencias, sefaz-mt]
---

# SEFAZ-MT — provas e smokes

[Visão geral](README.md) · [Contrato da CND estadual](certidao-debitos.md)

Ledger **append-only**: uma linha por ato na origem, com data, alvo, desfecho, custo e onde está a
evidência. Nunca reescrever entrada anterior; nunca guardar segredo ou sessão aqui.

## Nenhuma certidão emitida até 2026-10-30

🔴 **A certidão de MT NUNCA foi emitida por nós.** O contrato saiu de `GET` público e da leitura do
JavaScript do portal. Não houve POST no formulário, logo não há desfecho medido, PDF arquivado nem
tempo real.

Quando acontecer, registrar aqui: data, alvo, tipo de documento, desfecho, número da certidão, se o
servlet exigiu o `cf-turnstile-response`, se o gate interceptou o POST, tempo e o caminho do PDF em
`assets-privados/`.

## Gate de captcha aberto por prova de trabalho — 30/10/2026 (R$ 0, sem emissão)

Único POST dado em MT até aqui, **autorizado pelo Felipe por chamada**. Não emite certidão, não
manda documento nenhum no corpo e não custa nada: serve só para saber se o caminho gratuito existe.

| Campo | Valor |
|---|---|
| Chamada | `POST /auth/captcha/validate` com `{token, provider: "altcha", context: "cnd"}` |
| Corpo | a prova de trabalho resolvida aqui — **sem CPF, sem CNPJ, sem dado de alvo** |
| Resposta | `200` `{"valid":true}` em **0,13 s** |
| Efeito | o `GET …/ServletRotdAberto?origem=60` passou a servir **o formulário real** (10.753 bytes) em vez do interstitial |
| Custo | **R$ 0** |

🟢 **O servidor aceita `provider: "altcha"` mesmo não sendo o que o navegador usa** — é isto que faz
de MT a melhor UF com captcha: o navegador pagaria Turnstile ou reCAPTCHA v3; nós pagamos CPU.

## Medições sem custo — 2026-10-30 (R$ 0, sem emissão)

| O que foi medido | Resultado |
|---|---|
| `GET …/ServletRotdAberto?origem=60` (antes do gate) | `200`, 6.086 bytes — interstitial, título `SEFAZ-MT \| Captcha` |
| `GET /auth/captcha/captcha.js` | `200`, 7.239 bytes; `init()` com `["cloudflare","google"]` cravado |
| `GET /auth/captcha/api/providers` | `200` `["cloudflare","altcha","google"]` — capacidade, não configuração |
| `GET /auth/captcha/api/altcha/challenge` | `200`, desafio assinado: `SHA-256`, `maxnumber: 100000`, `salt` com `expires` |
| Prova de trabalho, 3 amostras | **41.194 · 64.252 · 65.233 iterações**, 40 a 107 ms (1 thread) |
| Cookies | `f5avraaaaaaaaaaaaaaaa_session_`, `TS01ad043d` → F5 BIG-IP ASM |
| Formulário (depois do gate) | `200`, 10.753 bytes; campos no [contrato](certidao-debitos.md) |
