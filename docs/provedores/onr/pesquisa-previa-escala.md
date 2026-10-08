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

- [ ] R1 · Páginas do resultado em paralelo (concorrência limitada) e renovação de sessão por página.
- [ ] R2 · `pagar` devolve logo após o pagamento + status; download é a etapa 2.
- [ ] R3 · Fila do ONR fora do semáforo compartilhado com TJMG/JUCER/PJe.
- [ ] R4 · Requisição abandonada pelo cliente não executa (checar conexão antes de começar).
- [ ] R5 · Backoff duplicado no retry de pendura (`api()` dorme 2× o intervalo).
- [ ] R6 · Conta PJ no nó novo (vira sem recriar o `rpa-1` nem derrubar gov.br) + smoke pago.

## Log de progresso

- 2026-10-08 — Diagnóstico a partir do lote 889; plano registrado.
- 2026-10-08 — L0–L4 no Laravel: pagamento sem resposta = PAGO sem confirmação (emolumento entra no
  ledger quando a origem prova); trava por pedido no download (TTL = `resultado_timeout` + 5 min);
  `resultado_timeout` 900 s; entrega em `runInBackground` com trava de 30 min; varredura parte do
  card que espera (antes `limit 25` sobre todo pedido RESPONDIDO do histórico — pedido novo sumia
  depois do 25º); entrega depois do estorno por 7 dias, busca a cada 30 min, sem estornar de novo;
  webhook da API no estorno e na entrega tardia; mensagem do card sem "pago", "tela" ou emoji.
  Testes: `PesquisaPreviaPagamentoAmbiguoTest`, `PesquisaPreviaEntregaTardiaTest`,
  `PesquisaPreviaAvisoCanalTest`.
