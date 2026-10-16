---
status: pendente
atualizado: 2026-10-16
owner: Felipe
tags: [provedores, asaas, pagamentos, recarga, cartao]
---

# Recarga automática no Asaas — ponto de retomada

> Contrato do Asaas: [`README.md`](README.md). Estado da recarga hoje (MP) e histórico:
> [`../../produtos/payments.md`](../../produtos/payments.md) (log de 2026-10-16).

## Por que

A recarga automática por saldo roda no Mercado Pago (cartão no vault MP, cobrança sem CVV) e **não
funciona**: a 1ª cobrança real (dono, R$ 2, pagamento #15, 2026-10-16) voltou
`security_code_id can't be null` — a conta MP não cobra cartão salvo sem o código de segurança. O dono
quer tudo num gateway só (Asaas). José (user 628, 1º assinante) pediu a recarga no cartão e já tem
cartão salvo no MP (Mastercard 9686, limite R$ 199, recarga R$ 200); a dele vai falhar igual quando o
saldo cair abaixo do limite (agora pausa + e-mail, commit `3e39aba1`).

## O que o Asaas exige (resposta do atendimento, 2026-10-16)

1. Integrar a tokenização pela API.
2. Testar no **sandbox** (lá a tokenização já está liberada).
3. Cadastro da conta aprovado e documentação em dia — **conferir no painel** (dono).
4. Pedir a liberação para produção (WhatsApp do gerente 0800 009 0037, ou contato@asaas.com.br).

Endpoint: `POST /v3/creditCard/tokenizeCreditCard` (devolve `creditCardToken`, vinculado ao customer).
O token "substitui `creditCard` + `creditCardHolderInfo` nas operações que suportam tokenização".

## Desenho proposto (sem tocar em número de cartão)

Mandar o número do cartão para `tokenizeCreditCard` faria o nosso servidor manusear PAN/CVV (escopo
PCI). Em vez disso:

1. **Ativar** = o cliente paga a 1ª recarga com cartão na página do Asaas (`invoiceUrl`, mesmo fluxo do
   `CriarDepositoAsaas`). O webhook `PAYMENT_CONFIRMED/RECEIVED` traz o pagamento; ler o
   `creditCardToken` dele (o README já mediu isso para assinatura: "guarda o `creditCardToken`").
   **Primeira coisa a provar no sandbox:** o pagamento avulso por cartão na fatura também devolve o
   token? Se não devolver, reabrir o desenho (alternativa: assinatura `UNDEFINED`, ou tokenizar com
   formulário próprio e aceitar o escopo PCI — decisão do dono).
2. **Recarregar** = `AutoTopUpTrigger` → job → `POST /v3/payments` com `billingType: CREDIT_CARD`,
   `customer`, `value`, `creditCardToken`, `externalReference` do pagamento local. O saldo entra pelo
   webhook que já credita depósito (`ProcessarDepositoAsaas`), idempotente.
3. **Recusa** = mesma semântica do MP: pausa (`inadimplente`), solta `cobranca_em_andamento`, avisa.
4. **Tela** = a de hoje não muda para o cliente (estado, regra editável, cartão registrado, Trocar,
   Desligar). Trocar cartão = nova 1ª recarga pela fatura. Desligar = apagar o token (ver se o Asaas tem
   endpoint para isso; senão só esquecer o token do nosso lado).
5. **Gateway por chave**: seguir `comercial_parametros.gateway_recebimento` como o depósito faz. Cliente
   com cartão no MP recadastra no Asaas (não há migração de cartão entre gateways).

## Onde mexer

- `app/Services/Asaas/AsaasClient.php` — cobrança com token (o `criarCobranca` já existe).
- `app/Actions/Asaas/` — ativação (fatura + leitura do token) e cobrança da recarga; espelhar
  `CriarDepositoAsaas` / `ProcessarDepositoAsaas`.
- `recarga_automaticas` — colunas do Asaas (`asaas_customer_id`, `asaas_card_token`), editando a
  migration `2026_02_25_000002_create_credit_transactions_table.php` + ALTER manual em prod + `schema.md`.
- `app/Jobs/ProcessarAutoTopUpJob.php` / `app/Actions/MercadoPago/CobrarAutoTopUp.php` — escolher o
  gateway pela linha da recarga.
- Regra de valores: `RegraRecargaSaldo` (única; admin livre). Gatilho: `AutoTopUpTrigger`
  (`aposDeducao` e `aposConfigurar`).
- Testes: `tests/Feature/MercadoPago/CartaoRecargaAutomaticaTest.php` (padrão) e
  `pest -c tests/phpunit-asaas.xml` (banco próprio). `Http::preventStrayRequests()` obrigatório.

## Cuidados

- Nunca cobrar cartão de cliente fora da regra que ele configurou.
- Job novo/alterado → `queue:restart` e conferir PID novo dos 3 workers.
- Rota nova → `route:cache` no app-1 ANTES de a view citar a rota (senão `/app/saldo` dá 500).
- Working tree é produção e tem outras sessões: commit só dos próprios hunks (índice temporário).

## Pendente

- [ ] Provar no sandbox que o cartão pago na fatura avulsa devolve `creditCardToken`.
- [ ] Implementar ativação, cobrança e recusa no Asaas; testes.
- [ ] Dono: cadastro aprovado/documentos no painel; pedir a liberação em produção.
- [ ] Prova paga real (cartão do dono, valor mínimo) antes de liberar para o José.
- [ ] Decidir o que fazer com a recarga MP do José até lá (pausar sem apagar, ou deixar).
