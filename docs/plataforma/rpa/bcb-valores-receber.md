---
status: concluido
atualizado: 2026-09-30
owner: OficialData
tags: [bcb, svr, valores-a-receber, recon, http-direto, captcha-imagem, caminho-proprio]
---

# BCB — Valores a Receber (caminho próprio de `bcb_valores_receber`)

> **Não é RPA, e não exige gov.br.** Hoje a fonte sai 100% pela revenda (`bcb/valores-receber`,
> R$ 0,15 medido). Fase 0 feita em 2026-09-30, **R$ 0,00**.

## A dúvida do login, respondida

O SVR tem duas metades. A área **logada** (saldo, instituição, resgate) exige gov.br prata/ouro
**do próprio titular** — e isso o texto do front confirma. A **consulta pública** não: responde a
qualquer CPF/CNPJ com data de nascimento/abertura, e só diz **se existe** valor. É exatamente o que
a revenda entrega hoje (`possui_valores_receber`), então o caminho próprio não perde nada.

## Contrato (do bundle `valoresareceber.bcb.gov.br/publico/503.*.js`)

| Pedido | Resposta |
|---|---|
| `GET /publico/rest/captcha` | `{"imagemBase64": "<PNG 150×75>", "hash": "<32 hex>"}` |
| `GET /publico/rest/captcha/audio/{hash}` | `{"audioBase64": "<wav>"}` (a mesma resposta em áudio) |
| `GET /publico/rest/valoresAReceber/{cpfCnpj}/{dataISO}/{encodeURIComponent(hash)}/{resposta}` | `{"temValorAReceber": bool}` |

- `dataISO` = nascimento (PF) ou abertura (PJ), `YYYY-MM-DD` — o mesmo `params()` da fonte atual.
- **`412` = captcha errado** (medido com resposta `ZZZZZ`; o front recarrega o captcha nesse código).
- Captcha **próprio de imagem**, 5 caracteres alfanuméricos com maiúsculas e minúsculas, distorção
  leve. `CapSolver::resolverImagem` já existe (CNDT, JUCESP, e-proc) — medir acerto com e sem
  `case: true` antes de fixar. Custo nosso ~US$ 0,001 por tentativa.
- Sem hCaptcha, sem Turnstile, sem sessão. Borda Azure Front Door (`x-azure-ref`).

### Medido na construção (2026-09-30)

- 🔴 **OCR: CapSolver 0/6, 2Captcha 3/4** (~5,6 s por desafio). O 2Captcha respondeu tudo em
  minúsculas e a origem aceitou — o captcha não diferencia caixa na prática.
- 🔴 **Data errada responde `false`**, igual a "sem valores": Petrobras (`33000167000101`) com a
  abertura certa (`1966-09-28`) → `true`; com `1966-09-29` → `false`. A origem não distingue os
  dois casos. A mensagem do negativo diz "para o documento e a data informados", nunca "o titular
  não tem valores".
- **Documento só com dígitos**: com a máscara (`33.000.167/0001-01`) as barras viram segmentos do
  path e a origem responde `404`.
- Sem cookie e sem sessão: o `hash` amarra o captcha à consulta.
- Gasto da medição, custo nosso: 6 desafios no CapSolver + 11 no 2Captcha, menos de R$ 0,15 no
  total. Nenhuma chamada à InfoSimples.

## Como está construído

- `BcbSvrProvider` (`bcb_svr`); troca por `CONSULTAS_BCB_VALORES_RECEBER_PROVIDER=bcb_svr` (default
  `infosimples`). Chave e preço da fonte não mudam. **Sem fallback pago.** Gate do caminho próprio:
  liberada ao público + `services.twocaptcha.key`.
- Envelope no formato da revenda: `true` = `200` com `possui_valores_receber`; `false` = `code 612`,
  que a fonte já lê como Negativa.
- `412` → novo desafio, até `consultas.providers.bcb_svr.tentativas_captcha` (3); esgotou → `retry`,
  sem cobrar o cliente. `price` = desafios × `custo_captcha` (R$ 0,01), também no `retry`.
- Comprovante: a fonte já era `FonteComprovanteFicha` + `FonteSemComprovanteDaOrigem`; no caminho
  próprio o nosso sai nos dois desfechos.
- Ao vivo pelo `app-test`: Petrobras Positiva em 5,7 s (R$ 0,01); CNPJ sem vínculo Negativa.
- Testes: `tests/Unit/Advocacia/BcbSvrProviderTest.php`.

## No ar — 2026-09-30

`CONSULTAS_BCB_VALORES_RECEBER_PROVIDER=bcb_svr` em produção. **Lote #814** (user 1, junto de SPU e
INPI): Bradesco e BB Positiva, F. D. D. Negativa; `provedor_custos` com 3 linhas `bcb_svr` de
R$ 0,01 (o OCR), nenhuma da InfoSimples; comprovante nosso arquivado nos três.

## Falta

- Termos de uso do SVR não lidos.
- Fila (`svr-token-posicao-fila` no `main.*.js`) parece ser da área logada; não apareceu na consulta
  pública, mas não foi medida em horário de pico.
