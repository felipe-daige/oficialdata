---
status: em-andamento
atualizado: 2026-10-21
owner: Felipe
tags: [provedores, asaas, pagamentos, cartao, recarga, assinatura]
---

# Cartão salvo único

> Contrato do Asaas: [`README.md`](README.md). Recarga automática, que já usa o cartão salvo:
> [`recarga-automatica.md`](recarga-automatica.md). Produto: [`../../produtos/payments.md`](../../produtos/payments.md).

## Por que

Hoje cada coisa guarda o próprio cartão: a recarga automática tem o token dela, a assinatura no
cartão tem o dela dentro do Asaas, e o depósito avulso pede o cartão de novo toda vez. O dono quer
(2026-10-20): **o cliente registra o cartão uma vez e usa em tudo** — recarga, assinatura e depósito —
e, em "Meu saldo", um botão abre uma janela para **gerenciar os meios de pagamento**, vendo os
**ativos e os inativos**. O caminho tem que ficar pronto para quando José (ou qualquer cliente)
quiser trocar o boleto da assinatura pelo cartão, sem ninguém mexer à mão.

## Metas

- Um cartão **ativo por conta** (do dono da conta), reaproveitado por recarga, assinatura e depósito.
- Cartões antigos ficam visíveis como **inativos** (trocado, removido), com quando e por quê.
- Registrar o cartão nunca passa número de cartão pelo nosso servidor (sem escopo PCI).
- José segue pagando a assinatura por boleto até ele mesmo escolher o cartão.

## Fora do escopo

- Vários cartões ativos ao mesmo tempo, ou cartão diferente por uso.
- Cartão de membro da equipe (só o dono paga).
- Pix automático, débito em conta.

## Nunca (falharia mesmo funcionando)

- Cobrar o cartão sem uma ação do cliente ou uma regra que ele ligou (recarga).
- Trocar a forma de pagamento da assinatura de alguém sem ele pedir.
- Mostrar ou guardar número, validade ou CVV — só bandeira e os 4 finais.

## Como funciona

### Registrar o cartão

O cartão só existe no Asaas depois de um **pagamento no cartão na página do Asaas** — é dele que
sai o `creditCardToken` (medido em produção com o José, 2026-10-20). Então:

- **Qualquer pagamento no cartão** (depósito, 1ª recarga, 1ª fatura da assinatura) registra o cartão
  como o ativo da conta. A tela avisa antes: "o cartão fica salvo para as próximas cobranças".
- **"Adicionar cartão" na janela** = um depósito no cartão (vira saldo). Valor mínimo: o depósito mínimo normal.
- Cartão novo vira o ativo; o anterior vira inativo ("trocado") e **tudo que usava o anterior passa
  para o novo** (recarga sempre; assinatura no cartão via `PUT /v3/subscriptions/{id}/creditCard`
  com o token, que não gera cobrança — doc pública do Asaas).

### Usar o cartão

| Onde | Hoje | Com o cartão salvo |
|---|---|---|
| Recarga automática | Ligar exige pagar a 1ª recarga na fatura | Com cartão ativo, **liga sem pagar nada agora**; sem cartão, segue a 1ª recarga na fatura |
| Depósito avulso | Cartão na página do Asaas toda vez | Nova forma na etapa 2: **"Cartão Mastercard •••• 9686"** — cobra na hora pelo token, com confirmação |
| Assinatura (boleto/Pix → cartão) | Não existe | Botão **"Pagar a assinatura com o cartão salvo"**: troca a forma da assinatura no Asaas para cartão; a mensalidade em aberto é cobrada agora no cartão (ver § Decisões) |
| Assinatura nova | Fatura (boleto, Pix ou cartão) | Fatura como hoje **ou** "assinar com o cartão salvo" |

### Remover o cartão

- O cartão vira inativo ("removido"). O Asaas não apaga token; nós esquecemos.
- A recarga automática **desliga** (avisa na tela antes de confirmar).
- Assinatura que estava no cartão **volta para boleto/Pix** (fatura por e-mail a cada mês).

### Recusa

- Recarga recusada: pausa e avisa (já é assim).
- Mensalidade no cartão recusada: o Asaas tenta de novo e marca vencida; nós já tratamos `OVERDUE`
  (inadimplente + e-mail). A janela mostra o aviso "último pagamento recusado" no cartão ativo.

### Janela "Meios de pagamento" (em "Meu saldo")

Botão "Meios de pagamento" no bloco do saldo, só para o dono. A janela mostra:

- **Ativo**: bandeira, final, desde quando, e onde está em uso ("Recarga automática", "Assinatura
  Escritório"). Ações: **Trocar cartão**, **Remover**, **Usar na assinatura** (se ela não estiver no
  cartão), **Usar na recarga** (se ela não estiver ligada).
- **Inativos**: bandeira, final, período em que foi ativo e motivo (trocado, removido).
- Sem cartão: **Adicionar cartão** + explicação curta.

Segue o design system (modal `x-modal-painel`), validado em claro/escuro, desktop/celular.

## Dados

Tabela nova `cartoes_salvos` (no bloco da migration existente
`2026_02_25_000002_create_credit_transactions_table.php` + `ALTER` em produção + `schema.md`):
`user_id` (dono), `gateway` (`asaas`), `asaas_customer_id`, `asaas_card_token` (cifrado no banco),
`bandeira`, `final`, `status` (`ativo`|`inativo`), `motivo_inativacao`, `ativado_em`,
`inativado_em`, `origem` (deposito|recarga|assinatura), `ultimo_erro_em`.
`recarga_automaticas.cartao_salvo_id` e `account_subscriptions.cartao_salvo_id` apontam para ele.
Migração: o token do José (recarga, 2026-10-20) vira o primeiro cartão ativo dele.

## Decisões do dono (2026-10-21)

1. **"Adicionar cartão" = depósito mínimo normal** (`comercial_parametros.minimum_deposit`), que vira saldo.
2. **Trocar a assinatura para o cartão com mensalidade em aberto** (aprovado 2026-10-21):
   cobrar **agora** no cartão a mensalidade em aberto e cancelar o boleto dela (o dono prefere
   receber adiantado). A confirmação mostra valor e vencimento, e traz a saída "Já paguei esse
   boleto" → o cartão vale só a partir da próxima. Sem isso, um boleto pago e ainda compensando
   (até 3 dias úteis) seria cobrado duas vezes.
3. **Assinatura nova com o cartão salvo: cobra a 1ª mensalidade na hora**, quando o cliente confirma.

## Provado no sandbox (2026-10-21, R$ 0 — [`smokes.md`](smokes.md))

- Trocar a assinatura para o cartão = `PUT /v3/subscriptions/{id}` `{billingType: CREDIT_CARD}` e
  depois `PUT /v3/subscriptions/{id}/creditCard` `{creditCardToken, remoteIp}`. Sem o primeiro, `400`.
- A mensalidade já gerada continua boleto. "Cobrar agora" = `POST /v3/payments/{id}/payWithCreditCard`
  só com o token → `CONFIRMED` na hora. "Já paguei o boleto" = não mexe nela.
- Assinatura nova `CREDIT_CARD` com token e `nextDueDate` = hoje → 1ª cobrada na criação.
- Depósito pelo token: `POST /v3/payments` com `creditCardToken` → `CONFIRMED` (2026-10-16).

## Implementado (2026-10-21) — no ar

| Peça | Onde |
|---|---|
| Carteira (registrar, trocar, remover, propagar) | `App\Services\Pagamentos\CarteiraCartoes`; model `CartaoSalvo` (`cartoes_salvos`) |
| Captura | `ProcessarDepositoAsaas` (depósito e 1ª recarga no cartão) e `ProcessarCobrancaAsaas` (mensalidade no cartão → `account_subscriptions.cartao_salvo_id`) |
| Recarga com o cartão salvo | `LigarRecargaComCartao` (ativar sem fatura); desligar a recarga não remove o cartão |
| Depósito com o cartão salvo | `CriarDepositoAsaas` forma `cartao_salvo` (1ª da lista na etapa 2) |
| Assinatura nova no cartão | `CriarAssinaturaAsaas::comCartaoSalvo` (`POST /app/assinatura` com `pagamento=cartao_salvo`) |
| Assinatura boleto/Pix → cartão | `UsarCartaoNaAssinatura` (`POST /app/assinatura/cartao`, `cobrar_aberta`) |
| Janela "Meios de pagamento" | `saldo/partials/meios-pagamento.blade.php` + `public/js/meios-pagamento.js`; remover = `POST /app/pagamento/meios/remover` (também no portal) |
| Selecionar / adicionar na recarga | Bloco da recarga automática com "Selecionar cartão" (volta a usar um cartão trocado, sem pagar: `CarteiraCartoes::selecionar`, `POST /app/pagamento/meios/{cartao}/selecionar`) e "Adicionar cartão" (abre a janela no depósito no cartão). Removido não volta |
| Testes | `tests/Feature/Pagamentos/`, `tests/Feature/Recarga/RecargaCartaoSalvoTest.php`, `tests/Feature/Asaas/{Deposito,Assinatura}CartaoSalvoTest.php` (`pest -c tests/phpunit-asaas.xml`) |

- Schema em produção por SQL manual (tabela + índice único parcial + 2 colunas `cartao_salvo_id`).
  O cartão do José (Mastercard 9686, recarga de 20/10) foi o primeiro registro (`origem = recarga`).
- 🔴 O token é cifrado pela `APP_KEY`: trocar a chave perde os cartões (o cliente salva de novo).
- `remoteIp`: o IP da requisição do cliente; fora dela (webhook), o da requisição corrente.

### Pendente

- [ ] Prova paga em produção da cobrança pelo token (recarga, depósito ou assinatura) — o sandbox
  provou as 4 chamadas; em produção só a ativação pela fatura foi provada (José, 20/10).
- [ ] Mensalidade da assinatura recusada no cartão: hoje o Asaas tenta de novo e marca vencida; o
  `ultimo_erro` do cartão só é gravado nas cobranças que nós disparamos.

## Log

- 2026-10-20 — Desenho escrito a pedido do dono, depois de o MP sair do código.
- 2026-10-21 — Decisões do dono registradas; desenho aprovado e construído no mesmo dia (carteira, recarga, depósito, assinatura e janela), validado claro/escuro, desktop/celular.
- 2026-10-21 — Pedido do dono: "Selecionar cartão" e "Adicionar cartão" à mão no bloco da recarga automática.
- 2026-10-21 — "Adicionar cartão" abre direto a página do Asaas (depósito mínimo no cartão, nunca abaixo de R$ 5), sem passo intermediário. Formulário de cartão próprio foi descartado pelo dono: o número passaria pelo nosso servidor (PCI) e atrairia teste de cartão roubado.
