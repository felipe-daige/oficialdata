---
status: concluido
atualizado: 2026-08-03
owner: OficialData
tags: [produtos, monitoramento-processos, espera-fora-do-modal]
---

# A espera sai do modal

> **Status:** código entregue 2026-08-01; **F6 (etapas da linha de base + fim do spinner eterno)
> e F7 (cobrar antes de consultar) entregues 2026-08-03** — 32 testes verdes no arquivo,
> screenshots das 6 cenas conferidas
> **Tela:** `/app/processos`, `/app/processos/{id}`
> **Spec-mãe:** [`README.md`](README.md) · irmã: [`busca-por-documento.md`](busca-por-documento.md)

## Problema

Os dois botões da `/app/processos` — **Buscar por CPF/CNPJ** e **Monitorar processo** — terminam
prendendo o usuário num modal que não sabe dizer quando acaba.

**Busca por documento.** O modal dispara a consulta paga e fica em `Consultando o tribunal…`,
batendo em `/app/processos/busca/{loteId}` a cada 2,5s até 48 tentativas (`esperarLote`,
`public/js/processos.js`). São dois minutos de refém, e o único jeito de sair é fechar — o que
parece perder o dinheiro que acabou de sair do saldo. Não perde: `ProcessarConsultaJob` grava os
processos no acervo e o lote fica no histórico. Mas o usuário não tem como saber disso.

**Monitorar processo.** Aqui nem existe espera — existe silêncio. `ativar()` não faz chamada
externa nenhuma: grava `proxima_varredura_em = now()` e o JS dá `window.location.reload()`. O
usuário cai numa lista onde o processo recém-assinado tem timeline **vazia**, sem uma linha
explicando por quê. E o comentário do serviço promete "primeira varredura imediata" que o código
não entrega: `now()` só marca o processo para o **próximo tick horário** do scheduler
(`monitoramento:varrer-processos` é `hourly`). A linha de base pode levar 60 minutos.

O denominador comum: **o modal decide e também espera.** Espera não cabe em modal — modal não
sobrevive a reload, não tem URL, e some junto com a aba.

## O que muda

Uma gramática só para os dois botões: **o modal decide, a tela de destino mostra o progresso, o
estado mora na URL.**

```
Buscar por CPF/CNPJ    →  modal fecha ao receber o lote_id
                       →  /app/processos?alvo=cliente:12&lote=987   (banner + poll aqui)

Monitorar processo     →  modal fecha ao receber o processo_id
                       →  /app/processos/{id}                        (banner + poll aqui)
```

Nada de `window.location.reload()` e nada de `alert()`.

### Por que não mandar a busca para a tela de lote

A tela padrão de resultado (`/app/consulta/lote/{id}`) já tem SSE, throttle e retry de pendentes —
seria a reciclagem óbvia. Mas o **entregável da busca não é o resultado da fonte**, é a escolha de
quais processos monitorar, e isso só existe na `/app/processos?alvo=`: seleção múltipla, faixa de
preço resultante, `monitorar-lote`. Mandar o usuário para o lote é um desvio que ele precisa
desfazer, numa tela que apresenta relação processual como bloco de fonte, não como lista
selecionável.

O que a tela de lote tem de exclusivo — comprovante e retry — vira **link** no banner, não código
portado.

### A primeira varredura precisa ser imediata de verdade

Portar o padrão de espera para o "Monitorar processo" sem mexer no motor daria um banner que faz
poll por uma hora. A causa é o scheduler horário, então a correção é lá: `ativar()` e
`ativarVarios()` despacham `VarrerProcessosJob` (fila `database`, worker existente), que chama a
mesma `VarreduraProcessos::executar()` do comando. A espera passa a ser de segundos e o comentário
do serviço deixa de mentir.

## Decisões que não são óbvias

### Um job para a coleção inteira, nunca um job por processo

`VarreduraProcessos::agrupar()` junta os processos por parte e emite **uma chamada por documento,
cobrindo até 25 processos**. É a alavanca de margem do produto inteiro. Despachar um job por
processo destruiria o agrupamento: o lote de 25 vindo da busca — exatamente o caso em que a
economia importa — viraria 25 chamadas pagas em vez de 1.

### Varredura imediata só para processo SEM movimentação

O lote que vem da busca acabou de ser trazido pela consulta paga, e `ProcessarConsultaJob` já
gravou `processos` **e** `processo_movimentacoes` (`FonteProcessual` →
`PersistenciaProcessos::gravar`). Despachar varredura logo depois seria pagar de novo pelo dado que
chegou há segundos.

A regra que separa os dois casos sem precisar saber de onde veio o clique: o job inicia o ciclo de
todos, mas **só consulta quem tem zero movimentações**. Processo colado por CNJ precisa da linha de
base; processo vindo da busca já veio com as 5 últimas e agenda a próxima leitura sem repetir a
chamada.

### O poll não reagenda nada, e não custa

`GET /app/processos/{id}/status` lê `ultima_verificacao_em` e a contagem de movimentações do banco.
Zero chamada externa — pela mesma razão que `statusBusca` lê `tem_mais_paginas` do resultado
persistido: **a pergunta "já chegou?" não pode custar dinheiro.**

### Sem risco de chamada dobrada com o scheduler

`varrerGrupo()` fecha chamando `agendarProxima()` para cada processo do grupo, e a fonte fora do ar
adia com `proxima_varredura_em = now()->addDay()`. Em qualquer desfecho o processo sai da janela de
vencidos, então o `hourly` não repete o que o job acabou de fazer.

### O timeout deixa de ser um conceito

`esperarLote` desiste em 2 min porque prender a tela é pior que devolver o controle. Com o
progresso na página de destino não há o que desistir: a página é útil desde o primeiro segundo, e o
banner simplesmente troca de texto ("ainda coletando — volte quando quiser") em vez de sumir e
deixar o usuário sem explicação.

### O aviso de continuação ganha lugar

`statusBusca` já devolve `tem_mais_paginas`, e a tela recortada ainda não exibe — é a pendência
aberta em [`busca-por-documento.md`](busca-por-documento.md). Com o poll morando na listagem, o
aviso tem onde nascer: o mesmo banner que está falando da busca é quem diz que a relação continua
na página 2. Carteira com mais de 25 processos no mesmo tribunal é justamente a que mais vale.

### O abatimento sai do `alert()`

`Devolvemos R$ X,XX da busca ao seu saldo` é a confirmação de uma promessa feita na tela de busca —
o usuário precisa **conferir** que aconteceu. Num `alert()` nativo ele fecha e não sobra rastro,
além de não ser DANFE. Vira linha do banner, que persiste na página.

## Fases

- [x] **F1 — Varredura imediata.** `app/Jobs/VarrerProcessosJob.php` (fila `database`); `ativar()` e
  `ativarVarios()` despacham **uma vez, com a coleção**; o job cobra todos e só varre processos com
  zero movimentações.
- [x] **F2 — Status grátis.** `GET /app/processos/{id}/status` e `GET /app/processos/status?ids=`
  (`statusLinhaDeBase`, contagem de movimentações + `ultima_verificacao_em`), com escopo do dono.
- [x] **F3 — Banner compartilhado.** `_banner-progresso.blade.php`, usada pela listagem (busca,
  lendo `?lote=`) e por `show.blade.php` (linha de base), com `tem_mais_paginas` e o abatimento.
- [x] **F4 — JS.** Modal fecha e navega; `esperarLote`, os três `window.location.reload()` e os
  `alert()` removidos; poll no destino; `irPara()` usa o SPA quando existe.
- [x] **F5 — Testes + verificação visual.** 18 testes; screenshots da listagem com `?lote=` e do
  detalhe coletando a linha de base.
- [x] **F6 — A espera do MONITORAMENTO ganha etapas e sabe terminar** (2026-08-03).
  `app/Services/Monitoramento/ProgressoVarredura.php` (novo) emite as 3 etapas em
  `varredura:{user}:{processo}`; `statusLinhaDeBase` devolve `etapas` + `progresso`; o banner usa a
  MESMA strip da busca; `.hidden` no spinner trocado por `style.display`.
- [x] **F8 — a cobrança não pode pendurar a espera nem reservar mês não pago** (2026-08-03).
  Revisão da F7: `deduct()` saiu de dentro da transação do lock (a reserva de `cobrado_ate` é que
  garante a idempotência), e todo desfecho da porta de cobrança — `SEM_COBERTURA`, `INATIVO` e
  processo que já chegou com histórico — passa a emitir estado terminal no `ProgressoVarredura`.
- [x] **F7 — cobrar antes de consultar, sem esperar o scheduler** (2026-08-03).
  `CobrancaMonitoramento` virou a fronteira única de `/app/processos` e `/app/vigilancia`: o job
  imediato confirma o primeiro ciclo e só então chama o tribunal. Trava da assinatura +
  `cobrado_ate` tornam job × scheduler idempotentes. Tribunal indisponível não renova; dia
  indisponível dentro de ciclo pago é devolvido no vencimento; `--dry-run` sai antes do débito.

### Detalhes que só apareceram na implementação

- **`border-t-gray-700` não existe no CSS compilado.** O spinner virava um anel cinza parado —
  falha silenciosa de classe Tailwind inédita. Cor da borda foi para `style` inline.
- **A fila de teste é `sync`.** `Bus::fake([VarrerProcessosJob::class])` entrou no `beforeEach` dos
  4 arquivos que chamam `ativar()`: sem isso a varredura rodaria inline e um teste de ativação
  faria a chamada paga. Só este job é falsificado — o `Bus::batch` da consulta continua real.
- **Uma recarga, não um loop.** Fechado o lote, a tabela precisa reaparecer com a relação, e o poll
  recarregaria a cada passada seguinte. A marca `proc-busca-{lote}` no `sessionStorage` é o que
  limita a uma. O desfecho de ativação (abatimento, falhas) atravessa pela mesma via
  (`proc-aviso`), porque a recarga levaria junto qualquer aviso pintado antes dela.
- **Banner escondido não tem `data-lote`/`data-ids`.** Os atributos são o gatilho do poll; emiti-los
  sempre faria a tela perguntar "já chegou?" a cada 2,5s sem ter espera nenhuma.

### O spinner cego virou strip por tribunal

Primeira versão entregou a espera com um spinner e uma frase fixa. Errado pelo mesmo motivo que o
modal era: **um spinner não distingue "consultando o 2º de 3" de "travado"**. A busca pode marcar
vários tribunais, cada chamada leva segundos (throttle de 1 req/s, mais a lentidão do órgão), e o
usuário ficava olhando uma animação por tempo indeterminado sem saber se algo acontecia.

O dado já existia e ninguém lia: `ProcessarConsultaJob` emite `progresso:{user}:{tab}` com
`fonte_nome`, `fonte_indice`, `fonte_total`, `progresso` e o aviso de origem lenta — é o mesmo cache
que alimenta a tela de consulta. `statusBusca` passou a devolvê-lo junto com `fontes` (os rótulos de
`fontes_selecionadas`), e o banner ganhou barra + um badge por tribunal (✓ pronto · • em curso ·
cinza aguardando).

- **A lista de badges vem do LOTE, não da tela.** `fontes_selecionadas` é o que foi de fato cobrado;
  listar o que o frontend achou que marcou faria a strip prometer consulta que ninguém pagou.
- **O `tab_id` viaja na URL** (`&tab=`), como o lote. Sem ele, uma recarga no meio da busca deixaria
  a tela sem saber em que tribunal a consulta está — e a espera voltaria a ser cega.
- **O tab não é chave de leitura livre.** A chave de cache é `progresso:{user_id}:{tab}` com o
  `user_id` do autenticado, e o formato do tab é validado; tab de terceiro não lê nada.
- **Poll, não SSE.** O banner já pergunta "acabou?" a cada ciclo; abrir uma segunda conexão para o
  mesmo cache seria dois canais com dois ciclos de vida para errar. O intervalo da busca caiu para
  1,5s porque agora move uma strip — a 2,5s um tribunal que responde em 3s piscaria direto de
  "aguardando" para "pronto". Continua leitura de banco + cache, sem chamada externa.
- **Badge com cor inline.** Classe Tailwind de cor para fundo de badge não renderiza em todo browser
  (a v4 compila para `oklch()`) — regra dura do design system.

### Depois do split painel × acervo

A tela foi partida em `/app/processos` (painel) e `/app/processos/acervo` (listagem) por
[`acervo-por-cliente.md`](acervo-por-cliente.md) enquanto esta task rodava. Duas consequências:

- **A espera da busca mora no ACERVO, não no painel.** O painel não lista processo; anunciar
  "buscando processos" ali prometeria um desfecho que aquela tela nunca mostra, e o poll
  recarregaria uma página que ia continuar igual. O `include` do banner saiu do
  `index.blade.php`; `loteBusca` segue em `dadosComuns()` porque quem consome é o acervo.
- **O recibo da ação e o estado da espera disputavam o mesmo banner.** Depois de `monitorar-lote` a
  tela recarrega com o `?lote=` ainda na URL: `mostrarAvisoGuardado()` pintava
  "25 processos monitorados" e, um fetch depois, o poll do lote sobrescrevia com
  "25 processos encontrados. Selecione os que quer acompanhar" — instrução vencida por cima do
  recibo, mandando o usuário refazer o que acabou de fazer. Duas travas: `avisoFixado` concatena o
  recibo em todo repinte (o "Devolvemos R$ 15,00" não pode sumir antes de alguém ler), e o
  acompanhamento do lote **não inicia** quando há aviso guardado — ter aviso significa que a
  relação já foi usada.

## Testes

`tests/Feature/Monitoramento/EsperaForaDoModalTest.php`:

- varredura imediata é despachada para processo sem movimentação;
- **não** é despachada para processo que já veio com movimentações da busca;
- lote de N processos da mesma parte despacha **1** job, não N;
- `status` responde com escopo do dono (processo de outra conta = 404);
- `status` não dispara chamada externa;
- `index` com `?lote=` renderiza o banner; sem `?lote=`, não.

Verificação de interface: screenshot da listagem com banner ativo, do detalhe coletando linha de
base, e do banner de abatimento.

## F6 — depois do go-live: a espera do monitoramento (2026-08-03)

Dois relatos do Felipe sobre a MESMA tela, os dois logo depois de **pagar**:

> "o spinner que carrega ali precisa ser melhorada, precisa daquelas etapas e fases durante o
> processamento igual você faz na consulta de CPF/CNPJ"
> "o usuário fica parado olhando e não sabe o progresso"
> "após acabar o processamento, o spinner não sumiu sozinho, precisei dar F5"

A strip por tribunal tinha sido entregue **só para a busca**. A linha de base — a espera que vem
logo depois de o dinheiro sair — continuou spinner cego, e ainda por cima não sabia terminar.

### O progresso da varredura não existia; agora existe

A busca podia ler `progresso:{user}:{tab}` porque o `ProcessarConsultaJob` já emitia. A varredura
não emitia nada. `ProgressoVarredura` é esse dado, com a gramática de etapas do resto do produto —
etapa 1 emitida na DECISÃO, antes de qualquer chamada externa:

| # | Etapa | Quem emite |
|---|---|---|
| 1 | `Assinatura confirmada` | `MonitorarProcessoService` (ativar/ativarVarios), junto do dispatch |
| 2 | `Consultando {TJSP · 1º grau}` | `VarreduraProcessos::varrerGrupo`, antes da chamada paga |
| 3 | `Registrando movimentações` | idem, depois de a origem responder |

- **Emitir da `VarreduraProcessos`, não do job**, é o que permite dizer QUAL tribunal: quem resolve
  a fonte é o serviço; o job só entrega ids.
- **Sigla, não slug** (`TJSP · 1º grau`, via `TribunalCnj::sigla`): quem espera é advogado, e
  `tjsp_processos_1grau` não é nome de tribunal. O grau entra porque muda o acervo e a cobrança.
- **Chave por processo** (`varredura:{user_id}:{processo_id}`), porque é por processo que o banner
  pergunta — e a varredura agrupada cobre partes diferentes na mesma passada.
- **TTL de 30 min** (o progresso de consulta usa 10): a varredura pode ficar na fila atrás de
  outras, e cache vencido no meio da espera devolveria a strip vazia — o spinner cego de volta.

### Terminar é um FATO do job, nunca uma dedução da tela

O F5 obrigatório vinha daqui: o frontend inferia "acabou" de `movimentacoes > 0`. Varredura que
volta **sem movimentação nova é desfecho legítimo** (processo sem publicação no período) e ficava
indistinguível de "ainda rodando" — o banner girava até o teto de 2 min do poll e a tela só dizia a
verdade depois de uma recarga manual.

Agora todo caminho de saída emite estado terminal, e o poll obedece:

| Situação | Estado | O que o banner diz |
|---|---|---|
| Movimentação gravada | (recarrega) | `Movimentações coletadas` → recarga ÚNICA (`proc-base-{ids}`) |
| Respondeu sem movimentação nova | `concluido` | `Consulta ao tribunal concluída` — tarja verde |
| Fonte fora do ar (`pronta() === false`) | `indisponivel` | fora do ar, segue ativo, nada cobrado |
| Nenhuma chamada utilizável | `erro` | interrompida, tentamos de novo |
| Job morto (`failed()`) | `erro` | idem — a próxima tentativa é do scheduler |
| Varredura emperrada (`idade_segundos > 240`) | — | `Continua em segundo plano`, strip para onde parou |

`idade_segundos` é calculada no SERVIDOR: comparar timestamp de cache com o relógio do navegador
erraria por fuso ou máquina atrasada.

### O bug que só a screenshot pegou: `hidden` no spinner nunca funcionou

`banner(..., { parado: true })` escondia o spinner com `classList.toggle('hidden')`. No CSS
compilado:

```
47453:.hidden{display:none}
47497:.inline-block{display:inline-block}
```

Mesma especificidade, e `.inline-block` vem DEPOIS — vence. O spinner tem as duas classes, então
**nunca sumiu**, em nenhum desfecho, nem na busca. É literalmente o "precisei dar F5" do relato, e
nenhum teste pegaria: o `hidden` estava lá, só não valia nada. Quem esconde agora é
`style.display` inline. Mesma família de armadilha do `border-t-gray-700` da F4 — classe Tailwind
que parece aplicada e não está.

### Detalhes de leitura que a renderização cobrou

- **Tarja do topo acompanha o desfecho** (`Em andamento` âmbar → `Concluído` verde / `Sem resposta`
  / `Continua em segundo plano`). Anunciar "EM ANDAMENTO" duas linhas acima de "consulta concluída"
  é a mesma mentira do spinner que não para.
- **Strip só vira tudo-✓ em desfecho bem-sucedido.** Tribunal fora do ar para a strip na etapa 2
  (âmbar), com a 3 ainda cinza — marcar ✓ numa etapa que não aconteceu seria mentir de novo.
- **Barra fica onde parou** (45%) e só fica verde quando todos os passos passaram.
- **Mensagem não repete o título.** As três primeiras versões tinham título e frase idênticos em
  linhas seguidas ("O tribunal está fora do ar no momento." duas vezes), o que lê como defeito de
  render.
- **`catch` do poll também tem teto.** Antes ele reagendava sem contar tentativa: um 500 no status
  girava o spinner para sempre.
- Intervalo do poll da linha de base caiu de 2,5s para 1,5s pela mesma razão da busca: agora ele
  move uma strip.

### Verificação visual

Harness estático (banner + `processos.js` + `fetch` stubado, CSS real do build) renderizado no
chromium nas 6 cenas — `fila`, `consultando`, `registrando`, `vazio`, `indisponivel`, `emperrado`.
Foi o que achou o spinner que não sumia, a tarja mentindo e os títulos duplicados; a suíte estava
verde o tempo todo.

## F7 — a cobrança passa antes da chamada (2026-08-03)

O clique continua sem debitar dentro da requisição HTTP: ele valida saldo, persiste a assinatura e
põe o trabalho na fila. A diferença é que o **job imediato** abre o primeiro ciclo antes de
consultar a origem — em segundos, sem esperar o próximo tick horário.

```
ativar → job → cobertura pronta? → cobrar/confirmar cobrado_ate → consultar → persistir
                  não: pausa cobertura, zero débito e zero chamada
                  sem saldo: pausa saldo, zero chamada
```

- Processo colado por CNJ: cobra e traz a linha de base imediatamente.
- Processo vindo da busca por CPF/CNPJ: cobra imediatamente, mas **não reconsulta**; a busca já
  trouxe o histórico e a próxima varredura respeita a frequência escolhida.
- Vigilância da parte: `VarrerVigilanciasParteJob` cobra e forma a linha de base imediatamente, em
  um job único para toda a matriz contratada.
- Job e scheduler usam `CobrancaMonitoramento`. A linha da assinatura é travada; quem chega depois
  vê `cobrado_ate` no futuro e não debita de novo.
- Fonte fora do ar no ciclo pago: cada dia sem provider acrescenta um dia ao vencimento. Se o ciclo
  já venceu, não abre outro até o gate reabrir. Não há mensalidade por silêncio nem proration.
- `--dry-run` dos dois comandos antes cobrava porque o guard vinha depois de `cobrarCiclos()`;
  agora retorna antes de qualquer mutação.

## F8 — o que a revisão da cobrança encontrou (2026-08-03)

A F7 pôs a cobrança na frente da consulta. Revisando o resultado, três coisas saíram furadas — as
três em torno de "quem paga, quando, e o que a tela diz enquanto isso".

### `deduct()` não pode rodar dentro de uma transação externa

`cobrarProcesso()`/`cobrarVigilancia()` envolviam tudo em `DB::transaction`, com o débito lá dentro.
Mas `SaldoService::deduct` tem **efeitos que assumem estar depois do commit**: dispatch do auto
top-up, alerta na Central e o marcador de cache `saldo_baixo:{user}:{degrau}`, que dura 7 dias.

**Cache não faz rollback.** Um erro depois do débito (deadlock, falha no `save` de `cobrado_ate`)
desfazia o débito e o alerta — e deixava o marcador. Resultado: o usuário perderia o aviso de saldo
baixo por uma semana por causa de uma cobrança que nem aconteceu. Todo o resto do produto
(clearance, expansão de páginas, retry, ficha JUCESP) chama `deduct` **fora** de transação; este era
o único ponto que invertia o padrão.

Agora são duas fases: a transação sob lock **reserva** `cobrado_ate` no futuro e sai; o débito
acontece fora. A idempotência não perdeu nada — quem chega depois vê a reserva e recebe `vigente`.
Débito recusado **desfaz a reserva** (mês não pago valendo faria a varredura consultar de graça até
o vencimento fictício). Queda entre reserva e débito dá um mês de graça: a favor do cliente, e
preferível a cobrar duas vezes.

### Todo desfecho da cobrança fecha a espera

O job só emitia progresso em `SEM_SALDO`. `SEM_COBERTURA`, `INATIVO` e o processo que já chegou com
histórico saíam do `filter` sem estado terminal — e o banner do detalhe, que pergunta "já chegou?"
desde a ativação, ficava girando até o teto do poll. Era o defeito da F6 reintroduzido pela porta da
cobrança. Cada um desses caminhos emite agora o seu desfecho, com a frase que corresponde ao que
realmente aconteceu (inclusive "o histórico veio da consulta que descobriu o processo — não
cobramos duas vezes pelo mesmo dado").

### A tela precisa dizer quando o dinheiro sai

O modal dizia `R$ 15/mês por processo, debitado do seu saldo` — texto escrito quando o débito
acontecia no próximo tique horário. Com a cobrança na ativação o saldo cai em segundos, e ver o
saldo cair sem aviso é o que faz o usuário achar que foi cobrado duas vezes. O modal agora diz que o
primeiro mês sai agora, junto com a primeira consulta; e o confirm de "parar de monitorar" diz que o
mês pago não volta — não há proration, e cancelamento feito na expectativa de estorno é reclamação
garantida.

### Testes

`VarreduraProcessosTest`: débito recusado não deixa ciclo reservado valendo; tribunal fora do ar no
job encerra a espera **e** não abre mês novo; processo com histórico encerra a espera sem consultar
de novo. Suíte `tests/Feature/Monitoramento` inteira: 487✓ / 2595 asserções.
