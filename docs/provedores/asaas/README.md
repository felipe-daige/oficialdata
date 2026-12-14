---
status: em-andamento
atualizado: 2026-12-08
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

## Recebimento — assinatura e depósito (2026-10-15, NO AR)

Migração do Mercado Pago (decisão do dono, 2026-10-15): assinatura e depósito avulso pelo Asaas, com
o cliente escolhendo boleto, Pix ou cartão. **Virado em produção em 2026-10-15**; desde 2026-10-20 o
Asaas é o **único** gateway (o Mercado Pago saiu do código, e com ele a chave
`comercial_parametros.gateway_recebimento`). O webhook do MP fica só para estorno/contestação das
compras antigas, até ~2027-04-13.

- **Ambiente próprio:** `services.asaas.recebimento_ambiente` (`ASAAS_RECEBIMENTO_AMBIENTE`, padrão
  `producao`) via `AsaasClient::recebimento()`. O `ambiente` das guias segue `sandbox`.
- **Sem chave de gateway** (2026-10-20): `/app/planos` abre a fatura do Asaas sem teto de valor
  (anual do Comercial é self-service) e `/app/checkout/custom` usa o depósito abaixo.
- **Depósito avulso** (`CriarDepositoAsaas`, `POST /app/pagamento/asaas`): linha pendente em
  `mercado_pago_payments` (`gateway = asaas`, `tipo = avulso`) gravada ANTES; `dueDate` = amanhã (SP)
  e `externalReference` = `deposito:{id}`. Desde 2026-10-16 o cliente escolhe a forma em `/app/saldo`
  (`forma`): `pix` → cobrança `PIX` com `GET …/pixQrCode` na tela; `cartao` → `CREDIT_CARD`, sem QR,
  e o `invoiceUrl` abre direto no cartão; `boleto` → `BOLETO`, linha digitável
  (`GET …/identificationField`) e PDF (`bankSlipUrl`) na tela. Sem `forma` (checkout legado `/app/checkout/custom`), uma
  cobrança `UNDEFINED`: QR na tela + `invoiceUrl` com boleto/cartão. Mesmo piso do MP. O webhook (`ProcessarDepositoAsaas`)
  credita uma vez (`purchase`); estorno/chargeback tiram o saldo por `EstornoCompra` (o mesmo do MP);
  parcial pela soma dos `refunds` `DONE`. Polling: `GET /app/pagamento/asaas/{id}/status`.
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
  validados no sandbox). Em produção desde 2026-10-15: id `cd71ee0d-7f4b-4f21-9dea-177079124003`,
  `SEQUENTIALLY`, 10 eventos, aviso de fila parada para `contato@oficialdata.com.br`.
  **Conciliação:** `asaas:conciliar-assinaturas [--assinatura=] [--sem-aviso]`, agendada 03:15 —
  assinaturas vinculadas e depósitos pendentes dos últimos 10 dias.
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

### Pendente

- [x] Assinatura do José vinculada (`account_subscriptions` 32 ← `sub_bioyb43j7gfj8x6q`) e outubro
  conciliado sem e-mail (`mercado_pago_payments` 11, Pix R$ 297, `approved`).
- [x] Webhook de produção cadastrado; token conferido por requisição interna (`200 ignorado`).
- [x] Gateway virado para `asaas` (2026-10-15).
- [x] Revisão visual dos dois checkouts (claro/escuro, desktop/celular) por render interno + Chrome
  headless, cliques simulados; sem erro de JS.
- [ ] Prova paga ponta a ponta: um depósito Pix real (pago pelo dono) e a 1ª assinatura nova.
- [x] Recarga automática no Asaas — **ligada em 2026-10-20** (tokenização liberada pelo gerente): a 1ª
  recarga paga no cartão na fatura dá o `creditCardToken`, as seguintes cobram pelo token sem CVV.
  José ativou e pagou R$ 200 no mesmo dia. Ver [`recarga-automatica.md`](recarga-automatica.md).
- [x] Mercado Pago fora do código (2026-10-20): checkout, Brick, vault, preapproval e a chave de gateway;
  os 15 `preapproval_plan` ativos no MP cancelados pela API.
- [x] Cartão salvo único (recarga, assinatura e depósito com o mesmo cartão) + janela "Meios de
  pagamento" em "Meu saldo" — no ar em 2026-10-21 ([`cartao-salvo.md`](cartao-salvo.md)); falta a
  prova paga da cobrança pelo token em produção.
- [x] Oferta exclusiva no Asaas: `php artisan asaas:oferta-exclusiva {user} {oferta} [--dias=7]
  [--aplicar]` abre a assinatura no valor do perfil (`config/ofertas.php`) com `externalReference`
  `user:{id}|oferta:{chave}|ciclo:mensal`; a 1ª fatura paga assina o `personalizado` com as condições
  do perfil, mantém as exceções por fonte e zera o prazo do piloto (`cobranca: asaas`). 1ª =
  Brasil Salomão (conta 553): `sub_xlfpfledk71ms5eu`, fatura `https://www.asaas.com/i/tul51ooqfnxauoz5`,
  R$ 699, vence 2026-10-22. O link antigo do MP (`e448c1…`) segue mapeado em
  `services.mercadopago.ofertas_exclusivas` até um `config:cache` seguro; mandar só o do Asaas.
- [ ] Site cadastrado na conta para usar `callback.successUrl` (volta automática após pagar).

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
| Cobrança | `POST /v3/payments` · `GET /v3/payments/{id}` · `GET …/{id}/pixQrCode` · `GET …/{id}/identificationField` | `UNDEFINED` também tem QR Pix (`encodedImage`, `payload`); `GET` é a fonte de verdade do webhook; `BOLETO` traz `bankSlipUrl` (PDF) e `identificationField` dá a linha digitável de 47 dígitos (+ `nossoNumero`, `barCode`) — medido no sandbox em 2026-10-16 |
| Cobrança pelo token | `POST /v3/payments` `{customer, billingType: CREDIT_CARD, value, dueDate, creditCardToken}` | sem CVV/holder/`remoteIp`; `CONFIRMED` na resposta; recusa = `400 errors[0].description`; token só do customer que o gerou ([recarga](recarga-automatica.md)) |
| Webhook | `GET`/`POST /v3/webhooks` · `PUT /v3/webhooks/{id}` | `authToken` 32–255; 15 falhas seguidas pausam a fila |
| NFS-e | `GET`/`POST /v3/invoices` · `POST …/{id}/authorize` · `POST …/{id}/cancel` · `GET /v3/customers/{id}` | ver seção NFS-e abaixo |

## NFS-e (08/12/2026, produção)

Emissão sob pedido pelo console: [`produtos/admin/notas-fiscais.md`](../../produtos/admin/notas-fiscais.md).
Medido na conta de produção em 08/12/2026 (a nota nº 1 foi a primeira da empresa):

- **Configuração fiscal uma vez só:** `POST /v3/fiscalInfo` é `multipart/form-data` (certificado em
  `certificateFile` + `certificatePassword`). Dourados exige certificado A1 (`authenticationType`
  `CERTIFICATE` em `GET /v3/fiscalInfo/municipalOptions`) e recusou sem `rpsSerie`/`rpsNumber`, com o
  aviso "migre para o Portal Nacional". `POST /v3/fiscalInfo/nationalPortal` `{enabled: true}` liga
  o Portal Nacional. `GET /v3/fiscalInfo` devolve 404 enquanto nada foi salvo.
- **Códigos da Reforma** (obrigatórios desde 01/10/2026 para serviços em geral): listas em
  `GET /v3/fiscalInfo/{nbsCodes,federalServiceCodes,taxSituationCodes,taxClassificationCodes,operationIndicatorCodes}`.
  O filtro `codeDescription` funciona em `nbsCodes` e é ignorado em `federalServiceCodes`
  (pagina tudo, 336 itens).
- **Fora do Simples, PIS/COFINS são obrigatórios** (NT-007): `pisCofinsTaxStatus` +
  `operationPis`/`operationCofins` maiores que zero em `STANDARD_TAXABLE_OPERATION`. `pis`, `cofins`,
  `csll`, `inss`, `ir` em `taxes` são RETENÇÃO, não alíquota da operação.
- **Agendar não é emitir:** `POST /v3/invoices` devolve `SCHEDULED` e a nota sai na `effectiveDate`;
  `POST …/authorize` adianta (`SYNCHRONIZED` → `AUTHORIZED` em ~2 min, com `number`, `pdfUrl`,
  `xmlUrl`). `municipalServiceCode` (`01.05.01`) é o campo das contas do Portal Nacional.
- **Tomador = cliente da nota.** Com `payment`, o tomador é o cliente da cobrança; para outro
  documento, a nota vai com `customer` de um cliente próprio (`notificationDisabled: true`).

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
