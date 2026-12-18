---
status: em-andamento
atualizado: 2026-12-18
owner: Felipe
tags: [provedor, appconsultaai, smoke, ledger]
---

# Smokes pagos — AppConsultaAi

Ledger **append-only** do que já foi provado com dinheiro. Linha nova ao fim, nunca reescrever linha antiga. Sem CPF, placa ou dado de alvo; JSON cru vai para `assets-privados/smokes/appconsultaai-<consulta>-<data>/`.

| Data | Slug | Alvo | Custo | Fato observado |
|---|---|---|---|---|
| - | - | - | - | Nenhum smoke pago executado até 2026-11-16. Só fixtures de sandbox gratuito (`X-Sandbox: true`); 5 veiculares e 2 caminhos do Serasa seguem com mapper não verificado (fixtures vazias). |

## 2026-12-18 — Base Nacional

`veicular/consulta-veicular` via Laravel, preço de catálogo R$ 1,70. Primeiro HTTP 402 por saldo insuficiente. Após recarga, duas tentativas com HTTP 502 por indisponibilidade temporária, sem dados nem `cost_cents`. Cobrança não confirmada.
