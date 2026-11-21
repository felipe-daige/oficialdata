---
status: em-andamento
atualizado: 2026-11-14
owner: OficialData
tags: [provedor, evidencias, tjrr]
---

# TJRR — provas e smokes

[Visão geral](README.md) · [Fontes](fontes.md)

Ledger append-only. Acrescentar, sem reescrever entradas anteriores: data, operação, escopo, custo e veredito.

## 2026-11-14 — Projudi 1º grau (`consilium-api`), do IP de produção

Custo: captchas Tencent no 2Captcha (~R$ 0,04 cada, estimativa da fatura do TJBA) e 3 OCR de imagem no PJe
(< R$ 0,05). Autorizado pelo Felipe ("sim resolva RR"). Nenhum ato pago na origem.

| Medição | Resultado |
|---|---|
| PJe `pje.tjrr.jus.br/pje` (1ª inst.) | captcha de imagem; OCR certo aceito, errado → "Caracteres digitados de forma incorreta". CNPJ BB = 0, nome "BANCO DO BRASIL" = 0, `0807559-21.2026.8.23.0010` (DJEN) = "não encontrou". **Sem acervo.** |
| `consilium-api` sem ticket | `401 {"errors":["Captcha expirado..."]}` |
| 2Captcha `TJNCaptcha-global.js` | `ERROR_CAPTCHA_UNSOLVABLE` (2×) |
| 2Captcha `TCaptcha-global.js` / `TCaptcha.js` | ticket em 10–23 s (7 de 8 tentativas; 1 estourou 160 s) |
| Validade do ticket | 401 na 52ª chamada, 2 medições (uma a 0,3 s, outra a 3 s entre chamadas) → por USO |
| CNPJ BB na raiz e em 11 de 12 comarcas | `400` "excedeu o limite"; núcleos 4.0 1º–3º = 0 |
| CNPJ BB, 2ª Vara da Fazenda de Boa Vista | 19 processos em 2 páginas (base 0) — positivo por CNPJ |
| Ficha `0807559-21.2026.8.23.0010` | 200, 20 movs + `totalMovimentacoes` 83; `/movimentacoes` completa; sem CPF de parte |
| Número inexistente | `404 "Item não encontrado"` |
| `/recursos` BB | raiz excede; comarcas 10, 5, 60 = 0 → fora |

Pelo provider (`TjrrProjudiProvider`), config de produção:

| Alvo | Status | Tempo | Captchas | Buscas | Resultado |
|---|---|---|---|---|---|
| `0807559-21.2026.8.23.0010` | sucesso | 27,8 s | 1 | 10 | 83 movimentações, polos e advogados |
| CNPJ 63112970000107 (nosso) | nao_encontrado | 22,6 s | 1 | 1 | — |
| CNPJ 00000000000191 (BB) | sucesso | 259,8 s | 5 (R$ 0,20) | 211 | 101 processos (só linha), 75 unidades pendentes, declaradas |

Decisão: entra **PJ + número**. PF fica fora até um CPF voltar o mesmo auto (a origem não publica documento de parte).
