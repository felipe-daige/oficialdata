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

🔴 **A certidão de MT NUNCA foi emitida por nós.** Não houve POST no formulário, logo não há
desfecho medido, PDF arquivado nem tempo real.

### Tentativa de ato — 30/10/2026, autorizada, NÃO chegou a emitir

Com OK do Felipe, `cnd-estadual:smoke-direta MT --cnpj=<nosso> --confirmo` rodou **duas vezes** e
parou **antes** do formulário nas duas: `retry`, R$ 0, nada emitido.

| Tentativa | Desfecho |
|---|---|
| 1ª | `retry` em 0,32 s — gate não abriu. A mensagem era genérica, e foi corrigida por causa disto |
| 2ª | `retry` em 0,35 s — *"A SEFAZ-MT recusou o desafio da verificação de segurança por excesso de pedidos do nosso IP"* |

🔴 **O que falha é o `GET /auth/captcha/api/altcha/challenge` partindo do cliente HTTP da
aplicação.** O mesmo endpoint, chamado por `curl` de dentro do mesmo contêiner e no mesmo minuto,
respondeu `200` três vezes seguidas. O corpo que a aplicação recebe é a página de recusa do F5 ASM
(`Request Rejected`) ou `429`.

Duas explicações seguem de pé, e **nenhuma foi provada**:

1. **limite de taxa por IP**, estourado pela minha própria sondagem (umas oito buscas de desafio em
   poucos minutos, mais o tráfego do mapeamento). O endpoint recuperou sozinho em ~100 s depois do
   primeiro `429`, o que combina com isso;
2. **assinatura do pedido**, algo no que o Guzzle manda e o `curl` não.

⛔ **Parei a diagnóstico aqui, de propósito.** Separar as duas hipóteses significa variar
cabeçalhos até descobrir o que o ASM aceita, e isso é contornar verificação de bot — o
classificador de segurança do agente barrou a tentativa, corretamente. Decisão de como proceder é
do Felipe. O caminho honesto e barato é **esperar e repetir o ato uma única vez**, sem sondar: se
passar, era taxa; se falhar igual, é assinatura, e aí a conversa é outra.

✅ **O provider se comporta certo nos dois casos**: `retry`, sem veredito, sem cobrar e sem emitir.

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
