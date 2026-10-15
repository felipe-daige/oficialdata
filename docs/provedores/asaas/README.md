---
status: em-andamento
atualizado: 2026-10-15
owner: OficialData
tags: [provedores, asaas, pagamentos, pix]
---

# Asaas — contrato

Gateway ÚNICO para receber e pagar (decisão do dono, 2026-09-24; comparação em
[`../../produtos/payments.md`](../../produtos/payments.md)). Primeiro uso: **pagar a guia estadual
(DUA-ES / DAE-MG) das juntas pelo QR Pix** — o que o Mercado Pago não faz. Recebimento (recarga,
avulso, assinatura) migra depois.

## Auth e ambientes

| | Sandbox | Produção |
|---|---|---|
| Base | `https://api-sandbox.asaas.com` | `https://api.asaas.com` |
| Chave | `$aact_hmlg_…` → `ASAAS_API_KEY_SANDBOX` | `$aact_…` → `ASAAS_API_KEY` |
| Escolha | `ASAAS_AMBIENTE=sandbox` (padrão) | `ASAAS_AMBIENTE=producao` |

Header `access_token: <chave>` + `User-Agent`. Chave de um ambiente dá `401 invalid_access_token` no
outro. ⚠️ O UUID do painel é o **walletId**, não a chave (confundido em 2026-09-25). A chave começa
com `$` — no `.env`, entre aspas simples.

## Estado (2026-09-25)

- Sandbox: provado ponta a ponta (ver `smokes.md`).
- Produção: chave `ASAAS_API_KEY` com permissão de saque via API, whitelist e webhook de validação
  cadastrados, token próprio (`ASAAS_TOKEN_VALIDACAO`; o do sandbox é `ASAAS_TOKEN_VALIDACAO_SANDBOX`).
  `myAccount/status`: comercial, documentos e geral `APPROVED`; **conta bancária `PENDING`**.
- **`ASAAS_AMBIENTE=sandbox` até o 1º pedido real de certidão** — virar para `producao` é o passo que
  põe dinheiro real em jogo.
- ⚠️ `.env` editado por humano num editor aberto antes de um append apaga o append (2026-09-25: as
  linhas do sandbox sumiram e foram restauradas do config em cache).
- **Recebimento em produção começou em 2026-10-15, MANUAL:** primeira assinatura mensal por boleto
  (`POST /v3/customers` + `POST /v3/subscriptions`, `billingType: BOLETO`, `cycle: MONTHLY`),
  criada pela chave de produção direto, sem passar pelo `ASAAS_AMBIENTE` (que segue `sandbox`
  para os pagamentos de guia). Motivo: cliente de API que não paga com cartão, e o `preapproval` do
  Mercado Pago só aceita cartão. **Não há webhook de recebimento:** o plano é concedido pelo admin
  (`AdminAcaoService::atualizarAssinatura`, sem `mp_preapproval_id`), plano não personalizado com
  status `ativa` não expira sozinho, e a inadimplência é conferida no painel e cancelada à mão —
  até o vínculo listado em § Recebimento › Pendente para ligar.
  Tarifa medida: R$ 0,99 por boleto (R$ 297 → R$ 296,01 líquido).

## Recebimento — assinatura (2026-10-15, código no ar, checkout DESLIGADO)

Fase 1 da migração do Mercado Pago (decisão do dono, 2026-10-15): assinatura pelo Asaas, com o
cliente escolhendo boleto, Pix ou cartão. Depósito avulso é a fase 2; desligar o checkout do MP, a 3.

- **Ambiente próprio:** `services.asaas.recebimento_ambiente` (`ASAAS_RECEBIMENTO_AMBIENTE`, padrão
  `producao`) via `AsaasClient::recebimento()`. O `ambiente` das guias segue `sandbox`.
- **Chave do checkout:** `services.asaas.assinatura` (`ASAAS_ASSINATURA`, padrão `false`). Ligada,
  `/app/planos` troca o Brick do cartão pela fatura do Asaas e some o teto de R$ 4.000 (anual do
  Comercial passa a ser self-service).
- **Checkout** (`CriarAssinaturaAsaas`): cliente achado por `cpfCnpj` ou criado; assinatura
  `billingType: UNDEFINED`, `nextDueDate` = hoje (SP) + 3 dias, `cycle` `MONTHLY`/`YEARLY`, valor do
  catálogo, `externalReference` = `user:{id}|plano:{codigo}|ciclo:{ciclo}`. Devolve o `invoiceUrl`
  da 1ª cobrança; a tela mostra o link (aba nova). CPF/CNPJ que falta é pedido no modal e gravado
  no usuário. 🔴 **Nada muda na conta no checkout** — boleto de 3 dias não tira o plano atual.
- **Webhook** `POST /api/asaas/webhook` (`AsaasWebhookController`): token no header
  `asaas-access-token` = `TokenWebhook::valor()` (`ASAAS_WEBHOOK_TOKEN`, ou derivado da `app.key` —
  existe sem `config:cache`). Toda cobrança é RELIDA na API (`ProcessarCobrancaAsaas`):
  assinatura desconhecida + paga = 1ª cobrança → lê o pedido no `externalReference`, confere valor ×
  catálogo, assina/troca (proration igual ao MP) e concede o 1º mês como `purchase`; vinculada + paga
  = renovação (`renova_em` = vencimento + ciclo); `OVERDUE` = inadimplente; 1ª cobrança vencida de
  checkout nosso = remove a assinatura lá. `SUBSCRIPTION_DELETED`/`INACTIVATED` = cancelada.
- **Cadastro do webhook:** `php artisan asaas:webhook-recebimento [--aplicar] [--email=]` (eventos
  validados no sandbox). **Conciliação:** `asaas:conciliar-assinaturas [--assinatura=] [--sem-aviso]`,
  agendada 03:15 — rede de segurança de webhook perdido.
- **Cancelar pela tela:** `DELETE /v3/subscriptions/{id}` (o Asaas apaga as pendentes) + `cancelada`.

### Medido no sandbox (2026-10-15)

- Pagar a 1ª cobrança de assinatura `UNDEFINED` no cartão **troca a assinatura para `CREDIT_CARD` e
  guarda o `creditCardToken`**: as mensalidades seguintes saem sozinhas no cartão. Pix/boleto geram
  fatura a cada ciclo.
- `callback.successUrl` exige site cadastrado na conta ("Não há nenhum domínio configurado…", 400).
  Por isso o checkout NÃO manda callback: o cliente volta pela aba que ficou aberta.
- A cobrança herda o `externalReference` da assinatura. Listagem: `GET /v3/subscriptions/{id}/payments`.
- Assinatura removida: `deleted: true`, `status: INACTIVE`; cobrança já paga continua `CONFIRMED`.
- UNDEFINED R$ 49 → `netValue` R$ 47,54 (estimativa no cartão com a promoção).

### Pendente para ligar

- [ ] Vincular a assinatura do José (`account_subscriptions` 32 ← `sub_bioyb43j7gfj8x6q`) e rodar a
  conciliação com `--sem-aviso` (a cobrança de outubro, Pix R$ 297, foi `RECEIVED`).
- [ ] `asaas:webhook-recebimento --aplicar` em produção (nenhum webhook cadastrado em 2026-10-15).
- [ ] `ASAAS_ASSINATURA=true` + `config:cache` (app/worker/scheduler) + `queue:restart`.
- [ ] Revisão visual do modal (claro/escuro, desktop/celular) — ainda não feita: com a chave desligada a tela não muda.
- [ ] Prova paga ponta a ponta com OK do dono (menor plano, cancelar depois).

## Endpoints usados (`App\Services\Asaas\AsaasClient`)

| Uso | Chamada | Notas |
|---|---|---|
| Conferir QR antes de pagar | `POST /v3/pix/qrCodes/decode` `{payload}` | devolve `value`, `totalValue`, `canBePaidWithDifferentValue`, `receiver{name,cpfCnpj,ispbName}` |
| Pagar QR | `POST /v3/pix/qrCodes/pay` `{qrCode:{payload}, value, description}` | resposta **não** é confirmação; status inicial `AWAITING_CRITICAL_ACTION_AUTHORIZATION` sem mecanismo de segurança |
| Status | `GET /v3/pix/transactions/{id}` | `DONE`, `REFUSED`, `CANCELLED`, `AWAITING_…` |
| Cancelar pendente | `POST /v3/pix/transactions/{id}/cancel` | devolve o valor reservado |
| Saldo | `GET /v3/finance/balance` | |
| Cliente | `GET /v3/customers?cpfCnpj=` · `POST /v3/customers` | `cpfCnpj` obrigatório para cobrar |
| Assinatura | `POST /v3/subscriptions` · `GET`/`DELETE /v3/subscriptions/{id}` · `GET …/{id}/payments` | `billingType` aceita `UNDEFINED`, `BOLETO`, `CREDIT_CARD`, `PIX` |
| Cobrança | `GET /v3/payments/{id}` | fonte de verdade do webhook |
| Webhook | `GET`/`POST /v3/webhooks` · `PUT /v3/webhooks/{id}` | `authToken` 32–255; 15 falhas seguidas pausam a fila |

## Segurança de saída (pagamento por API)

🔴 **Por padrão todo saque/pagamento por API vira "evento crítico" e espera aprovação manual.** Para o
robô pagar sozinho, configurar no painel (Integrações → Mecanismos de segurança), nos DOIS ambientes:

1. **Whitelist de IP** `179.199.144.223` (saída do servidor, medido 2026-09-25) — isenta a aprovação
   manual e faz a chave vazada não funcionar de fora.
2. **Webhook de validação de saque** → `https://oficialdata.com.br/api/asaas/validacao-saque`, token no
   header `asaas-access-token` = `ASAAS_TOKEN_VALIDACAO`. `AsaasValidacaoSaqueController` **recusa por
   padrão** e só aprova `PIX_QR_CODE` que o `PagadorGuiaPix` autorizou (cache 1 h, mesmo valor).
   Asaas chama ~5 s após criar; 3 falhas = operação cancelada.
   ✅ Provado no sandbox (2026-09-25): guia autorizada → `DONE` em ~25 s; QR pago fora do serviço →
   `REFUSED`. **Não** marcar "validar também saques via interface" (o webhook recusaria o saque
   manual do dono) nem "estornos Pix" (até o estorno por API existir e o webhook saber aprová-lo).

## Travas do `PagadorGuiaPix` (antes do dinheiro sair)

Valor do QR = esperado ao centavo · recebedor em `ASAAS_RECEBEDORES_GUIA` (padrão: Estado de MG
`18715615000160`; o CNPJ do recebedor da DUA-ES entra no 1º pedido real) · QR de valor livre é
recusado. Qualquer reprovação = `GuiaRecusada`, nenhuma chamada de pagamento.
