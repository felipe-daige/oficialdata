---
status: concluido
atualizado: 2026-08-22
owner: OficialData
tags: [rpa, onr, dinheiro, auditoria, reconciliacao]
---

# Auditoria — os R$ 15,24 pagos ao ONR sem serviço entregue

Dois pedidos de 2026-08-19 debitaram emolumento e não entregaram. Auditado em 2026-08-22.

| Caso | Protocolo | Cobrança | Valor | O que o handoff registrou |
|---|---|---|---|---|
| 1 | `PB260800065219` | `7b34472a-9e69-46b4-98c4-8e68f65ffb92` | R$ 7,62 | SIPE `Efetivado`, saldo debitado, **pedido nunca apareceu no PNB** |
| 2 | `PB260800065245` | `e70c1bc9-b494-47cf-bb95-d709a8e018b3` | R$ 7,62 | PATCH devolveu `422 "Falha ao atualizar saldo"` e **o saldo caiu mesmo assim** (99,64 → 92,02); cobrança segue "em aberto" e o pedido "Aguardando pagamento" |

## O que a auditoria estabeleceu

**1. A causa é conhecida e já foi corrigida estruturalmente.** À época, criar e pagar eram UMA
chamada: um erro no pagamento levava junto os ids do pedido que ficara no portal. Hoje são dois
passos (`PesquisaPreviaService::criar` / `pagar`), o pedido é gravado antes de qualquer débito, e o
pior caso vira um pendente que a reconciliação resolve. Não é bug aberto.

**2. Não há registro nosso porque a tabela ainda não existia.** `pesquisa_previa_pedidos` nasceu na
migration `2026_08_19_230000` — às 23h do dia 19. Os dois pagamentos são de ~19h36 do MESMO dia,
antes de existir onde gravar. É literalmente o que o docblock do serviço descreve: *"saíram do saldo
sem nada do nosso lado saber que existiam"*.

**3. Os protocolos nunca aparecem em log `production`** — conferido nos 4 arquivos de log. O que
existe é a suíte de teste reproduzindo o caso com os MESMOS valores de saldo (`[99.64, 92.02]`) e
protocolo sintético `PB2608000X`; não confundir uma coisa com a outra ao investigar.

**4. A numeração corrobora que foram reais.** Os pedidos que deram certo no dia seguinte são
`PB260800065387` e `PB260800065476` — mesma faixa sequencial dos dois problemáticos. Eles
existiram; o que faltou foi onde registrá-los. Ambos foram apagados do banco no wipe de produção de
2026-08-20 (que preservou só a conta real).

## A trilha completa do saldo (destilada dos handoffs F2/F3, apagados em 2026-08-22)

Os quatro pedidos do projeto, em ordem, com o saldo do ONR antes e depois. É o que prova que os dois
`divergente` são reais e onde exatamente o dinheiro parou:

| Protocolo | Estado | Saldo | Observação |
|---|---|---|---|
| `PB260800065219` | `divergente` | 107,26 → 99,64 | `Efetivado`, pedido **não existe no PNB** |
| `PB260800065245` | `divergente` | 99,64 → 92,02 | `422` COM débito feito; segue "Aguardando pagamento" |
| `PB260800065387` | `respondido` | 92,02 → 84,40 | E2E pela API |
| `PB260800065476` | `respondido` | 84,40 → 76,78 | E2E pelo Laravel (lote 340) |

Slug e cobrança do caso 1: `814ebaac-ed73-4ad0-8ad9-709b61604ad1` /
`7b34472a-9e69-46b4-98c4-8e68f65ffb92`.

🔴 **`divergente` sai da varredura de propósito** — é o que impede o `rpa:reconciliar` de repetir
pagamento sozinho. Depois que o ONR responder ao chamado: `rpa:reconciliar --divergentes`.

ℹ️ O estorno dos R$ 27,04 do lote 339 **foi dispensado pelo Felipe** ("não precisa do estorno").
Registrado para não voltar como pendência.

## ✅ ENCERRADO em 2026-08-22 — o que as duas cobranças responderam

O portal voltou no fim da tarde de 22/08 e as duas leituras saíram (R$ 0, nenhuma cobrança tocada).

| Caso | Cobrança no SIPE | Pedido na listagem do PNB | Veredito |
|---|---|---|---|
| 1 · `PB260800065219` | **`Efetivado`**, R$ 7,62, pago em 19/08 19:36:59 | **não aparece** | Pagamos e o **ONR não iniciou** o serviço |
| 2 · `PB260800065245` | **`Pagamento em aberto`**, R$ 7,62, sem `pagoEm` | aparece como **`Aguardando pagamento`** | O `422` mentiu: **saldo caiu** (99,64 → 92,02) e a cobrança segue viva |

Os dois vencem em **2026-08-24 23:59:59**. A listagem do PNB traz 6 pedidos e o `PB260800065219`
não é um deles — é a prova que faltava de que o caso 1 nunca existiu do lado deles.

**Caso 1 — chamado no ONR.** Levar protocolo, `cobranca_uuid` (`7b34472a-9e69-46b4-98c4-8e68f65ffb92`),
slug (`814ebaac-ed73-4ad0-8ad9-709b61604ad1`) e o horário do pagamento. 🔴 Não repetir pagamento:
o dinheiro saiu e a cobrança está `Efetivado` — pagar de novo não recria o pedido, só gasta outro
emolumento.

**Caso 2 — DECIDIDO em 2026-08-22: deixar vencer.** A regra desta camada é dura — *a prova de débito
é a queda de saldo, não o status da origem* — e o saldo caiu. Pagar o pendente entregaria o serviço
(o pedido está vivo até 24/08), mas cobraria **em dobro** se o débito de 19/08 for o mesmo dinheiro.
Felipe optou por não pagar: R$ 7,62 de risco contra R$ 7,62 de serviço, e só o ONR pode dizer qual
dos dois é. Depois de 24/08 23:59 o pendente morre sozinho e nada mais precisa ser feito aqui.

ℹ️ **Os dois chamados no ONR foram DISPENSADOS pelo Felipe** ("não ligo de ter um bug antigo desde
que não aconteça de novo"). Os R$ 15,24 ficam como perda registrada. O que importava — o defeito
não voltar — está coberto: hoje a linha nasce antes do dinheiro (`PesquisaPreviaService::criar` /
`pagar`), o débito sem confirmação vira `divergente` fora da varredura, e desde 2026-08-22 o
disjuntor também abre por `TIMEOUT`. Não reabrir como pendência.

⚠️ `pagamento/sipe` **não é idempotente**: a segunda chamada devolve `400 "Já existe um pagamento
para esta pesquisa"`. É o que torna "tentar de novo para ver" caro.

Comandos usados (leitura pura, repetíveis a qualquer momento):

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan rpa:cobranca 7b34472a-9e69-46b4-98c4-8e68f65ffb92
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan rpa:cobranca e70c1bc9-b494-47cf-bb95-d709a8e018b3
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker --execute='print_r(app(\App\Services\Rpa\RpaClient::class)->listagem());'
```

🔴 `divergente` sai da varredura de propósito — é o que impede o `rpa:reconciliar` de repetir
pagamento sozinho. Depois que o ONR responder ao chamado: `rpa:reconciliar --divergentes`.

## Log

- **2026-08-22** — Auditoria feita. Causa identificada e já corrigida no desenho; ausência de
  registro explicada pela ordem das coisas (pagamento antes da migration). Conferência das
  cobranças **pendente**: o portal do ONR estava fora do ar. Prazo de vencimento do pendente
  estimado em 2026-08-24.
- **2026-08-22 (manhã)** — Nova tentativa de conferência: `ridigital.org.br` e `www.ridigital.org.br`
  seguem em timeout; os demais domínios do ONR estão no ar. `rpa:cobranca` e `rpa:canario` falharam
  com `TIMEOUT` na cunhagem do token. A sessão do container continua viva
  (`rpa:sessao` → `viva: true`), o que **não** ajuda: o jar é de cookies do `ridigital`, e o bearer
  precisa do handoff naquele mesmo domínio. Conferência segue pendente; prazo inalterado.
- **2026-08-22 (tarde)** — Portal voltou e as duas cobranças foram lidas. Caso 1: `Efetivado` e
  pedido **inexistente** na listagem do PNB (6 pedidos, nenhum é ele) — pagamos e o ONR não
  iniciou. Caso 2: cobrança `Pagamento em aberto` com o pedido vivo em `Aguardando pagamento`,
  contra um saldo que caiu — dinheiro fora, cobrança viva. Ambos vencem 24/08 23:59. Restam os dois
  chamados no ONR. O canário rodou em seguida e passou (`seletores 2026-08-19.4`): a forma do
  portal nunca mudou, só a disponibilidade tinha caído.
