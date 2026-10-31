---
status: pendente
atualizado: 2026-10-31
owner: OficialData
tags: [provedor, evidencias, sefaz-ma]
---

# SEFAZ-MA — provas e smokes

[Visão geral](README.md) · [Contrato da CND estadual](certidao-debitos.md)

Ledger **append-only**: uma linha por ato na origem, com data, alvo, desfecho, custo e onde está a
evidência. Nunca reescrever entrada anterior; nunca guardar segredo ou sessão aqui.

## Nenhuma certidão emitida até 2026-10-31

🔴 **A certidão do MA NUNCA foi emitida por nós.** Não houve POST no formulário, logo não há
desfecho medido, PDF arquivado, tempo real nem taxa de acerto do OCR.

Quando acontecer, registrar aqui: data, alvo, tipo de documento, desfecho, número da certidão,
quantas tentativas de captcha foram necessárias, gasto de OCR, tempo e o caminho do PDF em
`assets-privados/`.

## Medições sem custo — 2026-10-31 (R$ 0, sem emissão)

Tudo por GET público, com identificação honesta (`OficialData/1.0`).

| O que foi medido | Resultado |
|---|---|
| TLS antes do remendo | ❌ `unable to get local issuer certificate` — a origem serve **só a folha** |
| TLS com o intermediário do AIA | ✅ `http=200`, `ssl_verify_result=0`, **0,17 s** — verificação estrita |
| `GET …/emissaoCertidaoNegativa.jsf` | `200`, 12.397 bytes — o formulário real |
| Captcha | `<img>` RichFaces `Paint2DResource`, **100×25**, resposta de **4 caracteres** |
| Campos | no [contrato](certidao-debitos.md), com a grafia exata |

⚠️ **O OCR não foi exercitado nem uma vez.** A faixa de ~R$ 0,015/tentativa vem do MS, com o mesmo
operador; a taxa de acerto no captcha do MA é **desconhecida** até o primeiro ato, e 1 ato também
não será uma taxa.
