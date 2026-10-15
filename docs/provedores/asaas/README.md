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
  status `ativa` não expira sozinho, e a inadimplência é conferida no painel e cancelada à mão.
  Tarifa medida: R$ 0,99 por boleto (R$ 297 → R$ 296,01 líquido).

## Endpoints usados (`App\Services\Asaas\AsaasClient`)

| Uso | Chamada | Notas |
|---|---|---|
| Conferir QR antes de pagar | `POST /v3/pix/qrCodes/decode` `{payload}` | devolve `value`, `totalValue`, `canBePaidWithDifferentValue`, `receiver{name,cpfCnpj,ispbName}` |
| Pagar QR | `POST /v3/pix/qrCodes/pay` `{qrCode:{payload}, value, description}` | resposta **não** é confirmação; status inicial `AWAITING_CRITICAL_ACTION_AUTHORIZATION` sem mecanismo de segurança |
| Status | `GET /v3/pix/transactions/{id}` | `DONE`, `REFUSED`, `CANCELLED`, `AWAITING_…` |
| Cancelar pendente | `POST /v3/pix/transactions/{id}/cancel` | devolve o valor reservado |
| Saldo | `GET /v3/finance/balance` | |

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
