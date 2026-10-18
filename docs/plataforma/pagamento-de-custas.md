---
status: em-andamento
atualizado: 2026-10-13
owner: OficialData
tags: [plataforma, pagamento, pix, custas, emolumento, ledger, rpa]
---

# Pagar a origem — custas judiciais e guias, com dinheiro saindo antes da entrega

> 📋 **SPEC + o que já existe em código.** ⚠️ Este doc afirmava "Nada construído" até 2026-09-17,
> quando a medição do TJBA foi conferir e achou o contrário: `App\Services\Pagamentos\` já traz
> `PagamentoOrigem`, `GuiaPendente`, `ComprovantePagamento`, `PagamentoAssistido`,
> `PagamentoOrigemResolver` (com o teto diário que FREIA) e `PagamentoRecusado`, mais 3 arquivos de
> teste. O que falta é o trilho `btg` e os consumidores.
>
> Nasce da medição do Paraná
> ([`../verticais/advocacia/certidoes-distribuicao-tjpr.md`](../verticais/advocacia/certidoes-distribuicao-tjpr.md)),
> mas o mecanismo não é do PR: **o CE (UFIRCE) pede o mesmo**, e a spec nacional já previa o
> formato em [§6](../verticais/advocacia/certidoes-distribuicao-nacional.md).
>
> 🔴 **A BA SAIU da lista de consumidores em 2026-09-17.** Ela era o caso que motivava a urgência
> deste trilho; medida, não cobra nada — o portal novo emite sem custas e o DAJE é código morto lá.
> Ficha: [`../verticais/advocacia/certidoes-distribuicao-tjba.md`](../verticais/advocacia/certidoes-distribuicao-tjba.md).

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

🔴 **O que paga não pode estar grudado em quem pede.** O TJPR e o CE têm formulários, captchas e
prazos diferentes; o trilho de pagamento é o mesmo para os dois, e vai mudar de banco sem que
nenhuma fonte saiba.

```
Fonte (TJPR 2º grau)          → monta a guia na origem (RPA)      → GuiaPendente {valor, linha_digitavel | pix_copia_cola, vencimento, identificador}
PagamentoOrigem (contrato)    → pagar(GuiaPendente)               → ComprovantePagamento {pago_em, e2e_id, comprovante}
  ├── PagamentoAssistido      → notifica o operador, aguarda confirmação manual
  └── PagamentoBtg            → API BTG Empresas (código de barras no PR; Pix onde a origem oferecer)
Fonte (de novo)               → submete o pedido com o código da guia + comprovante
```

**Duas implementações desde o dia um, e a troca é `.env`** — o mesmo princípio do
`CaminhoDiretoResolver`, que troca a instância sem o cliente saber por onde a certidão saiu:

| Implementação | Quando serve | Latência |
|---|---|---|
| `assistido` | hoje. O robô monta a guia e entrega o meio de pagamento que a origem deu (no PR, a **linha digitável**); uma pessoa paga pelo app (Mercado Pago, hoje); o robô retoma | minutos a horas, no horário do operador |
| `btg` | quando a conta BTG Empresas estiver aberta. 🔴 Para o PR a chamada é **pagamento por código de barras**, não Pix — ver §3.1 | 1 dia útil (compensação de boleto) |

### 3.1 🔴 O PR paga por BOLETO, não por PIX — corrigido em 2026-09-16

A primeira versão desta spec dizia que a guia do TJPR aceitava PIX, e por isso o trilho seria "PIX de
envio, liquidação em segundos". **Estava errado, e a medição derrubou.** A frase *"Para pagamento via
PIX não será aceito valor a maior"* vive no formulário de emissão e fala do pagamento no banco — não
do documento. A guia emitida é **boleto da Caixa (104) em favor do FUNREJUS**, com linha digitável e
código de barras, vencimento de 3 dias. O PDF foi lido com `pdftotext` e `pdfimages`: zero "pix",
zero QR. Detalhe e números em
[`../verticais/advocacia/certidoes-distribuicao-tjpr.md`](../verticais/advocacia/certidoes-distribuicao-tjpr.md) §4.1.

O que muda aqui:

- **A chamada do `btg` é pagamento por código de barras**, não Pix copia-e-cola. O BTG expõe as duas,
  mas são contratos diferentes.
- **Some a liquidação em segundos.** Boleto compensa em até 1 dia útil, e a guia vence em 3 dias — a
  janela para pagar é curta, e um pedido que espere aprovação humana pode perdê-la.
- 🔴 **`GuiaPendente` precisa carregar `linhaDigitavel`**, e a fila do operador precisa MOSTRÁ-LA. No
  PR o `pixCopiaCola` é sempre nulo; uma fila que só exiba PIX entrega um item impagável.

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

## 4.1 🔴 Bug vivo: a fila do operador não recebe a linha digitável

`PagamentoAssistido::pagar()` grava na pendência `pix_copia_cola`, `origem`, `valor` e `vencimento` —
e **não grava `linhaDigitavel`**, que o `GuiaPendente` carrega. É exatamente a falha que a §3.1 deste
doc previu por escrito: *"uma fila que só exiba PIX entrega um item impagável"*. A guia do TJPR é
boleto puro, com `pixCopiaCola` sempre nulo — o operador receberia um item sem como pagá-lo.

Achado em 2026-09-17, durante a medição do TJBA. **Não morde ninguém hoje** (nenhuma fonte consome o
trilho ainda), e por isso não foi corrigido junto: a correção pede a fila do operador na mesma
passada. Registrado em `docs/backlog.md`.

## 4.2 ✅ ~~Bug vivo #2~~: a tabela da fila NÃO tinha as colunas que o código grava — CORRIGIDO

Achado em 2026-09-18, ao registrar uma pendência de admin pela primeira vez.
`PagamentoAssistido::pagar()` grava `chave` e `dados` em `admin_pendencias`, e **produção não tem
nenhuma das duas** — a migration `2026_06_30_000000_create_admin_pendencias_table.php` as declara,
mas o ALTER nunca foi aplicado. O primeiro pagamento assistido real morreria em
`SQLSTATE[42703]: Undefined column`.

Há uma terceira divergência na mesma tabela: `criado_por` é **NOT NULL** em produção enquanto a
migration o declara `nullable()` — e o `PagamentoAssistido` não o informa.

**O ALTER que produção precisa:**

```sql
ALTER TABLE admin_pendencias ADD COLUMN chave varchar(120) NULL;
ALTER TABLE admin_pendencias ADD CONSTRAINT admin_pendencias_chave_unique UNIQUE (chave);
ALTER TABLE admin_pendencias ADD COLUMN dados jsonb NULL;
ALTER TABLE admin_pendencias ALTER COLUMN criado_por DROP NOT NULL;
```

✅ **APLICADO em 2026-09-18**, a pedido do Felipe, numa transação única, depois de backup da
tabela (23 linhas, conferidas contra o dump) fora do git. As 23 linhas sobreviveram.

**Provado contra o banco de produção, dentro de transação com ROLLBACK** (para não deixar pendência
falsa na fila do operador): duas chamadas a `pagar()` com a mesma guia criam **uma** linha só — a
trava anti-duplicata existe agora —, e depois de o operador marcar `resolvido_em` a terceira chamada
devolve o `ComprovantePagamento`. Antes do ALTER, a primeira chamada morreria em `Undefined column`.

⚠️ A §4.1 (linha digitável fora da fila) **continua aberta** — esta correção é de schema, não dela.

## 5. Gaps

| # | Gap | Como se fecha |
|---|---|---|
| ~~1~~ | ~~A guia do TJPR gera Pix copia-e-cola?~~ | ✅ **FECHADO 2026-09-16: não gera.** Boleto CEF/FUNREJUS, linha digitável, vencimento 3 dias (§3.1) |
| 2 | O BTG exige **aprovação humana por pagamento**? | ler a doc de Pagamentos/Transferências e o fluxo de autorização do BTG Id |
| 3 | Quanto o BTG cobra por **pagamento de boleto** por API, e há teto? | idem, antes de escolher em definitivo |
| 4 | Conciliação: o **comprovante** que o tribunal aceita é o PDF do banco ou basta o código da guia? | primeiro envio real no TJPR |

## 6. Log de progresso

- **2026-09-16** — Spec aberta, a partir da medição do PR. Estabelecido: o Mercado Pago **não**
  expõe API de pagamento (só recebimento, conferido); BTG Empresas documenta pagamento por código de
  barras e Pix, com sandbox. Desenho decidido: contrato único com `assistido` e `btg`, trocáveis por
  `.env`. ⚠️ Esta entrada afirmava que a guia do TJPR aceitava PIX — **desmentido na mesma tarde**,
  ver abaixo.

- **2026-09-16 (tarde)** — 🔴 Corrigida a afirmação de que a guia do PR aceitaria PIX: **não aceita**,
  é boleto CEF/FUNREJUS (§3.1). O trilho automatizável passa a ser pagamento por código de barras, e
  a fila do operador tem de exibir a linha digitável.

## Log de manutenção

- 2026-10-13 — `PagamentoAssistido` agora grava também `dados.linha_digitavel`; boleto sem Pix preservado na pendência, repetição não duplica nem confirma pagamento. Nove testes/21 asserções aprovados. Consumidor TJGO e pagamento bancário automático não entregues por esta correção.
