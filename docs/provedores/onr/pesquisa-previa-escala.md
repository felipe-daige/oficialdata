---
status: em-andamento
atualizado: 2026-10-08
owner: OficialData
tags: [provedor, onr, pesquisa-previa, api, escala]
---

# Pesquisa Prévia — robustez e escala para a API

Origem: 1º pedido real pela API pública (lote 889, 2026-10-08, CNPJ da Petrobras em SP). O ONR
respondeu, o emolumento saiu, e o cliente recebeu estorno sem resultado. Ledger: [smokes](smokes.md).

## Causa medida

- **O lento é BAIXAR o resultado, não o ONR responder.** `resultado()` no robô pagina 100 linhas
  por vez, em série. `itens[]` é uma linha por (cartório, matrícula): CPF comum ≈ 330 linhas
  (4 páginas, ~80 s ponta a ponta); empresa com muitos imóveis tem dezenas de páginas. Sete
  downloads seguidos do mesmo pedido: 470–679 s cada.
- **O Laravel desiste aos 180 s** (`rpa.timeout`) e o robô não sabe: a requisição abandonada segue
  na fila e roda inteira. `rpa:pesquisa-previa-entregar` pediu de novo 16 vezes em 1 h → ~2 h de
  conta ONR ocupada, e a fila do `rpa-1` é **serial (concorrência 1) e compartilhada com TJMG,
  JUCER e PJe**.
- **A sessão do PNB vence no meio** de um download longo (`SESSAO_EXPIRADA`, cache de 1 h com
  margem de 5 min checada só no início).
- **Timeout no `pagar` volta o pedido para `CRIADO`** mesmo com o débito feito (o `PATCH` leva
  segundos; o resto era espera + download). `CRIADO` é "pendente de pagamento": um novo run do
  `ProcessarPesquisaPreviaRpaJob` pagaria de novo.
- Aos 60 min (`prazo_devolucao_minutos`) o cliente é estornado e o card vira `INDISPONIVEL`; a
  entrega só olha `EM_EMISSAO`, então o resultado pago nunca chega — e a mensagem promete que chega.
- Conta ONR da pesquisa prévia (pessoal) com ~R$ 5 depois do teste: não cobre outra pesquisa em SP.

## Plano

### Laravel (working tree)

- [x] L0 · Timeout/sem resposta no `pagar` = **pago não confirmado** (nunca `CRIADO`); a conferência decide.
- [x] L1 · Um download de resultado por pedido por vez (trava com TTL ≥ duração do download).
- [x] L2 · Timeout próprio do resultado (`rpa.onr.resultado_timeout`) e entrega fora do laço do scheduler.
- [x] L3 · Entrega depois do estorno: resultado que chega depois aparece sem custo (cumpre a mensagem).
- [x] L4 · Mensagem do `em_emissao` na API sem "pago" não confirmado, sem "tela", sem emoji.

### Robô — nó próprio `rpa-onr` (imagem delta, padrão `rpa-cjf`)

- [x] R1 · Páginas do resultado em paralelo (teto 4, `RPA_ONR_PAGINAS_PARALELAS`) e margem de 20 min na sessão de quem baixa.
- [x] R2 · Reformulado: o `pagar` do robô segue pagando, esperando e baixando (é o que dá o resultado na tela em ~80 s); o Laravel espera 240 s (`rpa.onr.pagar_timeout`, cabe no job de 300 s) e, se passar, a L0 trata como pago sem confirmação.
- [x] R3 · Nó próprio `rpa-onr` (imagem `rpa-20261008-onr-a-amd64`, `docker/rpa-onr/`) — fila serial só do ONR; Laravel roteia `/onr/*` por `RPA_ONR_BASE_URL` (vazio = `rpa-1`).
- [x] R4 · Leitura cujo cliente desistiu não executa (`seNaoAbandonada`, checado quando a vez chega). Pagamento e criação nunca são pulados.
- [x] R5 · Backoff duplicado removido.
- [x] R6 · Conta PJ no nó novo + smoke pago (pedidos 19 e 20, saldo caiu R$ 7,62 cada). 🔴 **Bloqueado por login humano**: o login por
  certificado do portal é Lacuna Web PKI (assinatura no navegador por extensão + app nativo), não
  mTLS — `autenticarPorCertificado` (2026-09-12) nunca rodou e falha com "Node is either not clickable"
  (o `#SignInButton` mora num modal aberto por `#btnCallLogin`). Protocolar exige login forte
  (gov.br ou certificado) por sessão IMPORTADA (`rpa:sessao-importar`), mantida pelo
  `rpa:sessao-manter` — o mesmo laço humano da conta pessoal hoje.

## 🔁 Retomar daqui (handoff de 2026-10-08, ~15h40 BRT)

**Produção agora:** Pesquisa Prévia sai pela **conta PJ** (`pj-a1`) no nó `rpa-onr`
(imagem `rpa-20261008-onr-c-amd64`); `.env` tem `RPA_ONR_BASE_URL=http://rpa-onr:3000` e
`RPA_ONR_CONTA=pj-a1` (config cacheado em app/worker×3/scheduler). Sessão PJ importada de login
humano (Web PKI) e mantida pelo `rpa:sessao-manter` (janela de 4 h rolante) — se cair, refazer o
login no navegador com o e-CNPJ e importar o cookie DIRETO no `rpa-onr` (`POST /onr/sessao/importar`;
o `rpa:sessao-importar` passa pelo RpaClient e iria ao nó da conta atual). Pedidos antigos da conta
pessoal (`principal`) seguem no `rpa-1` por `RpaClient::paraContaOnr`.

**Por que deu tanto erro hoje (todos com causa e correção):**

| Hora | Sintoma para o cliente | Causa | Correção |
|---|---|---|---|
| 13:54, 14:01 | "não chegou a ser pedida" | conta pessoal sem saldo; 2ª tentativa reaproveitou o pedido falho | virada para PJ; idempotência só reaproveita pedido vivo/divergente/≤24 h |
| 12:05–15:00 | API estornada, ONR "lento" | download serial de resultado grande + Laravel desistindo aos 180 s + pedidos abandonados empilhando na fila serial do `rpa-1` | nó próprio, páginas em paralelo, trava por pedido, job por pedido |
| 15:00–15:25 | (testes) download do BB nunca termina | gateway do PNB corta página aos 30 s (`400 Timeout awaiting`) | página adaptativa 100→25→10 (imagem `c`, **não provada até o fim**) |
| 14:24, 15:09, 15:20 | **"indisponível por um problema com o ONR"** | `CaixaOnr` recusava pelo saldo DERIVADO: marco de R$ 100 (30/09) − gastos = R$ −3,51; real da PJ = R$ 104,11. O derivado errou por um depósito de R$ 100 na PJ nunca registrado como marco e pelo pedido 16 (conta pessoal) descontado do caixa da PJ | marco 11 com o saldo real; **gate corrigido**: estimativa não recusa sozinha, o portal confirma (≤10 s, R$ 0) e só a leitura recusa |

**Pendências, por prioridade:**

1. ✅ **Proyeast `17644084000107` (Marvin, 15:20) entregue sem custo:** lote 896 (`creditos_cobrados`
   0, preço 0 no card), pedido 21 `PB261000037010` na PJ, R$ 7,62 do nosso caixa. Positiva: 2
   matrículas em 327 cartórios de SP, comprovante arquivado, aviso enviado pelo job de entrega.
   Micromix `21478715000124` (15:09) entregue do mesmo jeito: lote 897 (R$ 0), pedido 22
   `PB261000037189`, Negativa (nada em 327 cartórios de SP). Saiu dentro da espera de tela, então
   nenhum e-mail foi para ele. Saldo real da PJ depois: R$ 88,87.
2. ✅ **`CaixaOnr` não recusa mais por estimativa** — ver Log de progresso. Saldo real da PJ depois
   do pedido 22: R$ 88,87 (~11 Pesquisas Prévias SP). Acabando de verdade, o gate recusa
   (correto) e o cliente lê "problema com o ONR": depositar antes.
3. Prova ponta a ponta de resultado GRANDE com a imagem `c` (os testes 889/892/893 foram tirados da
   entrega: `devolvido_em` = 2026-09-01). Pedido 19 (BB) está pago e `Respondido` no ONR.
4. Protocolo `PB261000036458` "Aguardando pagamento" na conta PJ **sem linha nossa** — criado fora do
   sistema (provável navegador logado). Vence sozinho em 5 dias; não pagar.
5. API para o Marvin: plano Pro ou acordo + `api_liberada_em` + token com `consultas:pesquisa-previa-bens`.
   Depositar na PJ (R$ 104,11 ≈ 13 pesquisas SP).
6. Higiene: revogar token 7 (smoke, vence amanhã); apagar `tests/phpunit-pagamentos.xml` + banco
   `oficialdata_test_pagamentos`; fonte `pesquisa_previa_bens` está `degradado` na saúde (não bloqueia).

**Commits do dia:** `bfab90e0` `7b023589` (estorno MP) · `12914809` (e-mail diz o canal) ·
`b71f777c` (tempos na spec) · `db07e591` (L0–L4) · `1ade870a` `3928ee88` (nó `rpa-onr`, roteamento por
conta) · `18268252` (job por pedido, idempotência) · `cee894ba` `60ba2313` (sonda de status, página
adaptativa) · `91fa500c` (download não abre disjuntor).

## Log de progresso

- 2026-10-08 — Diagnóstico a partir do lote 889; plano registrado.
- 2026-10-08 — `CaixaOnr`: derivado abaixo do emolumento não recusa mais sozinho; lê o portal
  (`SaldoOnr::noPortal`, prazo `CaixaOnr::PRAZO_LEITURA_S` = 10 s, porque a leitura entra na fila
  por conta do robô e pode estar atrás de um pagamento). Leitura confirma → recusa; leitura cobre ou
  não responde → libera com `Log::warning` (sinal de que falta registrar marco). Medido em prod:
  leitura 2 s, R$ 0. Testes em `CaixaOnrBloqueiaVendaTest`. Origem: 3 recusas falsas do Marvin
  (14:24, 15:09, 15:20) com R$ 104,11 na conta.
- 2026-10-08 — L0–L4 no Laravel: pagamento sem resposta = PAGO sem confirmação (emolumento entra no
  ledger quando a origem prova); trava por pedido no download (TTL = `resultado_timeout` + 5 min);
  `resultado_timeout` 900 s; entrega em `runInBackground` com trava de 30 min; varredura parte do
  card que espera (antes `limit 25` sobre todo pedido RESPONDIDO do histórico — pedido novo sumia
  depois do 25º); entrega depois do estorno por 7 dias, busca a cada 30 min, sem estornar de novo;
  webhook da API no estorno e na entrega tardia; mensagem do card sem "pago", "tela" ou emoji.
  Testes: `PesquisaPreviaPagamentoAmbiguoTest`, `PesquisaPreviaEntregaTardiaTest`,
  `PesquisaPreviaAvisoCanalTest`.
- 2026-10-08 — Robô: nó `rpa-onr` no ar SEM tráfego (R1, R3–R5; 15 testes node no build);
  `pagar_timeout` 240 s; roteamento `/onr/*` por `RPA_ONR_BASE_URL`. Smoke grátis do login PJ por
  certificado falhou e revelou o Web PKI (R6 bloqueado por login humano).
