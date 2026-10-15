---
status: em-andamento
atualizado: 2026-10-15
owner: OficialData
tags: [provedores, asaas, smokes]
---

# Asaas — ledger de smokes (append-only)

| Data | Ambiente | O quê | Resultado | Custo real |
|---|---|---|---|---|
| 2026-09-25 | sandbox | chave EVP + QR estático R$ 91,56 → `decode` | `STATIC`, valor fixo, recebedor = nossa conta | R$ 0 |
| 2026-09-25 | sandbox | `PagadorGuiaPix::pagar` sem saldo | `400 Saldo insuficiente` (esperado) | R$ 0 |
| 2026-09-25 | sandbox | cobrança Pix R$ 200 confirmada via `/v3/sandbox/payment/{id}/confirm` | saldo R$ 199,01 (tarifa R$ 0,99) | R$ 0 |
| 2026-09-25 | sandbox | `PagadorGuiaPix::pagar` R$ 91,56 | criado, `AWAITING_CRITICAL_ACTION_AUTHORIZATION` (sem whitelist/webhook) → cancelado, saldo restaurado | R$ 0 |
| 2026-09-25 | sandbox | valor esperado ≠ QR | `GuiaRecusada`, nenhuma chamada de pagamento | R$ 0 |
| 2026-09-25 | sandbox | whitelist `179.199.144.223` + webhook de validação configurados; `PagadorGuiaPix::pagar` R$ 91,56 | `AWAITING_REQUEST` → **`DONE`** em ~25 s, aprovado pelo NOSSO webhook (log `Asaas: saque aprovado`), sem aprovação manual | R$ 0 |
| 2026-09-25 | sandbox | QR pago DIRETO na API, fora do `PagadorGuiaPix` (simula chave vazada) | **`REFUSED`** — webhook: "Pagamento não autorizado pelo OficialData" | R$ 0 |
| 2026-10-15 | sandbox | `POST /v3/subscriptions` com `callback.successUrl` | `400` "Não há nenhum domínio configurado em sua conta" — sem site cadastrado, sem callback | R$ 0 |
| 2026-10-15 | sandbox | assinatura `UNDEFINED` R$ 49 mensal, `nextDueDate` +3 d | `ACTIVE`; 1ª cobrança `PENDING` com `invoiceUrl`, `bankSlipUrl` e o `externalReference` da assinatura | R$ 0 |
| 2026-10-15 | sandbox | `payWithCreditCard` na 1ª cobrança (cartão de teste) | cobrança `CONFIRMED`; **assinatura vira `CREDIT_CARD` com `creditCardToken`** (próximas no cartão) | R$ 0 |
| 2026-10-15 | sandbox | `POST /v3/webhooks` desligado com os 10 eventos do recebimento + `SUBSCRIPTION_UPDATED` | aceitos (nomes válidos); webhook removido em seguida | R$ 0 |
| 2026-10-15 | sandbox | `DELETE /v3/subscriptions/{id}` | `deleted: true`, `INACTIVE`; cobrança paga segue `CONFIRMED` | R$ 0 |
| 2026-10-15 | produção | `GET` da assinatura do José (`sub_bioyb43j7gfj8x6q`) e cobranças | `BOLETO` mensal R$ 297, próxima 2026-11-15; outubro pago por **Pix**, `RECEIVED`, líquido R$ 296,01; nenhum webhook cadastrado | R$ 0 |
| 2026-10-15 | sandbox | cobrança avulsa `UNDEFINED` R$ 50 + `GET /pixQrCode` | QR devolvido (`payload` 185 chars, PNG), validade 1 ano; `externalReference` `deposito:…` mantido. `POST /v3/sandbox/payment/{id}/confirm` dá **500** em `UNDEFINED` (só confirma Pix); cobrança removida | R$ 0 |
| 2026-10-15 | produção | `asaas:conciliar-assinaturas --assinatura=sub_bioyb43j7gfj8x6q --sem-aviso` (só `GET`) | cobrança de outubro do José gravada `approved`/`RECEIVED`/Pix, R$ 297, sem saldo nem e-mail | R$ 0 |
| 2026-10-15 | produção | `asaas:webhook-recebimento --aplicar` | webhook `cd71ee0d-…` criado, `enabled`, 10 eventos, `hasAuthToken`; requisição interna com o token → `200 ignorado` | R$ 0 |
| 2026-10-15 | produção | `asaas:oferta-exclusiva 553 parceiro_brasil_salomao --aplicar` | cliente `cus_000207069094` "Brasil Salomão" (CNPJ 44.230.464/0001-60, notificações do Asaas ligadas), assinatura `sub_xlfpfledk71ms5eu` `UNDEFINED` R$ 699 mensal, 1ª cobrança `pay_tul51ooqfnxauoz5` vence 2026-10-22 | R$ 0 (só emitida) |
| 2026-10-15 | produção | 1º depósito real pelo checkout novo (José, conta 86) | Pix R$ 50 `pay_em1oy18d95j6voja` creditado pelo webhook 30 s depois; líquido R$ 49,01 | tarifa R$ 0,99 |
