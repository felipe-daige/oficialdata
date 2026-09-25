---
status: em-andamento
atualizado: 2026-09-25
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
