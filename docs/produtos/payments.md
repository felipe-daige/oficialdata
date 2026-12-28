---
status: em-andamento
atualizado: 2026-12-27
owner: OficialData
tags: [produtos, payments]
---

# Pagamentos — saldo em reais (Asaas)

> **Status:** em produção, **só Asaas desde 2026-10-20** (o Mercado Pago saiu do código; sobra o
> webhook que aplica estorno/contestação das compras antigas até ~2027-04-13).
> **Contrato do gateway:** [`../provedores/asaas/README.md`](../provedores/asaas/README.md)

## Saldo no Estúdio

- [x] 27/12/2026 | Saldo do Estúdio reúne depósito em gaveta, cartão salvo, recarga por saldo baixo e prévia filtrável do extrato. Pagamentos usam o contrato Asaas já existente.

## Contexto

O Asaas processa compras avulsas, assinaturas e a recarga automática. O produto vende e movimenta
**saldo em reais**; nenhum fluxo apresenta unidade comercial alternativa. Até 2026-10-15 tudo isso
passava pelo Mercado Pago; a troca foi gradual (assinatura e depósito em 15/10, recarga em 20/10) e
o código do MP saiu em 2026-10-20.

## Preço do Integrador

- [x] 01/12/2026 — Novas vendas a R$ 197 por mês ou R$ 2.364 por ano. As recorrências existentes continuam pelo valor contratado no Asaas. Faturas abertas antes do reajuste podem ser pagas pelo preço de emissão.

Na publicação, sincronizar os preços mensal e anual do registro `integrador` em `subscription_plans` com a configuração. A vitrine e o checkout usam esse registro.

## Fluxos

- Compra avulsa (2026-10-16): as três etapas acontecem em `/app/saldo` — valor →
  **Pix** (QR na tela) ou **cartão** (página do Asaas em outra aba) → comprovante quando o webhook
  libera o saldo. Boleto também (linha digitável + PDF na tela; saldo em até 3 dias úteis). As formas
  ficam em lista; a coluna da etapa e o resumo têm a MESMA altura, fixa nas três etapas (painéis
  empilhados na mesma célula, o inativo com `visibility: hidden`). `POST /app/pagamento/asaas` com
  `forma` (`pix`|`cartao`|`boleto`); `?pagamento={id}` retoma após F5. A tela
  abre direto na escolha do valor (sem título; franquia e avisos de trial abaixo). O checkout antigo
  `/app/checkout/custom?amount=` continua de pé, também só Asaas (QR Pix na tela, boleto e cartão na
  página do Asaas).
- Assinatura: fatura do Asaas (boleto, Pix ou cartão; no cartão as próximas saem sozinhas) → webhook
  → concessão mensal. Sem teto de valor.
- Recarga automática por saldo baixo: a 1ª recarga é paga no cartão na página do Asaas e deixa o
  cartão salvo (`creditCardToken`); as seguintes saem pelo token quando o saldo cruza o limite.
  Mínimo R$ 5 no cartão. Detalhe: [`../provedores/asaas/recarga-automatica.md`](../provedores/asaas/recarga-automatica.md).
  A recarga "por tempo" (preapproval mensal do MP) não existe mais.
- **Cartão salvo único** (2026-10-21): qualquer pagamento no cartão do Asaas deixa o cartão na
  carteira do usuário (um ativo; os anteriores ficam inativos) e ele serve à recarga (liga sem
  fatura), ao depósito (forma "cartão salvo", saldo na hora) e à assinatura (assinar no cartão, ou
  passar do boleto para o cartão). Janela "Meios de pagamento" em `/app/saldo`. Detalhe:
  [`../provedores/asaas/cartao-salvo.md`](../provedores/asaas/cartao-salvo.md).
- Oferta exclusiva (preço negociado): `asaas:oferta-exclusiva {user} {oferta} --aplicar` abre a
  assinatura no Asaas e devolve a fatura para mandar ao cliente; perfil em `config/ofertas.php`.

## Confirmação e retorno à consulta (2026-10-08)

- O checkout acompanha `GET /app/pagamento/asaas/{pagamento}/status` da própria conta, sem chamar o provedor (até 2026-10-20 também havia a rota do Mercado Pago). Pix e cartão pendente aguardam o webhook: somente `approved` com `credited_at` mostra o comprovante.
- O comprovante exibe valor, forma, data em São Paulo, referência Mercado Pago, saldo adicionado e saldo atual. O recibo por e-mail continua vigente; a tela não redireciona automaticamente.
- O botão volta à tela local que iniciou a recarga (`return_to`, propagado de `/app/saldo` ao checkout), com dashboard como fallback. Não aceita site externo nem checkout como destino.
- Na mesma aba e navegação SPA, a consulta conserva alvos, fontes, dados complementares, finalidade e frequência em memória por 30 minutos, isolados por dono/ator; fontes que ficaram indisponíveis não são remarcadas. Dados pessoais não são adicionados ao storage.
- Recarregar o checkout retoma o pagamento pelo id na URL e pode mostrar novamente o comprovante, sem criar cobrança nova. F5 ou fechar a aba perde os campos pessoais mantidos em memória; o rascunho persistente existente continua limitado aos campos públicos. O retorno exige nova confirmação do usuário para executar a consulta.
- Validação: `PagamentoMercadoPagoTest` (10 testes, 71 asserções) e Chromium com respostas simuladas (retorno com campos pessoais, cartão pendente, Pix/comprovante após reload, fallback local, tema, hover e foco), nos temas claro/escuro e desktop/celular. Evidências em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/pagamento-retorno-20261008/`. Sem cobrança real.

## Pix da primeira consulta (2026-11-20)

Decisão do Felipe: a conta que **nunca depositou** paga no Pix o valor da consulta que está montando,
sem o depósito mínimo (R$ 100); da segunda em diante volta o depósito normal.

- `calcular-custo` devolve `pix_primeira_consulta_reais` = o que falta para o lote, arredondado para
  cima ao centavo, com **piso de R$ 5** (menor cobrança do Asaas; a sobra fica de saldo). Null quando a
  conta já depositou, quando quem age não é o dono, quando o saldo cobre, quando o preço é estimado ou
  quando o valor chegaria ao depósito normal.
- A revisão troca o botão por "Pagar R$ X no Pix e consultar", abre o QR na própria tela
  (`POST /app/pagamento/asaas` com `forma=pix` + `primeira_consulta`) e consulta o status a cada 4 s;
  saldo liberado → cotação refeita → a consulta dispara (passa pela confirmação condicional de sempre).
- Quem decide o piso é o servidor: `PricingCatalogService::minimoPara($ator, $primeiraConsulta)` só
  baixa para R$ 5 no Pix e enquanto o dono não tem `purchase`. Cartão, boleto ou conta que já depositou
  recebem o mínimo normal.
- **Cartório e Cenprot (mesmo dia, decisão do Felipe):** `ExigeDeposito` libera a conta **sem saldo**
  (só consulta pagando, e o Pix é dinheiro real); segue travando quem tem saldo sem nunca ter depositado
  (bônus, trial legado, crédito manual — 9 contas, R$ 1.018 em 20/11). O modal de matrícula
  (`consulta-especifica.js`) também oferece o Pix; a janela é compartilhada em
  `public/js/pix-primeira-consulta.js`. A confirmação "Solicitar por" continua explícita depois do Pix.

Teste: `tests/Feature/Asaas/PixPrimeiraConsultaTest.php`.

## Regras

- Depósito mínimo vigente: **R$ 100,00** (`comercial_parametros.minimum_deposit`, alterado em 2026-10-28; era R$ 50,00 desde 2026-10-09; conferido em produção em 2026-12-01). O fallback de código também é R$ 100,00. A compra avulsa da Ficha do Imóvel não passa por esse mínimo: o Pix sai no valor exato do pedido (`CriarDepositoAsaas`, `pedidoExato`, só Pix).
- Valores de catálogo, cobrança, liberação e estorno são expressos em R$.
- **Depósito é livre, com piso** (2026-08-19): não existe pacote fixo. O único slug de checkout é
  `custom`; o valor vem do usuário e só vira cobrança depois de passar por
  `PricingCatalogService::buildCustomDeposit()`, que barra abaixo de `minimum_deposit`.
- O backend é a fonte do valor liberado; o frontend nunca define quanto entra no saldo.
- Webhooks são idempotentes: o mesmo pagamento aprovado movimenta saldo uma única vez.
- **Estorno e chargeback tiram o saldo (2026-10-08).** Pagamento creditado que vira `refunded`/`charged_back`, ou recebe reembolso parcial (`transaction_amount_refunded`), debita da conta o valor devolvido (`purchase_refund`, ligado ao `MercadoPagoPayment`) e avisa os admins por e-mail + Telegram (`CompraEstornadaAdmin`). Pode deixar o saldo **negativo**, de propósito: o consumo fica travado até cobrir. Ver § Estorno e chargeback.
- `Compliance` é liberado somente após a primeira compra confirmada.
- Falha de pagamento não movimenta saldo.

## Rotas principais

- `GET /app/saldo`
- `GET /app/faixa-comercial` — extrato de **consumo** (para onde o saldo foi) + faixas de desconto.
  Aceita `?periodo=mes|6m|tudo|YYYY-MM`
- `GET /app/checkout/custom?amount=` — slug antigo (`business`, `enterprise`) volta pro saldo com erro
- `POST /app/pagamento/asaas` · `GET /app/pagamento/asaas/{pagamento}/status`
- `POST /app/assinatura` · `/app/assinatura/trocar` · `/app/assinatura/cancelar`
- `POST /app/recarga-automatica/saldo` · `/cartao` · `/valores` · `/cancelar`
- `POST /api/asaas/webhook` · `POST /api/mercado-pago/webhook` (só estorno/contestação de compra antiga)

## Testes

- [x] 17/10/2026 — View canônica `autenticado/saldo/index.blade.php` compartilhada por `/app/saldo` e pelo portal `/saldo`: cores por espaço/tema, seleção e foco visíveis, saldo disponível destacado no resumo, totais maiores e campo de valor livre reorganizado no celular. Estilos locais em `public/css/saldo.css`, com versão por `filemtime`; sem build necessário. Fluxo de três etapas e altura estável preservados.
- Compra aprovada libera saldo uma vez.
- Pagamento rejeitado ou repetido não altera saldo.
- Assinatura concede o valor mensal configurado.
- Recarga automática respeita limite, cooldown e idempotência.
- Checkout e recarga automática recusam valor abaixo do mínimo (e o cartão abaixo de R$ 5) — e recusam o pacote fixo morto.
- Suítes: `pest -c tests/phpunit-asaas.xml tests/Feature/Asaas tests/Feature/Recarga tests/Feature/Subscription tests/Feature/MercadoPago`.
- E-mails sempre exibem valores em R$.

## Persistência

Mapa completo do schema: [`../plataforma/schema.md`](../plataforma/schema.md).

| Tabela | Papel |
|---|---|
| `credit_transactions` | **O ledger de saldo.** ⚠️ Nome legado — guarda **R$**, não créditos; a re-base converteu 1:1 e o peg de 0,20 foi removido. Model `SaldoTransacao` |
| `mercado_pago_payments` | ⚠️ Nome legado — um registro por pagamento de **qualquer** gateway (`gateway` = `asaas` ou `mercadopago`); `mp_payment_id` guarda o id da cobrança do Asaas (`pay_…`) também. `status`, `payment_method`, `valor`, `payload` cru e `account_subscription_id` quando vem de assinatura |
| `recarga_automaticas` | Recarga automática por usuário; `asaas_card_token` + `asaas_customer_id` é o cartão salvo. Colunas `mp_*` e `gatilho = tempo` são legado |

### Quem lê o ledger — e o que NÃO ler

`credit_transactions` é a **única** fonte de "quanto foi gasto". Quem monta tela de dinheiro usa
`App\Services\Financeiro\ExtratoConsumoService` (resumo, rateio por produto, régua mensal,
extrato) e `App\Support\Financeiro\TipoSaldo` (rótulo, cor, natureza e produto de cada `type`).

🔴 **Não somar `consulta_lotes.creditos_cobrados`.** Aquela coluna é o BRUTO gravado na abertura do
lote: não desconta o estorno por fonte fatal, conta reconsulta como consulta nova e desconhece
clearance, monitoramento de processo, vigilância de parte e monitoramento de CNPJ. Em produção
(2026-08-18) ela marcava R$ 853,57 onde o ledger de consultas fecha em R$ 275,22 — a página de
consumo mentia ~3x para cima e escondia quatro produtos. `TipoSaldo` conhece os 20+ tipos que
existem hoje; tipo novo entra lá, não num mapa local de view.

### Idempotência do webhook

`mercado_pago_payments` tem **UNIQUE em `mp_payment_id` + `idempotency_key`**, e `credited_at`
registra o instante da liberação. São dois freios distintos: o unique impede gravar o mesmo
pagamento duas vezes, e `credited_at` impede liberar saldo duas vezes para um registro que já
existia. O MP reenvia notificação — tratar reenvio como cobrança nova é o erro clássico aqui.

### Estorno e chargeback

`ProcessarPagamentoMercadoPago::estornarDevolvido()` calcula o **total devolvido até agora** (tudo em
`refunded`/`charged_back`; a fração `transaction_amount_refunded / valor` no parcial, que mantém o
status `approved`) e debita só a diferença para o que o ledger já tirou daquele pagamento
(`purchase_refund` com `source` = o pagamento). Reenvio do webhook não tira duas vezes; parcial
seguido de total completa.

- O débito é `SaldoService::estornarCompra()`, o único que pode deixar `credits` negativo. Não passa
  por `debitar()`: o teto do membro e a checagem de caixa recusariam, e o auto top-up cobraria o
  cartão de novo logo depois da contestação.
- O webhook `chargebacks` traz o id da contestação: `GET /v1/chargebacks/{id}` → `payments[]` →
  cada pagamento entra no mesmo processamento do `payment`. 🔴 O tópico precisa estar marcado no
  painel do Mercado Pago (Webhooks → Contestações), senão o caminho depende só do `payment` mudar de
  status.
- Chargeback revertido a nosso favor (status volta a `approved`) **não recredita sozinho**: é
  `manual_add` pelo admin, que já recebeu o aviso.
- Pagamento que nunca creditou não debita nada.

### Recarga automática — os dois gatilhos

`gatilho` decide o motor da recarga, e eles têm riscos diferentes:

| `gatilho` | Dispara quando | Cuidado |
|---|---|---|
| `tempo` | — | Legado do preapproval do MP (removido em 2026-10-20): nunca cobra |
| `saldo` | O saldo cruza `limite_creditos` para baixo | **A recarga precisa ser maior que o próprio limite**, senão o saldo recarregado continua abaixo do gatilho e a cobrança entra em loop. Cobra pelo `asaas_card_token`; só linha `gateway = asaas` dispara |

`cobranca_em_andamento` e `ultima_tentativa_em` são a trava de concorrência: sem elas, dois ciclos
do scheduler cobram o mesmo usuário. Status: `pendente` · `ativa` · `inadimplente` · `cancelada`.

### Parâmetros comerciais

Depósito mínimo e as margens do repasse de cartório **não são constantes de código** — vivem em
`comercial_parametros` (chave-valor, editável em `/app/admin/comercial`) e são lidos por
`ComercialParametroService::valor()`, que cai no default quando a chave não está gravada. Ou seja:
a tabela ter poucas linhas não significa que só existem aqueles parâmetros.

## Migração para o Asaas (decidida em 2026-10-15)

O dono decidiu levar todo o recebimento ao Asaas: Pix, boleto e cartão também na assinatura (o
`preapproval` do MP só aceita cartão e trava acima de R$ 4.000). Volume medido até 2026-10-15: 7
pagamentos aprovados no MP, todos avulsos (6 Pix, 1 cartão), R$ 1.650, tarifa R$ 46,24 — no Asaas
seriam R$ 42,33 (padrão) ou R$ 26,33 (promoção dos 3 primeiros meses). Depósito mínimo segue
**R$ 50** (decisão de 2026-10-15) e o CPF/CNPJ é pedido no checkout quando falta.

1. ✅ **Assinatura** — fatura do Asaas com boleto, Pix ou cartão (no cartão, recorrência automática).
2. ✅ **Depósito avulso** — QR Pix na tela, boleto e cartão na página do Asaas.
3. ✅ **Checkout do MP desligado em 2026-10-15** (a chave `gateway_recebimento` existiu até 2026-10-20).
   O webhook do MP segue vivo por 180 dias (contestação do cartão de R$ 1.000 da conta 620).
4. ✅ **Recarga automática no Asaas em 2026-10-20**, depois da liberação da tokenização (José já
   recarrega por lá).
5. ✅ **Mercado Pago fora do código em 2026-10-20**: checkout, Brick, vault, preapproval, recarga e a
   chave de gateway saíram; os 15 `preapproval_plan` ainda ativos foram cancelados pela API. Sobra o
   webhook de estorno/contestação (`payment` e `chargebacks`) até ~2027-04-13.

Contrato, fluxo e pendências: [`../provedores/asaas/README.md`](../provedores/asaas/README.md) § Recebimento.

## Gateway único — pesquisa de 2026-09-23 (decidida em 2026-10-15: Asaas)

Motivo: pagar guias de junta (DUA/DAE por QR Pix) exige conta que **paga** por API; o Mercado Pago só
recebe. Dono quer **um gateway para receber e pagar**, sem transferir saldo entre contas.

| | Asaas | Efí | Mercado Pago (atual) |
|---|---|---|---|
| Pix recebido (cobrança) | R$ 0,99 (3 meses) → R$ 1,99 fixo | 1,19% | 0,99% |
| Boleto recebido | R$ 0,99 → R$ 1,99 | R$ 3,45 | — |
| Cartão à vista | 1,99% + R$ 0,49 (3 meses) → 2,99% + R$ 0,49 | 3,49% | 3,03% (30 d) a 4,98% (na hora) |
| Assinatura recorrente | sim, sem tarifa própria | grátis | sim (preapproval) |
| Cartão tokenizado | sim (produção pede liberação do gerente) | sim | sim |
| **Pagar QR Pix de terceiro por API** | ✅ QR dinâmico grátis | ✅ `gn.qrcodes.pay` (exige webhook na chave) | ❌ |
| Pagar boleto/tributo por API | grátis | grátis | ❌ |
| Autorização BCB | IP desde 2021 (+SCD 2022, SCFI 2025) | IP | IP |
| Reclame Aqui (6 m) | 8,5, RA1000 | 8,5, RA1000 | — |

Volume real (90 dias até 2026-09-23): 4 compras de saldo, R$ 1.150, ticket médio R$ 287,50 — taxa
fixa (Asaas) sai mais barata que percentual a partir de ~R$ 200. Fora do páreo: Pagar.me, Iugu,
PagBank (gateways de recebimento, sem pagar QR de terceiro documentado), Stark Bank (paga QR por API,
mas preço só no comercial e sem adquirência de cartão para checkout), Inter (paga boleto/tributo por
API, sem cartão para checkout). Recomendação: **Asaas**. Fontes e detalhe no histórico da sessão
`rpa` de 2026-09-23; conferir as tarifas no contrato antes de assinar.

## Gaps

- [x] Investigativos suportados pelo checkout existente: seis ciclos e idempotência validados com HTTP simulado; troca de plano atualiza saldo contratado e restaura na falha, enquanto troca só de ciclo preserva contrato legado.
- [x] Seis templates investigativos sincronizados com autorização explícita em 14/10/2026; IDs gravados em produção e verificados por GET no Mercado Pago como ativos, em BRL, com valores e ciclos iguais ao catálogo.

- [x] Comprovante após saldo liberado, confirmação de Pix e retorno à tela de origem preservando a consulta na mesma aba.

- [x] Paginar o histórico de transações de `/app/saldo` e alinhar a cor do botão de auto top-up.
- [ ] Migração para o Asaas (§ acima): assinatura e depósito NO AR desde 2026-10-15; faltam prova paga, recarga automática e oferta exclusiva.
- [ ] Validar assinatura e recarga com cartão real ponta a ponta.
- [ ] Concluir a varredura de nomes técnicos remanescentes sem afetar idempotência histórica.

## Log de progresso

- **2026-11-20** — Pix da primeira consulta: conta sem depósito paga no Pix o valor do lote (piso R$ 5) na própria revisão, e a consulta dispara quando o saldo entra. Ver seção própria.

- 2026-10-21 — Cartão salvo único no ar: carteira `cartoes_salvos`, recarga sem fatura com cartão salvo, depósito pelo cartão salvo, assinatura no cartão (nova ou vinda do boleto) e janela "Meios de pagamento".
- 2026-10-20 — **Só Asaas.** Recarga automática ligada no Asaas (tokenização liberada; mínimo R$ 5 no cartão) e o Mercado Pago removido do código: recarga, depósito, assinatura, vault, preapproval e `GatewayRecebimento`. Webhook do MP fica só para estorno de compra antiga; 15 `preapproval_plan` cancelados no MP.
- 2026-10-17 — Redesign da view canônica de saldo: verde do portal e navy da plataforma, claro/escuro, resumo e ações com maior hierarquia, cartões e extrato com contraste ajustado. Chromium com Blade real e dados fictícios em 1440/390/320 px nos dois espaços: seleção, valor livre inválido/válido, formas, confirmação simulada, foco/hover e troca de tema; sem overflow ou erro JS. Evidências em `/tmp/saldo-design-20261017/`. `SaldoViewTest` + `PortalApiTest`: 30 aprovados/1 falha anterior (texto legado `expira em 60 dias`, já registrado em 16/10); nenhuma cobrança real.
- 2026-10-16 — **Boleto na etapa de pagamento de `/app/saldo`** (pedido do dono): cobrança `BOLETO` com linha digitável (`identificationField`, medido no sandbox) e PDF na tela; consulta de status mais espaçada. No celular a tela sobe até o QR/boleto depois de gerar. Depois, a pedido do dono: formas de volta em lista, e coluna da etapa e resumo com a mesma altura, fixa nas três etapas (medido 487 px a 1280/1440 e 467 px a 1920 em todos os estados); o resumo mantém a linha da forma ("A escolher") e o botão vira "Aguardando o pagamento"/"Pagamento confirmado" em vez de sumir. `DepositoAsaasTest` +2.
- 2026-10-16 — **Recarga em três etapas na própria `/app/saldo`** (pedido do dono: o depósito ia direto para o QR Pix, sem escolha, e saía da trilha): valor → Pix (cobrança `PIX`, QR na tela) ou cartão (`CREDIT_CARD`, página do Asaas em outra aba) → comprovante pelo polling do status; retoma por `?pagamento=` após F5. Tela abre na escolha do valor, sem título nem descrição. MP segue no checkout. `DepositoAsaasTest` +3, `SaldoViewTest` +4; conferida em claro/escuro × desktop/celular com respostas simuladas, sem cobrança real.
- 2026-10-16 — **Cancelar a assinatura vale até o fim do período pago** (Termos v1.2): a cobrança sai do gateway na hora, a conta segue `ativa` até `cancela_em` (= `renova_em`) e `assinatura:encerrar-canceladas` (a cada 5 min) encerra. Sem período pela frente (pendente, sem data), encerra na hora. Webhook de cancelado (Asaas/MP) respeita o agendamento; reassinar limpa. `CancelamentoFimDoPeriodoTest` (11).
- 2026-10-16 — Recarga automática no Asaas **implementada e desligada** (`comercial_parametros.gateway_recarga`): 1ª recarga paga no cartão na fatura liga a recarga com o `creditCardToken`; as seguintes cobram pelo token sem CVV, recusa pausa e avisa. Sandbox (pela API): token devolvido na avulsa e cobrança pelo token `CONFIRMED` em ~1,4 s; a página da fatura não paga por robô (reCAPTCHA v2), fica para a prova paga. Liga após a liberação do gerente. [ponto de retomada](../provedores/asaas/recarga-automatica.md)
- 2026-10-16 — **1ª cobrança real da recarga automática RECUSADA pelo MP**: `security_code_id can't be null` (pagamento #15, R$ 2, conta do dono). A conta MP não tem cobrança de cartão salvo sem CVV; a recarga por saldo NÃO funciona no MP até isso ser liberado ou ir para a tokenização do Asaas. Bug corrigido junto: recusa na criação do pagamento (sem webhook a caminho) deixava `cobranca_em_andamento` preso para sempre — agora `ProcessarAutoTopUpJob` pausa (`inadimplente`), solta a trava, loga e avisa o cliente. Workers reciclados.

- 2026-10-16 — Recarga automática simplificada a pedido do dono: a tela oferece só a recarga por saldo (a mensal saiu; 0 em uso), com estado no título (Ativa/Pausada/Desligada), regra editável (`POST /app/recarga-automatica/valores`) e cartão registrado ao lado (bandeira, final, validade; **Trocar cartão** em `POST /app/recarga-automatica/cartao`). Desligar apaga o cartão do vault. Ativar, editar ou trocar com o saldo já abaixo do limite dispara a recarga na hora (`AutoTopUpTrigger::aposConfigurar`). Regra de valores única em `RegraRecargaSaldo`. **Admin deposita e configura qualquer valor** (`PricingCatalogService::minimoPara`, piso R$ 1, sem teto nem regra do limite) — depósito MP/Asaas, checkout e recarga. Brick só registra cartão: botão "Salvar cartão", sem parcelas. 1ª gravação real de cartão no vault em produção: José (Mastercard) e dono (Visa), 16/10; cobrança real ainda não provada. `CartaoRecargaAutomaticaTest` (15) + suítes MP/Saldo/Asaas: 171 verdes; 2 vermelhos anteriores e alheios (cotas do Parceiro, texto do trial).

- 2026-10-16 — Modal do cartão da recarga automática no escuro: nome/CPF/e-mail do Brick (inputs no nosso DOM) saíam pretos pela regra global de `dark-theme.css`, dentro de um cartão branco. Regra local em `saldo/index.blade.php` devolve as cores claras do Brick; iframes do MP seguem claros (fundo opaco do Chrome). Chromium claro/escuro, 1440/390, sem cobrança.

- 2026-10-15 — Oferta exclusiva pelo Asaas (`asaas:oferta-exclusiva`): a 1ª fatura paga assina o `personalizado` com o perfil de `config/ofertas.php`, como o link do MP fazia. Brasil Salomão: fatura de R$ 699 emitida (vence 22/10). 1º depósito real (José, Pix R$ 50) creditado pelo webhook em 30 s.

- 2026-10-15 — Depósito avulso pelo Asaas (`CriarDepositoAsaas`/`ProcessarDepositoAsaas`, QR Pix na tela + página com boleto/cartão), estorno compartilhado com o MP (`EstornoCompra`), gateway por `comercial_parametros.gateway_recebimento` e conciliação dos depósitos. Virado para `asaas` em produção; webhook cadastrado; assinatura do José vinculada. 40 testes Asaas + 99 MP verdes; telas revisadas claro/escuro, desktop/celular. Falta a prova paga.

- 2026-10-15 — Fase 1 da migração para o Asaas: assinatura com boleto/Pix/cartão (`CriarAssinaturaAsaas`, `ProcessarCobrancaAsaas`, webhook `/api/asaas/webhook`, conciliação diária, cancelamento). Plano só muda com a 1ª cobrança paga; troca com proration; colunas `account_subscriptions.asaas_subscription_id` e `mercado_pago_payments.gateway` (ALTER em prod). `AssinaturaAsaasTest` (17 testes) + suítes MP/Asaas verdes; sandbox medido. Checkout desligado até o webhook de produção e a prova paga.

- 2026-10-14 — Após o usuário autorizar, `assinatura:sincronizar-planos` criou os três investigativos × mensal/anual (R$ 49/99/199 e R$ 588/1.188/2.388). Seis GETs confirmaram estado ativo, valores, moeda, nome e recorrência; render somente leitura de produção confirmou Assinar/Trocar de plano habilitados. Oito cenários Chromium com CTAs ativos, contas de teste, claro/escuro e desktop/celular passaram, sem erros JS ou alteração de altura entre categorias; evidências em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/planos-conclusao-20261014/mp-ativo/`. Nenhuma assinatura de cliente criada ou cobrança efetuada; e2e com cartão real permanece no gap geral.

- 2026-10-14 — Checkout investigativo revisado sem cobrança externa; contrato de saldo acompanha o plano-destino, preservando legado na troca só de ciclo. Recorte de planos, pagamentos e identidade: 102 testes/575 asserções aprovados. Templates externos sincronizados após autorização, conforme registro acima.

- 2026-10-10 — Saldo reaproveita explicação da cota e da cobrança de extraordinárias/excedentes em bloco recolhido; revisão visual claro/escuro, desktop/celular, sem mudança de cobrança.

- 2026-10-09 — Depósito mínimo alterado de R$ 100 para R$ 50 pelo serviço comercial em produção; validado que R$ 49,99 é recusado e R$ 50 é aceito, sem cobrança. Exigência de primeiro depósito das fontes preservada.
- 2026-10-08 — Checkout acompanha confirmação de Pix/cartão, mostra comprovante privado após crédito e oferece retorno explícito à origem com dados da consulta preservados em memória.

- 2026-10-08 — Estorno e chargeback do Mercado Pago passam a tirar o saldo (`estornarDevolvido`, `SaldoService::estornarCompra`, webhook `chargebacks`, aviso `CompraEstornadaAdmin`). Motivo: compra de R$ 1.000 da conta 620 paga com cartão de terceiro; até aqui o saldo de uma compra contestada continuava gastável. `EstornoCompraTest`.
- 2026-10-08 — Oferta exclusiva via link do MP: 1ª = Brasil Salomão (Fabiana, conta 37), Comercial por R$ 699/mês (`e448c1bea9104434bde15e34d464e3a1`). `AtivarAssinaturaMercadoPago::vincularOfertaExclusiva` + `OfertaExclusivaTest`.
- 2026-10-04 — Histórico de `/app/saldo` paginado em 20 lançamentos por página, com navegação parcial; botão de auto top-up usa a cor de ação da tela.
- 2026-08-18 — `/app/faixa-comercial` reescrita: KPIs, rateio por produto, régua mensal e extrato
  passam a ler o **ledger** (`ExtratoConsumoService`) em vez de `creditos_cobrados`; filtro de
  período por URL (`mes|6m|tudo|YYYY-MM`, mês clicável na régua); vitrine de recarga duplicada
  removida (a porta é `/app/saldo`); as duas faixas reais entraram na tela — desconto do tier
  (`EntitlementService`) e volume do monitoramento (`PrecoMonitoramento`), via
  `FaixaComercialService`. `/app/saldo` passou a rotular as transações pelo `TipoSaldo` (antes
  imprimia `Consulta_lote`), e o débito de consulta agora nasce com descrição.
- 2026-08-17 — `/app/saldo` virou fluxo de checkout: trilha de 3 passos (Recarga · Pagamento ·
  Confirmação), degraus de valor selecionáveis (ofertas do catálogo + `custom?amount=`) e painel
  de resumo lateral com o total e o botão de avanço. Cor de ação `#1e4679`, seleção por borda +
  `#f5f9fd` + selo, conforme o design system.
- 2026-07-12 — Rota financeira canônica alterada para `/app/saldo`; documentação consolidada em R$.

- 2026-10-08 — Parceiro Brasil Salomão vincula `personalizado` com perfil `parceiro_brasil_salomao`, R$ 699, cotas 300/300/100 e 10 OABs/250 processos; preserva exceções por fonte, encerra prazo do piloto apenas ao autorizar o pagamento. Reenvio idempotente, concorrência com cobrança viva recusada e divergência de valor/moeda/ciclo rejeitada. Sete `preapproval_plan` públicos criados sem `--force`; oito templates (incluindo Parceiro) conferidos por GET, sem cobrar cliente. Comercial anual assistido (> R$ 4.000). Cartão real ponta a ponta continua pendente.
