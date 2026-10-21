---
status: em-andamento
atualizado: 2026-10-21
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
| 2026-10-16 | sandbox | cobrança avulsa `UNDEFINED` R$ 10 + `payWithCreditCard` (cartão de teste 5162…8829, holder com CEP/número/telefone) | `CONFIRMED`; o `GET /v3/payments/{id}` devolve `creditCard {creditCardNumber: "8829", creditCardBrand: "MASTERCARD", creditCardToken}` — **avulsa também guarda o token** | R$ 0 |
| 2026-10-16 | sandbox | `POST /v3/payments` `CREDIT_CARD` só com `customer` + `creditCardToken` (sem CVV, sem `creditCardHolderInfo`, sem `remoteIp`) | **`CONFIRMED` na própria resposta, ~1,4 s** — é a cobrança da recarga automática | R$ 0 |
| 2026-10-16 | sandbox | mesmo token em OUTRO customer · token inexistente | os dois `400` `invalid_creditCard` "CreditCardToken … não encontrado." — o token é preso ao customer; é também o formato da recusa | R$ 0 |
| 2026-10-16 | sandbox | pagar a fatura (`invoiceUrl`) com cartão de teste por robô: Chrome headless, Chrome honesto + Xvfb, customer com e sem endereço, egresso do servidor e ISP | `creditCard/pay` → `{"success":false,"text":"Ocorreu um erro desconhecido…","recaptchaV2Enabled":true}`: o reCAPTCHA Enterprise v3 dá nota baixa e o servidor passa a exigir o checkbox v2, que nem aparece. **Pela fatura não dá para provar por robô** sem solver pago; fica para a prova paga real | R$ 0 |
| 2026-10-20 | produção | `POST /v3/creditCard/tokenizeCreditCard` vazio · só com `customer` (sem cartão) | `400 invalid_customer` · `400 invalid_creditCard` pedindo portador/número/validade/CVV — passa da permissão e cai na validação: **tokenização liberada em produção** (gerente, 20/10). `gateway_recarga = asaas` gravado em seguida | R$ 0 |
| 2026-10-21 | sandbox | assinatura `BOLETO` → `PUT /v3/subscriptions/{id}/creditCard` só com `creditCardToken` + `remoteIp` | `400 invalid_object` "Esta assinatura não é do tipo cartão de crédito." — antes é preciso `PUT /v3/subscriptions/{id}` `{billingType: CREDIT_CARD}` (200); aí o `/creditCard` só com token responde 200 e a assinatura mostra o cartão. A cobrança já gerada **continua `BOLETO`** | R$ 0 |
| 2026-10-21 | sandbox | `POST /v3/payments/{id}/payWithCreditCard` só com `creditCardToken` na mensalidade em aberto (boleto) da assinatura | `CONFIRMED` na hora, `billingType` vira `CREDIT_CARD` — é o "cobrar agora a mensalidade em aberto" do cartão salvo, sem cancelar nada | R$ 0 |
| 2026-10-21 | sandbox | `POST /v3/subscriptions` `CREDIT_CARD` + `creditCardToken` + `remoteIp`, `nextDueDate` = hoje | 1ª cobrança `CONFIRMED` na criação; próxima no mês seguinte — assinatura nova pelo cartão salvo cobra na hora | R$ 0 |
