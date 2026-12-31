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

## 2026-12-18 — Buskar Cadastral

Um POST em `veicular/buskar-cadastral` com `include_pdf=false`. Provider registrou fatal com HTTP 200 sem data. GET pelo mesmo query_id retornou HTTP 200 com status `pending` e depois `failed`, error_code `NO_RECORD`. Sem registro nessa base. cost_cents=490 mesmo na falha, débito líquido não verificado. Não repetir o POST.

## 2026-12-18 — Três bases veiculares por placa

Mesmo alvo, um POST por módulo nesta rodada, sem PDF. `auto-base-nacional` e `auto-base-estadual` retornaram 202 PENDING, `consulta-veicular` retornou 502 com query_id. GET por ID confirmou failed / PROVIDER_UNAVAILABLE nas três. cost_cents de 230, 230 e 170 respectivamente, sem confirmação de débito. Resultado inconclusivo para a placa.
