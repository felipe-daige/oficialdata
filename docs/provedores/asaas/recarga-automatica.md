---
status: em-andamento
atualizado: 2026-10-20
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

## Medido no sandbox (2026-10-16, R$ 0 — linhas em [`smokes.md`](smokes.md))

- Cobrança AVULSA paga no cartão guarda o token: `GET /v3/payments/{id}` devolve
  `creditCard {creditCardNumber, creditCardBrand, creditCardToken}` (provado com `payWithCreditCard`).
- Cobrar com o token: `POST /v3/payments` `CREDIT_CARD` + `customer` + `creditCardToken`, **sem CVV,
  sem `creditCardHolderInfo`, sem `remoteIp`** → `CONFIRMED` na própria resposta (~1,4 s).
- Token de outro customer ou inexistente → `400 invalid_creditCard` "CreditCardToken … não encontrado".
- **Asaas confirmou (suporte de integrações, 2026-10-16):** "com a tokenização habilitada, o sistema
  retorna o `creditCardToken` nessa consulta" — a cobrança paga pela fatura, no `GET /v3/payments/{id}`.
  Os Termos v1.2 (16/10) cobrem a recarga (item 7), o cancelamento e o reembolso — é o "contrato" que o
  Asaas pediu. Pedido de habilitação em análise (prazo de até 4 dias úteis depois das respostas: motivo, modelo de
  negócio, nota/contrato, site).
- 🔴 **Não provado por nós: pagar pela PÁGINA da fatura devolve o token.** Por robô a página não paga: o
  reCAPTCHA Enterprise dá nota baixa, o servidor responde `recaptchaV2Enabled: true` + "erro
  desconhecido", e o checkbox v2 nem aparece (headless, Chrome honesto + Xvfb, IP do servidor e ISP).
  Fecha na prova paga real (abaixo). Se lá o token não vier, a ativação falha **fechada**: o saldo
  entra, a recarga não liga e a tela diz por quê (`recarga.ativada = false`).
- Em produção a tokenização depende de liberação do gerente — inclusive, provavelmente, o token
  devolvido na cobrança. Sem ela a ativação falha fechada do mesmo jeito.

## Implementado (2026-10-16) — LIGADO em 2026-10-20

> 2026-10-20: o Asaas liberou a tokenização em produção (sondado sem custo, ver `smokes.md`) e, no
> mesmo dia, o Mercado Pago saiu do código: não há mais chave `gateway_recarga` — toda recarga é do
> Asaas. Linha legada `gateway = mercadopago` nunca cobra (job e gatilho filtram `gateway = asaas`).
> José (user 628) ativou e pagou a 1ª recarga (R$ 200, Mastercard 9686, limite R$ 100) às 21:22.

Regra, edição e desligar: `App\Actions\Recarga\{RegraRecargaSaldo,EditarRecargaSaldo,CancelarRecarga}`;
cooldown, teto diário e teto de valor em `config/recarga.php`.

- **Ativar** (`POST /app/recarga-automatica/saldo`, sem `token`; `documento` se faltar CPF/CNPJ) →
  `AtivarRecargaAsaas`: valida em `RegraRecargaSaldo`, cria o depósito `tipo = recarga_ativacao`
  com a regra em `payload.recarga` e a cobrança `CREDIT_CARD` (`externalReference` `deposito:{id}`),
  devolve `invoice_url` + `status_url`. **Nada muda na recarga até pagar** (fatura abandonada não
  desliga a do MP).
- **Webhook/conciliação** → `ProcessarDepositoAsaas` credita como depósito e chama
  `AplicarRecargaAsaas`: com `CREDIT_CARD` + token, `updateOrCreate` da recarga (`gateway = asaas`,
  token, customer, bandeira/final; validade o Asaas não dá) e, depois do commit, apaga o cartão do
  vault do MP (e cancela preapproval antigo). Sem token: só o saldo, `payload.recarga_ativada = false`.
- **Cobrar** → `ProcessarAutoTopUpJob` escolhe pelo `gateway` da linha → `CobrarAutoTopUpAsaas`:
  `POST /v3/payments` com o token; a resposta já é aplicada pelo mesmo `ProcessarDepositoAsaas`
  (o webhook depois não credita de novo). Recusa (`400`) ou falha de rede → linha `rejected` sem id,
  o job pausa (`inadimplente`), solta a trava e avisa. Se a falha foi só de rede e a cobrança passou,
  o webhook acha pelo `externalReference` e credita (e reativa). Em análise (`AWAITING_RISK_ANALYSIS`)
  a trava fica até o webhook; vencida/removida = pausa + e-mail.
- **Mínimo R$ 5,00 no cartão** (Asaas, medido em produção 2026-10-20: `400 invalid_value`), para
  todos, admin inclusive: `RegraRecargaSaldo::MINIMO_CARTAO_ASAAS` na ativação e na edição de linha
  Asaas. Recusa do Asaas ao abrir a fatura vira 422 com a mensagem dele e o depósito fica `rejected`.
- **Trocar cartão** = nova 1ª recarga com a regra atual (cobra o valor da recarga). **Desligar** =
  esquece o token (o Asaas não tem endpoint para apagá-lo).
- **Tela**: aviso "A 1ª recarga é paga agora…", campo de CPF/CNPJ quando falta, link "Abrir a página
  de pagamento" (clicado pelo usuário, sem pop-up) e polling; paga sem crédito, avisa que não ligou.
  Conferida claro/escuro, 1280/390, por render interno com o parâmetro sobreposto no processo.
- Testes: `tests/Feature/Asaas/RecargaAutomaticaAsaasTest.php` e `tests/Feature/Recarga/`
  (`pest -c tests/phpunit-asaas.xml`).

### Prova que falta

A ativação pela página da fatura já foi provada em produção (José, 2026-10-20: token gravado). Falta a
**cobrança pelo token** em produção: o dono ativa com o próprio cartão (mínimo R$ 5), põe o limite
acima do saldo e confere a recarga `CONFIRMED` — antes que o saldo do José cruze R$ 100.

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
5. **Gateway**: só Asaas (a chave de gateway existiu de 16 a 20/10/2026). Cliente que tinha cartão no
   MP recadastra no Asaas (não há migração de cartão entre gateways).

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

- [x] Sandbox: avulsa paga no cartão devolve `creditCardToken`; cobrança pelo token sem CVV
  `CONFIRMED` (pela API — a PÁGINA da fatura não paga por robô, ver § Medido).
- [x] Ativação, cobrança e recusa no Asaas; testes em `tests/Feature/Asaas` e `tests/Feature/Recarga`.
- [x] Prova pela página da fatura: José pagou a 1ª recarga e o token veio (2026-10-20).
- [x] Dono: liberação da tokenização em produção (Asaas, 2026-10-20).
- [ ] Prova paga da cobrança pelo token em produção (cartão do dono, mínimo R$ 5).
- [x] Recarga MP do José desligada (cartão apagado do vault) em 2026-10-20 — dono decidiu "só Asaas".
  Fatura da 1ª recarga Asaas (R$ 200, limite R$ 199, depósito #28, `pay_30bizvlcczw36uql`, vence 21/10)
  enviada a ele no WhatsApp (conversa 42). Pago → a recarga liga sozinha; vencida → gerar outra.
- [x] Mercado Pago removido do código (2026-10-20), mantendo só o webhook/estorno dos 7 pagamentos
  aprovados até ~2027-04-13.
