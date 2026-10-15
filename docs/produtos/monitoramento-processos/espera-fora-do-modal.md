---
status: concluido
atualizado: 2026-10-15
owner: OficialData
tags: [produtos, monitoramento-processos, espera-fora-do-modal]
---

# A espera sai do modal

> **Status:** código entregue 2026-08-01; **F6 (etapas da linha de base + fim do spinner eterno)
> e F7 (cobrar antes de consultar) entregues 2026-08-03** — 32 testes verdes no arquivo,
> screenshots das 6 cenas conferidas; **F9 (a strip vira leitura, com 17 tribunais no lote)
> entregue 2026-09-05**; **F10 (a busca ganha tela reservada) entregue 2026-09-06**
> **Tela:** `/app/processos`, `/app/processos/{id}`
> **Spec-mãe:** [`README.md`](README.md) · irmã: [`busca-por-documento.md`](busca-por-documento.md)

## Estado vigente — 15/10/2026

A busca por documento atualiza uma timeline por fonte/grau e mostra processos parciais na própria
tela, antes de o último órgão responder. `ResultadoBuscaProcessos` lê os resultados e a execução
persistidos; a posição no job não prova sucesso. Conclusão sem processos, parcial, falha,
indisponibilidade e ausência de atualização são estados distintos.

`statusBusca.encontrados` agora conta o recorte da busca, inclusive processos já conhecidos que
ela devolveu; não é delta nem total do acervo da parte. A lista usa os CNJs da relação normalizada
quando suficientes. Resultados antigos/truncados mantêm a janela do lote e de suas expansões,
com aviso de possível sobreposição de consultas simultâneas. A relação exata continua disponível
mesmo se outra busca atualizar depois o carimbo `ultima_vez_visto_em`.

O poll usa versão do recorte e `?fragmento=processos`, separado da navegação SPA em HTML; conserva
seleção/foco/rolagem e página. Sem mudança, não busca HTML novamente. Ao sair cancela timers e
leituras; ao voltar inicializa o nó recuperado do histórico. HTTP 401/403/404 e falha de rede têm
saída legível. O desfecho da busca não exige reload; o CNJ mantém desfecho explícito e proteção
contra recargas repetidas, incluindo sucesso sem movimentação. Não há consulta externa no poll.

As seções F1–F10 abaixo registram o histórico anterior e não definem mais a interface vigente.
Validação/capturas/limites: [redesign entregue](README.md#redesign-da-busca--entregue-em-15102026).

Log 15/10/2026 — Timeline e fragmentos parciais entregues; reentrada SPA, estados e contagem
validados com banco isolado e navegador sem acesso às origens.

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

**Correção de 2026-09-10:** abrir processo ligado já existente no acervo apenas lê a ficha,
sem nova consulta ou cobrança. Quando há varredura em andamento, o cartão continua ativo mesmo
que o cadastro já tenha sido gravado. O poll espera o desfecho explícito e atualiza a página
também com zero movimentações: classe, partes e demais campos da ficha são resultado da consulta.
Antes, esse desfecho encerrava o cartão sem recarregar e exigia F5 para mostrar o cadastro.
Validação: 68 testes PHP (espera e vínculos) e `node tests/Frontend/processos-progresso.test.mjs`
(6 casos: sucesso sem movimentos, gravação parcial, erro, acervo pronto, marca antiga de sessão
e nova consulta do mesmo processo). A trava de recarga usa a versão do resultado
(`atualizado_em`, `verificado_em` e contagem), em vez de bloquear o processo pela sessão inteira;
a mesma conclusão não recarrega novamente, mas uma consulta posterior atualiza a ficha.

Verificação complementar da trava de sessão em 2026-09-10: JavaScript 6/6 e sintaxe válidos.
`EsperaForaDoModalTest` teve 6 testes aprovados e 34 falhas na preparação do banco de testes
(tabelas ausentes e colisões de criação de tabelas); a suíte PHP não ficou verde nesta execução.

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
  🔗 **Desde 2026-09-07 o DESENHO e o COMPORTAMENTO desta espera não moram mais aqui:** saíram para
  o cartão único do design system ([`../../plataforma/design-system/progresso-card.md`](../../plataforma/design-system/progresso-card.md)),
  que serve os 10 destinos assíncronos do produto — a `_banner-progresso.blade.php` virou casca de
  `<x-progresso-card prefixo="banner-progresso">`. Este arquivo mantém a decisão de PRODUTO (a
  espera sai do modal, o que ela precisa responder, quando some), não o componente: mudança de
  desenho ou de API do cartão se faz lá, e vale para as 10 telas de uma vez.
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
- [x] **F9 — a strip vira leitura, com 17 tribunais no lote** (2026-09-05). Chip de SIGLA
  (`FonteAutoDescrita::siglaCurta()`, com o nome por extenso no `title`), contador + estimativa na
  tarja (`decorrido_segundos` medido no servidor), barra de 6px com trilho visível, rodapé com
  `+N encontrados até agora`. Corrige o desfecho de ERRO, que pintava os 17 tribunais de ✓ verde.
- [x] **F11 — o chip em curso é a CHAVE, não a posição** (2026-09-17). `ProcessarConsultaJob`
  passou a emitir `fonte_chave` no `progresso:{user}:{tab}`, `statusBusca` repassa e o
  `renderStrip` acende o chip pela chave. Corrige o tribunal que aparecia ✓ **consultado** com a
  chamada dele ainda no ar — ver [§ A posição não era endereço](#a-posição-não-era-endereço-2026-09-17).
- [x] **F10 — a busca ganha tela reservada** (2026-09-06). `GET /app/processos/busca/{lote}` é a
  TELA (`ProcessosController::busca` + `processos/busca.blade.php`) e o poll mudou para
  `.../status`. O acervo deixa de hospedar a espera e redireciona `?lote=` antigo.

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
- 🔴 **Quem está em curso é a `fonte_chave`, nunca o `fonte_indice`.** As duas listas não são a
  mesma, e por construção: a strip desenha `fontes_selecionadas` e o job percorre a lista DELE, com
  o `cadastro` grátis injetado na frente em alvo PJ (`CatalogoFontesAvulsas::fontesExecutaveisPara`),
  reordenada por etapa (`usort` no `ProcessarConsultaJob`) e sem o que `fontesDe()` cortou por pausa
  ou breaker. O índice só coincide por acaso. Cache sem o campo (worker anterior ao contrato) cai de
  volta no índice; chave que não está na strip — o `cadastro` — não acende chip nenhum.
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


## F9 — a strip deixa de ser uma parede de texto (2026-09-05)

A F6 desenhou a strip pensando em 3 etapas. O lote **#585** marcou **17 tribunais**, e o desenho não
aguentou a escala: cada chip trazia o NOME POR EXTENSO da fonte
(`TJAL — Processos do 2º grau (Alagoas)`, `TRF1/PJe — Processos na Justiça Federal (13 estados e
DF)`), o que virou **seis fileiras de texto quase idêntico** — mais altas que o resto do card, e com
o tribunal da vez indistinguível dos outros dezesseis.

O que a screenshot mostrou, além disso:

- a **barra de 4px** sobre trilho `--ui-canvas` lia como filete de borda do card, não como medida;
- não havia **posição nem ritmo**: nem "6 de 17", nem estimativa — só um percentual dentro da frase
  do job;
- nada dizia que a espera estava **produzindo** alguma coisa;
- o chip em espera era `#9ca3af` sobre `#f9fafb`, **2,3:1** — abaixo do legível.

### A hierarquia agora é explícita

| Onde | O que responde |
|---|---|
| Tarja (topo) | **onde estou** — `6 de 17 · restam ~2 min`, ao lado do estado |
| Linha do título | **quem está rodando** + o percentual, alinhado à direita |
| Barra (6px, trilho `--ui-border`) | **quanto falta**, como medida e não como filete |
| Chips | **o mapa** — sigla, duas fileiras no lugar de seis |
| Rodapé | **o que já apareceu** (`+3 processos encontrados até agora`) e os links do desfecho |

### Decisões

- **O chip mostra a SIGLA, o nome por extenso vai para o `title`/`aria-label`.** A sigla vem de
  `FonteAutoDescrita::siglaCurta()` — a mesma que o chip do RESULTADO usa, então a espera e o
  desfecho falam do mesmo jeito. Duas fontes do lote #585 não respondiam a ela
  (`tjsp_segundo_grau`, `tjrj_eproc_processos`): passaram a implementar o contrato, em vez de ganhar
  uma segunda tabela de "chave → sigla" no controller.
  - 🔴 De brinde, `tjrj_eproc_processos` estava fora de `consultas.fonte_etapa` e caía no default
    **`cadastrais` sendo processual** — exatamente o defeito que as três e-SAJ tinham antes de
    2026-09-02, e que tira da fonte o chip "Não é certidão".
- **A estimativa é derivada, e só com 2 chamadas concluídas.** `statusBusca` passou a devolver
  `decorrido_segundos` medido no SERVIDOR (relógio de navegador erra por fuso e por máquina
  atrasada); o cliente divide pelo que já passou e multiplica pelo que falta. Com uma amostra só,
  a primeira origem lenta faria a tela prometer meia hora. A linha de base usa `idade_segundos`,
  que já existia pelo mesmo motivo.
- **"restam ~2 min", não "~2 min".** O número sozinho não diz se é o tempo gasto ou o que falta, e
  as duas leituras levam a decisões opostas sobre fechar a aba.
- **A contagem sai da FRASE do job.** `ProcessarConsultaJob` emite `"Consultando … (6 de 17)"` e
  também alimenta a tela de consulta, que não tem tarja onde pôr o número — quem tira é o cliente
  (`semContagem`), senão "6 de 17" aparecia duas linhas acima de si mesmo.
- **`+N processos encontrados até agora` é DIFERENÇA, nunca total.** `encontrados` é a contagem do
  acervo da parte: no #585 são 1219 processos que já estavam lá. Anunciá-los enquanto o primeiro
  tribunal responde creditaria à consulta um acervo que ela não trouxe. O baseline é a primeira
  passada do poll.
- **Contador e percentual descrevem espera EM CURSO**, então todo desfecho os apaga — "6 de 17" ao
  lado de "Concluído" é a mesma mentira do spinner que não parava.
- **`style.display` em tudo que é novo**, nunca `hidden`: no CSS compilado `.hidden` vem antes dos
  utilitários de display e perde por ordem. É o defeito da F6 (`.hidden` no spinner), e a caixa da
  strip, o rodapé e o contador cairiam nele igual.

### O bug que a cena de erro revelou

`acompanharBusca` pintava **todos os tribunais ✓ e a barra verde cheia ANTES** de checar `d.erro`.
Resultado do desfecho fatal: dezessete chips verdes e barra cheia logo abaixo de
*"A consulta ao tribunal falhou."* — a regra da F6 (*"marcar ✓ numa etapa que não aconteceu seria
mentir"*) valia só para a linha de base; a busca a violava desde que a strip nasceu, e sobre chamada
PAGA. Agora a strip **para onde parou** (âmbar, no índice que o cache tinha) e some quando não há
progresso registrado.

### A posição não era endereço (2026-09-17)

A F9 deixou a strip legível, mas ela continuava dizendo a coisa errada: **o tribunal cuja chamada
estava no ar aparecia ✓ consultado, e o seguinte aparecia em curso.** Reportado pelo usuário
durante uma busca em tribunais.

A strip desenha um chip por item de `fontes_selecionadas` e marcava o estado por POSIÇÃO, com o
`fonte_indice` do job. Só que **o job não percorre essa lista**:

| | a strip | o job |
|---|---|---|
| origem | `fontes_selecionadas` (o que foi cobrado) | `fontesDe($consultasIncluidas)` |
| `cadastro` grátis | não está (ninguém o compra) | está, **na frente** — `fontesExecutaveisPara` faz `array_unshift` em alvo PJ |
| ordem | a da compra | reordenada por etapa (`usort`, cadastrais primeiro) |
| fora do ar | continua listado | cortado antes do laço |

Em alvo PJ com dois tribunais — o caso do lote 682 (`tjmg_eproc_primeiro_grau`,
`tjmg_eproc_segundo_grau`) — o job roda `[cadastro, tjmg 1g, tjmg 2g]` e emite `2 de 3` enquanto
consulta o **primeiro** tribunal. A strip lia "2" na lista de dois e pintava o 1º de ✓ e o 2º de
"em curso". No último tribunal ela marcava os dois ✓ com a chamada ainda aberta — dando por
entregue uma consulta PAGA que não tinha respondido, que é exatamente o que a F9 corrigira no
desfecho de erro.

**Correção: o job diz QUAL fonte, não onde ela está.** `progresso()` passou a emitir `fonte_chave`,
`statusBusca` repassa e `renderStrip` procura a chave na lista antes de decidir o estado. As duas
listas deixam de precisar concordar em ordem ou tamanho. Chave ausente do payload (worker com
código anterior ao deploy) cai de volta no índice — a estreia exige `queue:restart`, sem o qual o
comportamento é o antigo, não um erro novo. Chave que não está na strip (`cadastro`) não acende
chip nenhum: nenhum tribunal começou, e mentir um item adiantado é o mesmo defeito.

Testes: `tests/Frontend/processos-progresso.test.mjs` (4 casos — chip em curso, `cadastro`
injetado, cache sem chave, desfecho tudo-✓), `EsperaForaDoModalTest` (o repasse do campo) e
`ProcessarConsultaJobTest` (toda emissão que nomeia fonte carrega a chave dela).

### Verificação visual

Página REAL do acervo (lote #585, 17 tribunais) renderizada no chromium com o poll stubado, em
5 cenas — `2 de 17` (sem estimativa ainda), `6 de 17` com origem lenta e achados, desfecho concluído
com `tem_mais_paginas`, desfecho de erro, e a linha de base de 3 etapas em `/app/processos/{id}`.
Foi o print que achou o trilho invisível, a contagem duplicada e o tudo-verde no erro. Altura do
card em curso: **~215px contra ~300px** da versão anterior.

`tests/Feature/Monitoramento`: 664✓ / 4 vermelhos **pré-existentes** (confirmados com as mudanças
guardadas no stash). `tests/Feature/Advocacia`: 9 vermelhos, os mesmos antes e depois.


## F10 — a busca deixa de ser a consulta sem tela (2026-09-06)

> "não teria uma tela de resultado reservada pro usuário, igual fazemos nas consultas? que o
> processamento roda em cima da tela de resultado da consulta" — Felipe, ao ver a F9 entregue.

Ele estava certo, e a pergunta expõe o que esta spec errou em 2026-08-01.

### O que a decisão original acertou, e onde ela derrapou

A seção [Por que não mandar a busca para a tela de lote](#por-que-não-mandar-a-busca-para-a-tela-de-lote)
continua **factualmente correta**: `/app/consulta/lote/{id}` entrega um card de CONTADOR por fonte
("TJCE — 3000 processos") e não deixa marcar processo nenhum. Mandar o usuário para lá é um desvio
que ele precisa desfazer.

A conclusão é que estava errada. Em vez de dar à busca a tela que ela merecia, tirou-se dela **a
tela e a espera**: a busca virou a única consulta paga do produto que aterrissa numa página de outro
assunto, com o progresso espremido entre a oferta de monitoramento e uma lista que no acervo do
primeiro cliente real já tinha **1219 linhas** antes do primeiro clique.

### A tela

```
POST executar  →  /app/processos/busca/{lote}?alvo=…&tab=…
                  ├─ lote aberto:   progresso em cima + o lugar VAZIO da relação
                  └─ lote fechado:  a MESMA tela já é a relação selecionável + barra de preço
```

- **Um assunto por tela.** Cabeçalho navy nomeia a PARTE ("Processos de INSS · 29.979.036/0001-40 ·
  Busca em 17 tribunais"), não a operação — quem chega acabou de pagar para saber dos processos de
  um documento.
- **A virada é a recarga única que o poll já dava** (`proc-busca-{lote}` no `sessionStorage`), não
  um segundo estado desenhado no cliente. Servidor decide pelo `status` do lote; o cliente só espera.
- **O lugar vazio da relação tem de existir enquanto processa.** Sem ele a tela em curso é um card
  solto no topo de uma página em branco — lê como carregamento quebrado, e o usuário fecha a aba
  achando que perdeu o que acabou de pagar.
- **Nada de markup novo para a espera nem para a lista.** O progresso é o MESMO
  `_banner-progresso` (mesmos ids, mesmo JS) e a relação é o MESMO `_lista-processos` + `#barra-lote`
  do acervo — é de lá que sai o `data-selecionar-processo` de que a barra depende, e dois markups
  divergiriam justamente aí.
- **Comprovante e retry continuam sendo LINK** para `/app/consulta/lote/{id}`, como a spec original
  já mandava: o que aquela tela tem de exclusivo não se porta.

### A relação é a JANELA do lote, não o acervo da parte

Foi o que a primeira renderização cobrou. A tela dizia "Processos encontrados: **1219**" — o acervo
inteiro do INSS. A busca tinha trazido **1160**; os outros 59 estavam ali de antes e ela não tocou
neles.

`PersistenciaProcessos::gravar` carimba `ultima_vez_visto_em = now()` em todo processo que a fonte
devolveu — novo ou já conhecido. A janela `[lote.created_at, lote.processado_em]` é, portanto, a
resposta exata de "o que esta consulta trouxe".

- **O teto não é decoração.** Sem `processado_em`, a varredura do monitoramento (que grava pelo
  mesmo caminho) empurraria processos para dentro da relação com o passar dos dias: a tela de um
  lote FECHADO mudaria sozinha depois de o usuário já ter decidido o que monitorar.
- O que sobrou vira uma linha honesta em vez de sumir: *"59 outros processos desta parte já estavam
  no seu acervo e não foram devolvidos por esta busca. Ver todos no acervo."*

### Rotas: a URI raiz virou a TELA

| Antes | Agora |
|---|---|
| `GET /app/processos/busca/{lote}` → JSON | → **HTML** (`app.processos.busca`) |
| — | `GET /app/processos/busca/{lote}/status` → JSON (`app.processos.busca-status`) |

Negociar por `Accept` no mesmo endereço **não** serviria: o SPA busca página com
`X-Requested-With: XMLHttpRequest`, exatamente como o poll — `ajax()` não distingue os dois, e
depender de `wantsJson()` deixaria a tela a um header de distância de virar JSON na cara do usuário.

O endereço mínimo é `/app/processos/busca/{lote}`: alvo e `tab_id` saem do PRÓPRIO lote quando a
query não os traz, senão um link copiado sem `?tab=` devolveria a espera cega que a F6 matou.

`?lote=` antigo no acervo (favorito, link de e-mail, aba aberta durante o deploy) **redireciona**
para a tela nova com a query intacta.

### A armadilha que custou o primeiro teste vermelho

`$data = $this->dadosComuns($userId) + [...]` descartou em silêncio o `tabBusca` desta tela:
`dadosComuns()` já devolve a chave, lida da QUERY, e **`+` em array não sobrescreve** — a chave da
esquerda vence. Com a URL sem `?tab=`, a strip voltava a ser um spinner cego. Trocado por
`array_merge`. Mesma família de [[feedback-array-mais-nao-sobrescreve]].

### O banner continua vivo — na linha de base

A espera do MONITORAMENTO (`/app/processos/{id}`, as 3 etapas da F6) segue sendo banner, e é o
certo: ali não há tela de resultado a inventar, porque o resultado é a própria linha do tempo da
página que já está aberta.

### Testes

`EsperaForaDoModalTest` ganhou seis: progresso enquanto o lote roda, ausência de `data-lote` depois
que fecha, escopo do dono (404), redirect do `?lote=` antigo, `tab` da URL e `tab` do próprio lote.
Suíte `tests/Feature/Monitoramento`: **668✓ / 5 vermelhos pré-existentes** (confirmados com as
mudanças no stash). Renderização conferida nos dois estados com o lote real #585.
