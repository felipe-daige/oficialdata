---
status: pendente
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

## Decisões para a construção

- **Provider HTTP no Laravel**, troca por `CONSULTAS_BCB_VALORES_RECEBER_PROVIDER`, saída imitando o
  `data[0]` da revenda (`possui_valores_receber`, `mensagem`). `temValorAReceber = false` vira o
  `612` que o `normalizar()` já trata como Negativa.
- `price` = custo do OCR (o que o `RegistroCustoProvedor` já faz para a CNDT), nunca o preço de venda.
- `412` → novo captcha e retenta dentro do provider (teto pequeno); esgotou → `retry`, nunca veredito.
- **Comprovante:** a origem não emite documento em nenhum dos dois desfechos. A fonte já é
  `FonteComprovanteFicha` + `FonteSemComprovanteDaOrigem`, então o comprovante nosso passa a sair
  também no negativo (hoje o negativo usa o recibo da revenda).

## Em aberto

- Termos de uso do SVR não lidos.
- Formato do `{cpfCnpj}` para PJ (só dígitos? o front usa máscara com `dropSpecialCharacters: false`)
  — ler o trecho antes da 1ª consulta real.
- Fila (`svr-token-posicao-fila` no `main.*.js`) parece ser da área logada; confirmar que não entra
  na consulta pública em horário de pico.
