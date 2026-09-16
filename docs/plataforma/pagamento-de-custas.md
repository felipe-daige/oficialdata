---
status: pendente
atualizado: 2026-09-16
owner: OficialData
tags: [plataforma, pagamento, pix, custas, emolumento, ledger, rpa]
---

# Pagar a origem — custas judiciais e guias, com dinheiro saindo antes da entrega

> 📋 **SPEC. Nada construído.** Nasce da medição do Paraná
> ([`../verticais/advocacia/certidoes-distribuicao-tjpr.md`](../verticais/advocacia/certidoes-distribuicao-tjpr.md)),
> mas o mecanismo não é do PR: **BA (DAJE) e CE (UFIRCE) pedem o mesmo**, e a spec nacional já
> previa o formato em [§6](../verticais/advocacia/certidoes-distribuicao-nacional.md).

## 1. O problema, em uma frase

Há origens em que **o pedido só existe depois do pagamento compensado**. Não é o modelo do ONR —
lá o emolumento sai de um saldo pré-pago que a InfoSimples consome por nós. Aqui somos nós que
precisamos **emitir uma guia, pagá-la e provar o pagamento** antes que o tribunal sequer aceite o
requerimento.

Isso cria uma etapa que o motor de consultas nunca teve: **dinheiro nosso saindo para um terceiro,
no meio de um job**, com latência e sem estorno possível.

## 2. As três regras que vêm prontas, e são cicatriz

Valem inteiras, herdadas do ONR/RI Digital — não são opinião:

1. **Cobrar o cliente ANTES de protocolar.** Custa de terceiro não estorna: se debitássemos depois,
   um pedido aceito e um saldo insuficiente virariam prejuízo direto.
2. **Cortesia NUNCA cobre custas.** Degrada para `custo` (repasse puro, margem 0) em
   `AcordoComercial::regra()` — e é por isso que `precoDe()`, `inclusaNoPlano()`, `precificar()` e o
   resolver de margem concordam sem repetir a lista, e **fonte de repasse nova já nasce coberta**.
   A exceção escrita por fonte continua soberana.
3. **Reconciliar antes de criar pedido novo.** Equivalente do `DUPLICATA_NA_ORIGEM`: guia emitida e
   não paga, ou paga e não usada, é dinheiro parado que precisa ser encontrado antes de gastar de
   novo.

E uma quarta, que já custou caro uma vez: **o gasto entra no ledger no mesmo ponto em que o pedido é
aceito.** `RegistroCustoProvedor::registrarEmolumento($provedor, $fonteChave, $valor, $loteId)` já
existe e já faz isso para o ONR — custas de tribunal usam o mesmo caminho, sob o caixa que elas
consomem. Sem isso, o saldo derivado congela e o alerta de caixa baixo nunca dispara
([[project-emolumento-fora-do-ledger]]).

## 3. O desenho — o trilho fica atrás de uma interface

🔴 **O que paga não pode estar grudado em quem pede.** O TJPR, a BA e o CE têm formulários,
captchas e prazos diferentes; o trilho de pagamento é o mesmo para os três, e vai mudar de banco
sem que nenhuma fonte saiba.

```
Fonte (TJPR 2º grau)          → monta a guia na origem (RPA)      → GuiaPendente {valor, pix_copia_cola, vencimento, identificador}
PagamentoOrigem (contrato)    → pagar(GuiaPendente)               → ComprovantePagamento {pago_em, e2e_id, comprovante}
  ├── PagamentoAssistido      → notifica o operador, aguarda confirmação manual
  └── PagamentoBtg            → API BTG Empresas (Pix copia e cola)
Fonte (de novo)               → submete o pedido com o código da guia + comprovante
```

**Duas implementações desde o dia um, e a troca é `.env`** — o mesmo princípio do
`CaminhoDiretoResolver`, que troca a instância sem o cliente saber por onde a certidão saiu:

| Implementação | Quando serve | Latência |
|---|---|---|
| `assistido` | hoje. O robô monta a guia e o Pix copia-e-cola; uma pessoa paga pelo app (Mercado Pago, hoje); o robô retoma | minutos a horas, no horário do operador |
| `btg` | quando a conta BTG Empresas estiver aberta. A API documenta **Pix copia e cola**, código de barras, tributos e TED, com sandbox e autorização por BTG Id | segundos |

🔴 **O Mercado Pago não entra como API, e isso foi conferido, não presumido (2026-09-16).** A API
pública do MP é de **recebimento** — Checkout/Pix e boleto como meios de *cobrar*. Não há endpoint
para pagar um Pix copia-e-cola de terceiro nem para pagar guia. O MP que já integramos continua
sendo por onde o dinheiro **entra**; por onde ele **sai** é outro assunto, e hoje é a mão de alguém.

## 4. O que não pode faltar no mecanismo

- **Idempotência por `(fonte, alvo, guia)`.** Pagar duas vezes a mesma guia é perda direta e sem
  recurso. A trava é a mesma do bloqueio de duplicata do ONR, e o `if_version`/lock vale aqui.
- **Teto de gasto configurável, que FREIA** — o molde existe em `/app/admin/mapas`, onde o teto do
  Google Maps trava a emissão em vez de só avisar ([[project-gasto-google-maps-admin]]).
- **Fan-out automático é proibido.** Cada guia paga é clique do usuário, com preço à vista.
- **Falha DEPOIS de pagar é o caso caro**, e precisa de um estado próprio: guia paga e pedido não
  protocolado é crédito na origem, não prejuízo — tem de aparecer na fila do operador, não num log.
- **Zero nunca é grátis.** Valor ausente é desconhecido, e não se registra como R$ 0,00
  ([[project-preco-onr-so-margem-percentual]]).

## 5. Gaps

| # | Gap | Como se fecha |
|---|---|---|
| 1 | A guia do TJPR gera **Pix copia-e-cola** (BR Code dinâmico) ou só QR na tela? | avançar o formulário do Funjus — gera guia não paga em nome do nosso CNPJ, ato externo que pede aval |
| 2 | O BTG exige **aprovação humana por pagamento**? | ler a doc de Pagamentos/Transferências e o fluxo de autorização do BTG Id |
| 3 | Quanto o BTG cobra por Pix de envio, e há teto por API? | idem, antes de escolher em definitivo |
| 4 | Conciliação: o **comprovante** que o tribunal aceita é o PDF do banco ou basta o código da guia? | primeiro envio real no TJPR |

## 6. Log de progresso

- **2026-09-16** — Spec aberta, a partir da medição do PR. Estabelecido: a guia do TJPR **aceita
  PIX**; o Mercado Pago **não** expõe API de pagamento (só recebimento, conferido); BTG Empresas
  documenta Pix copia e cola com sandbox. Desenho decidido: contrato único com `assistido` e `btg`,
  trocáveis por `.env`. Nada construído.
