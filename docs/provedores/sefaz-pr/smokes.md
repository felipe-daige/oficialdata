---
status: pendente
atualizado: 2026-10-31
owner: OficialData
tags: [provedor, evidencias, sefaz-pr]
---

# SEFA-PR — provas e smokes

[Visão geral](README.md) · [Contrato da CND estadual](certidao-debitos.md)

Ledger **append-only**: uma linha por ato na origem, com data, alvo, desfecho, custo e onde está a
evidência. Nunca reescrever entrada anterior; nunca guardar segredo ou sessão aqui.

## Nenhuma certidão emitida até 2026-10-31

🔴 **A certidão do PR NUNCA foi pedida por nós, e nenhum POST foi dado.** Não há desfecho medido,
PDF arquivado, tempo real nem taxa de aceitação do token.

Quando acontecer, registrar aqui: data, alvo, tipo de documento, desfecho, número da certidão, se o
token passou de primeira, quantas voltas de espera, gasto do solver, tempo e o caminho do PDF em
`assets-privados/`.

## Medições sem custo — 2026-10-31 (R$ 0, sem emissão)

Tudo por GET público, com identificação honesta (`OficialData/1.0`).

| O que foi medido | Resultado |
|---|---|
| `GET /cdwportal/certidao/automatica` | `200`, **455 bytes** — shell SPA, o formulário vem por JS |
| `GET /cdwportal/assets/index.js` | `200`, 19.007 bytes — mapa de chunks do Vite |
| `GET /cdwportal/project/v1/version` | `200` `{"ack":true,"cdwportal":"1.0.24","cdwapi":"1.0.18"}` — confirma a base e o envelope |
| reCAPTCHA | `VueReCaptcha` com `useEnterprise: true`, sitekey `6Lefsvgr…SR_8`, ação `CDWPORTAL_automatica` |
| Base da API | `/cdwportal`, `Content-Type: application/json`, timeout 60 s do próprio front |
| Operações | no [contrato](certidao-debitos.md) |

⚠️ **O solver não foi exercitado nem uma vez.** A faixa de ~R$ 0,02/token vem dos nossos próprios
custos de reCAPTCHA em produção (`custo_recaptcha`, e R$ 0,04 no TJBA); a **taxa de aceitação** do
token pela SEFA-PR é desconhecida até o primeiro ato — e, pela lição do Projudi do TJPR, depende da
reputação do nó residencial sorteado.
