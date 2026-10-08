---
status: em-andamento
atualizado: 2026-08-23
owner: OficialData
tags: [rpa, onr, pesquisa-previa, arquitetura, fila]
---

# Pesquisa Prévia do ONR — arquitetura de consumo

Como a Busca de Bens acha **imóvel pelo CPF/CNPJ do titular**, e como o dinheiro que isso custa é
protegido. Esta camada será comercializada como API, então o desenho vale por si — não é um script
que virou produto.

## O problema, em uma frase

É a única fonte do catálogo que **debita dinheiro NOSSO no ato** (emolumento do saldo pré-pago no
ONR, sem estorno depois do fato), num portal que já provou ser instável: em 2026-08-19 ele
respondeu erro **com o dinheiro debitado** e, em outro pedido, **cobrou sem entregar o serviço**.

Tudo abaixo existe por causa disso.

## O caminho de um pedido

```
requisição web / motor de consultas
        │  (milissegundos — nunca fala com o portal)
        ▼
PesquisaPreviaService::enfileirar()
        │  grava a LINHA (idempotency_key) + dispatch na fila `rpa`
        ▼
fila `rpa`  ──  WithoutOverlapping por CONTA  ──  serial de verdade
        ▼
ProcessarPesquisaPreviaRpaJob
        │  1. podeProtocolar(): trava · disjuntor · saldo reservado
        │  2. protocolar()  → POST /onr/pnb/criar   (GRÁTIS, grava os 3 ids)
        │  3. pagar()       → POST /onr/pnb/pagar   (DEBITA)
        ▼
container RPA  ──  mutex por conta + 1 browser/1 aba  ──  portal do ONR
        ▲
        │  rpa:reconciliar (9h/16h, só leitura) confere cobrança × listagem
```

## As sete defesas, e o incidente que originou cada uma

| Defesa | Onde | Por quê (medido) |
|---|---|---|
| **Fila serial por conta** | `ProcessarPesquisaPreviaRpaJob` + mutex no container | A sessão do portal é ÚNICA por conta: dois pedidos em paralelo se atropelam no meio de um ato pago |
| **Idempotência** | `idempotency_key` UNIQUE | Clique duplo / retry de worker viravam **dois emolumentos** pelo mesmo trabalho |
| **Linha antes do dinheiro** | `pesquisa_previa_pedidos` | Os ids só existiam no retorno da chamada; um erro no pagamento os levava junto (R$ 15,24 perdidos assim) |
| **`tries = 1`, sem retry cego** | job | Repetir protocola de novo e paga de novo. Recuperação é reconciliação, nunca fila |
| **Saldo como recurso reservado** | `SaldoOnr` | Dez pedidos leem "R$ 99" e todos concluem que cabem — é assim que estoura caixa pré-pago |
| **Disjuntor da origem** | `RpaDisponibilidade`, alimentado pelo `RpaClient::chamar()` | Portal caiu 2x na mesma noite; sem disjuntor cada pedido repete o ciclo caro e entope a fila. Em 2026-08-22 caiu **sem página de manutenção** (só timeout) e o disjuntor não viu: a fonte seguiu à venda com a origem morta. Hoje `FONTE_EM_MANUTENCAO` abre na 1ª (é declaração deles) e `TIMEOUT` na 2ª seguida; qualquer resposta boa fecha. Como quem registra é a porta única do container, a resolução é a do tráfego que já existe (`rpa:sessao-manter`, horário) e não a do canário (diário) |
| **Prova de débito = queda de saldo** | `pagarComSaldo` + coluna `saldo_antes/depois` | O portal devolveu `422 "Falha ao atualizar saldo"` **com o dinheiro debitado**. Confiar no status paga duas vezes |

## Estados da linha

`enfileirado` → `criado` → `pago` → `respondido` \| `vazio`

Fora do trilho: `falha` (erro sem dinheiro fora) e **`divergente`** — dinheiro fora e a origem não
confirma. `divergente` **nunca** volta para a fila: sai da varredura, vira chamado no ONR, e no
motor responde `fatal` (que estorna o cliente). Voltou do chamado? `rpa:reconciliar --divergentes`.

## Escalar

- **Mais volume na mesma conta**: nada a fazer. A fila absorve; o gargalo é a origem (~1 min/pedido).
- **Mais throughput**: somar contas do ONR. A chave do lock é a conta (`rpa:conta:{conta}`) e a
  coluna `conta` já existe — duas contas são dois trilhos paralelos, sem tocar em código.
- **Mais UFs no mesmo alvo**: cada UF é um pedido e uma cobrança. O preço varia **16x** (SP R$ 7,62
  × RJ R$ 122,39), então orçar por UF é requisito de margem, não zelo.

## No catálogo

`PesquisaPreviaBensFonte` (`pesquisa_previa_bens`), provider `rpa_onr`, esfera `cartorio`.
Preço **dinâmico**: emolumento da UF × (1 + margem% do TIER de quem compra). UF sem emolumento
medido não é vendida — inclusive **MA, que a origem devolve como R$ 0,00**: zero não é grátis, é
desconhecido.

🔴 **A margem deixou de ser fixa em 2026-08-21.** Era `rpa.onr.margem_venda` (1.6 = 60% flat, config
removido); virou `margem_onr_pct`, capability por `SubscriptionPlan` (mesmo mecanismo do
`desconto_pct`, mas eixo PRÓPRIO — nunca reusar `EntitlementService::descontoPercentual()` aqui,
que é proibido em fonte de repasse por desenho). Escada: Corporativo (R$3.000/mês) 5% · Escritório
(R$1.200) 10% · Equipe (R$799) 15% · demais planos 25%. Editável em `/app/admin/planos` (campo
"Margem ONR"), sem deploy. Resolvido por `App\Support\Consultas\MargemOnrResolver`, que também
precifica `RegistradoresMatriculaFonte`/`RegistradoresCertidaoFonte` (RI Digital — mesma fórmula,
com `custo_api_repasse_cartorio` embutido na base antes da margem). Arredondamento pra cima
continua no passo global `arredondamento_repasse_cartorio` (`/app/admin/comercial`, default R$1).

O provider **enfileira e responde `retry`**; não segura o worker do motor por um minuto nem fala com
o portal em paralelo. `FonteNaoIdempotente` mantém a fonte fora do reteste automático.

Resultado sai como **`INDICIO`**, nunca titularidade confirmada: a prévia diz que o documento
aparece na matrícula, não a que título. Quem confirma é a Pesquisa Qualificada.

### O aviso ao cliente é parte do produto (2026-08-21)

A leitura errada é "o alvo tem N imóveis", e ela custa nos dois sentidos: penhorar bem que não é do
devedor, ou desmentir uma pessoa que sabe o que tem no nome. Caso que originou: **lote 353** — 18
matrículas no RI de Dourados para uma senhora com um imóvel. As duas coisas são verdadeiras.

A causa é legal, não é defeito da origem. A busca lê o **Indicador Pessoal** (Livro nº 5), que a
Lei 6.015/73, art. 180 define como "o repositório dos nomes de todas as pessoas que, individual ou
coletivamente, **ativa ou passivamente**, direta ou indiretamente, figurarem nos demais livros". É
índice de nomes, não cadastro de donos — o nome entra na compra e **não sai na venda**. O próprio
ONR publica a ressalva: "não significa que essa pessoa seja o atual proprietário do imóvel [...]
podendo ser ele proprietário, ou apenas ex-proprietário, fiador, usufrutuário, locador".

Some-se que **o retorno não tem data de ato**: `itens[]` traz só `uf, cartorio, cns, matricula,
gerou_ocorrencias, acervo_incompleto, indisponivel`. Não há como distinguir apontamento de 1980 de
apontamento de ontem, e a data impressa no relatório é a da PESQUISA.

Por isso o aviso vive em quatro lugares, todos em destaque e não no rodapé: `mensagem` da fonte,
nota azul do card (`NOTA_FONTE_DADOS['pesquisa_previa_bens']`), um bloco logo abaixo do veredito no
comprovante e — na tela — o **alerta de interpretação** descrito abaixo. A saída indicada é
**Pesquisa Qualificada** (direitos ainda vigentes, até 5 dias úteis, registros a partir de
01/01/1976) ou certidão de inteiro teor.

#### O alerta no topo do card (2026-08-21, segunda passagem)

A nota azul resolvia o conteúdo e não resolvia a ordem de leitura: ela mora no RODAPÉ do card, e a
conclusão "18 imóveis" se forma na primeira olhada, em cima, ao lado de "Ocorrência: Sim". O aviso
subiu para antes de qualquer número, com forma própria:

- fonte única em `ResultadoDetalhePresenter::ALERTA_INTERPRETACAO`, exposta em todo bloco como
  `alerta_interpretacao` (null fora da Pesquisa Prévia);
- **fechado custa 74 px** (1440 px) / 135 px (390 px): faixa âmbar, ícone, título em negrito e um
  resumo de duas linhas. Foi assim que o "sem poluir a tela" e o "com todos os detalhes" couberam
  juntos;
- **aberto** (326 px / 713 px) mostra os oito papéis possíveis como etiquetas, três blocos curtos
  (base legal do Livro nº 5, ausência de data de ato, "muitas matrículas para um imóvel é normal") e
  a saída em caixa verde;
- o toggle usa `nextElementSibling`, não `id`: o partial repete por participante e por fonte, e id
  colidindo abriria o detalhe do card errado.

Como consequência, na TELA a nota azul e a `mensagem` deixaram de repetir o mesmo parágrafo: o
blade esconde a nota quando há alerta, e a `mensagem` da fonte encurtou para uma frase de ATENÇÃO
auto-suficiente (ela continua inteira no PDF do lote, na API e no e-mail, onde não existe "abrir").
Os dois resultados já gravados (1240, 1242) foram reescritos só no campo `mensagem`, sem nenhuma
chamada nova ao ONR.

### Duas afirmações falsas que saíram do produto na mesma passagem

1. **Alcance inflado.** Contávamos LINHA como cartório, e a serventia que acha volta uma vez por
   matrícula. Lote 353: anunciávamos 76 cartórios; o relatório oficial do ONR arquivado no mesmo
   pedido imprime **59**. `cobertura.cartorios_consultados` agora conta serventia distinta (chave:
   CNS, com o nome como reserva) e bate com o documento. `linhas_na_origem` guarda a contagem crua,
   que é contra o que `leitura_parcial` se confere.
2. **Procedência do nome.** O comprovante dizia "obtido da base do CNJ pelo documento" sempre que
   `nome_digitado_manualmente` era falso — e esse campo sai **hardcoded `false`** no nosso RPA
   (`docker/rpa/src/onr/pnb.js`). Pior: o ONR devolve no resultado exatamente o nome que mandamos
   (lote 351: enviamos "Joao Salomão", voltou idêntico, sem normalizar o acento). O documento
   carimbava origem oficial num eco do nosso input, e quem conferia o pedido pelo nome ficava sem
   defesa contra um CPF trocado. **A única chave da busca é o CPF/CNPJ.**

### A entrega tardia também entrega documento (2026-09-04)

`rpa:pesquisa-previa-entregar` (a cada minuto) fecha o serviço de quem passou dos 3 minutos de
espera de tela. Ela projetava o resultado no card e **parava aí**: o comprovante era montado só no
caminho síncrono, dentro do `ProcessarConsultaJob`. Quem esperou MAIS recebia o resultado sem peça
nenhuma — tendo pago o emolumento do ONR. O desfecho de quem esperou mais era o pior.

`ComprovantePesquisaPreviaService::garantir()` é o pedaço comum, chamado agora pelos dois caminhos:
lê os números oficiais do ONR (~1 s, best-effort), grava `origem_estatisticas` / `origem_recibo`,
arquiva o comprovante sintético e despacha `ImprimirComprovantePesquisaPreviaJob` quando houve
ocorrência (sem achado o ONR não emite relatório).

O aviso (`PesquisaPreviaProntaNotification`) deixou de ser "chegou, clique para ver" — que obrigava
a abrir o sistema para descobrir a única coisa que importa. Ele carrega o desfecho: cartão com o
número de imóveis (ou "Nada consta"), ficha da busca, **alcance** (é o que dá valor a uma negativa),
lista dos imóveis achados (teto de 10; o resto está no PDF), o carimbo de **indício ≠ propriedade**
quando houve achado, o aviso de resultado provisório quando a origem ainda retenta — e o
**comprovante anexo** (só PDF, teto de 15 MB).

## O que ainda falta para abertura automática

1. ✅ **Prova ponta a ponta fechada em 2026-08-19:** pedido de SP pago (R$ 7,62), respondido em
   ~1 minuto e devolvendo a matrícula 173267; lotes posteriores confirmaram a leitura pela API.
2. **Dois pedidos em aberto** com o ONR (R$ 15,24): caso de chamado, não de código.
3. **PDFs** (Relatório Impresso + Recibo): endpoints não medidos.
4. **Cobrança do cliente só depois do parse** — a origem já mostrou tirar dinheiro sem entregar.
5. **Certificado A1**: enquanto a sessão depender de humano colando cURL a cada 4 h, é operação
   assistida, não produção.
