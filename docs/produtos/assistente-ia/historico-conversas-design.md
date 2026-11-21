---
status: pendente
atualizado: 2026-11-08
owner: OficialData
tags: [produtos, assistente, ia, historico, ui, mobile]
---

# Histórico de conversas do assistente — design

> Aprovado pelo dono em 08/11/2026 (direção A, histórico simples primeiro). Revisado por um segundo
> leitor no mesmo dia; as cinco lacunas que ele apontou estão resolvidas no corpo deste documento.
> Próximo passo: plano de implementação. Maquetes das três direções avaliadas: artifact
> `claude.ai/artifact/7mX3QorNAQ6JA2DfNWTNeb`.

## Intenção e por quê

`/app/assistente` hoje tem uma conversa só. O banco já guarda tudo
(`assistente_conversas`, `assistente_mensagens`, coluna `titulo`), mas a tela não lista nem abre
conversa antiga: ao entrar, o usuário cai na conversa aberta mais recente e as outras ficam
inalcançáveis. No celular o resultado é uma tela de chat sem passado e sem navegação, longe do que a
pessoa já conhece de um assistente comum.

O pedido do dono, em 08/11/2026, foi textual: *"algo mais similar a uma LLM comum. Com histórico, a
conversa não fica essa lista infinita de conversas. Abrir e gerenciar as conversas. Uma tela mais
limpa e com design moderno."* A avaliação foi feita sobre maquetes de três direções; escolheu-se a
**gaveta lateral** (direção A), com **histórico simples primeiro**.

## Objetivos

1. Abrir qualquer conversa anterior do próprio ator, do celular, em no máximo dois toques.
2. Gerenciar a lista: renomear e remover da lista.
3. Dar nome à conversa sem o usuário precisar nomeá-la, e sem chamada paga ao modelo.
4. Lista paginada com busca — nunca uma lista infinita rolando até o começo do mundo.
5. Tela de conversa mais limpa que a atual no celular, com o mesmo componente servindo o desktop.

## Não-objetivos (ficam para depois)

- **Pastas por processo/cliente** (direção C). A coluna `contexto_tipo`/`contexto_id` já existe e é o
  diferencial real contra um assistente genérico, mas depende de título automático e de passar o
  contexto às ferramentas. Entra depois, como uma seção fixada no topo da mesma gaveta — a gaveta foi
  escolhida justamente por absorver isso sem refazer a tela.
- **Folha de baixo** (direção B). Descartada: resolve só o celular e obrigaria a um segundo componente
  no desktop. O alcance do polegar é atendido na gaveta (abertura por arraste da borda, fechamento
  pela base).
- **Fixar conversa** no topo da lista. Cortado da v1 por decisão do dono.
- Compartilhar conversa, exportar conversa, pesquisa dentro das mensagens.
- Qualquer mudança no motor do turno: fila `assistente`, SSE, `PoliticaUso`, tetos, corpus de pedidos
  e confirmação de prévia ficam exatamente como estão.

## Anti-objetivos (fracasso, mesmo funcionando)

- **Dizer "excluir" e não excluir.** Remover da lista é esconder; a tela tem de dizer isso em palavras
  antes de confirmar. Decisão explícita do dono: *"esconder, e deixa claro na tela."*
- **Vazar conversa entre atores.** `assistente_conversas` pertence ao ATOR, não à conta: dois membros
  da mesma conta não leem a conversa um do outro. Toda leitura por `doAtor()`; id alheio responde
  **403, nunca 404** (404 revelaria que o id existe).
- **Gastar com provedor para montar a lista ou o título.** Nada nesta entrega chama a OpenAI.
- **Mandar ao modelo contexto que a pessoa não vê na tela.** Foi a razão de o reset existir antes; a
  regra continua.

## Restrições do projeto (não negociáveis)

- **Nunca criar migration.** A coluna nova entra editando
  `database/migrations/2026_09_03_100100_create_contatos_marketing_table.php` (onde
  `assistente_conversas` nasce) **e** aplicando o `ALTER TABLE` na produção no mesmo commit.
- `docs/produtos/assistente-ia/README.md` é atualizado no mesmo commit (status, checkbox, 1 linha no Log).
- Rota nova não existe até `php artisan route:cache`; config nova exige `config:cache` em app, worker e
  scheduler, com `queue:restart` conferido por PID.
- Nenhum agente commita. A entrega fica na working tree.
- Testes em `app-test-1` (`./vendor/bin/pest`), Pint PSR-12.
- **Validação visual obrigatória em tema claro E escuro, em 390 px e 1440 px**, com contraste de
  textos/CTAs, alvos de toque e foco. Se não houver navegador, a limitação é registrada
  explicitamente — build ou teste de HTML não substitui.
- Design System DANFE Modernizado: cor de fundo de selo sempre `style="background-color: #hex"`
  inline, nunca classe Tailwind de cor. Tipografia Inter, piso de 14 px. A tela já consome os tokens
  de `resources/css/dark-theme.css` (`--ui-action-solido`, `--ui-surface`, `--ui-surface-strong`,
  `--ui-focus`) e continua assim — nenhuma paleta própria.

## Estado atual que o builder vai encontrar

| Peça | Hoje |
|---|---|
| `AssistenteController` | `index`, `mensagem`, `confirmar`, `reiniciar` |
| `HistoricoConversa::abrir()` | sem id, retoma a conversa **aberta** (`encerrada_em` nulo) mais recente do ator; com id de outro ator **ou encerrada**, 403 |
| `HistoricoConversa::encerrar()` | grava `encerrada_em` — usado só pelo `reiniciar` |
| `index` | carrega as 60 últimas mensagens da conversa retomada, sem navegação |
| `assistente_conversas` | `user_id` (dono), `ator_id` (quem fala), `titulo` (nulo, **nunca preenchido**), `contexto_tipo`/`contexto_id` (nulos), `encerrada_em`, `nonce`, timestamps; índice `(ator_id, created_at)` |
| View | `resources/views/autenticado/assistente/index.blade.php`, uma peça só, cabeçalho com botão "Nova conversa" |
| Front | `public/js/assistente.js` (188 linhas), `public/css/assistente.css` (46 linhas), versionados por `?v=` no Blade |
| Rotas | grupo `/app/assistente`, nomes `app.assistente.*` |

## Decisões tomadas

### 1. Semântica das colunas

- **`arquivada_em`** (timestamp nulo) é a coluna nova: preenchida = removida da lista, não aparece na
  listagem e não abre (403). Nada é apagado.
- **`encerrada_em`** deixa de ser o gate de leitura e passa a significar uma coisa só: *"não é a
  conversa corrente, não retome automaticamente"*. `abrir()` sem id continua ignorando as encerradas;
  `abrir()` com id passa a aceitar conversa encerrada (e nega arquivada ou de outro ator).
- Escrever numa conversa encerrada a torna corrente de novo. **Quem limpa `encerrada_em` é o
  `AssistenteController::mensagem`, antes de enfileirar** — e só quando a coluna não é nula. O motor do
  turno fica intocado de propósito: `ProcessarTurnoAssistenteJob` (no `handle` e no `failed`) e o
  `AssistenteStreamController` rebuscam a conversa com `whereNull('encerrada_em')`, e relaxar esses três
  guardas seria o pior desfecho possível — o POST passa, `PoliticaUso` já queimou uma das 40 do dia e o
  job desiste em silêncio porque "a conversa não existe".
- **A retomada sem id ordena por `updated_at` desc**, não por `latest('id')`. Com a conversa reaberta
  ficando aberta também, a ordem de criação levaria a pessoa de volta para a outra — exatamente o
  salto que o item anterior evita. Decisão do dono em 08/11/2026: abrir `/app/assistente` cai na
  **última conversa com atividade**, não numa tela em branco.
- Mais de uma conversa pode ficar aberta ao mesmo tempo, e isso é aceitável: "corrente" passa a
  significar *a de atividade mais recente*, que é o que a lista também ordena. `reiniciar` continua
  encerrando a corrente e abrindo uma vazia.
- **`updated_at` da conversa é tocado a cada mensagem registrada.** É o que permite ordenar a lista por
  atividade real; hoje mensagem filha não toca o pai, e o `created_at` ordenaria pela abertura.

### 2. Listagem

- Ordem: `updated_at` desc. Página de **20**, cursor/`pagina` simples, "carregar mais" no fim da lista.
- Filtro: `ator_id` = ator, `arquivada_em` nulo **e `titulo` não nulo**. **Nunca** por `user_id`.
- O filtro por título não é cosmético: `index` chama `abrir()`, que **cria** uma conversa toda vez que
  nenhuma está aberta, e hoje ela nasce sem título. Visita que acaba sem turno concluído (teto batido,
  503, worker morto, aba fechada) deixa linha vazia. Sem o filtro, a gaveta enche de linhas sem nome
  que a busca por título nem alcança. Em troca, a conversa recém-criada só aparece na lista depois da
  primeira mensagem — a barra superior a rotula como `Nova conversa` até lá.
- Busca: `ILIKE` no `titulo` (Postgres), só no título — pesquisar dentro das mensagens é não-objetivo.
  Conversa sem título cai fora da busca e isso é aceitável (toda conversa nova passa a ter título).
- Agrupamento na tela: **Hoje · Últimos 7 dias · mês**, com a janela do dia calculada em
  `America/Sao_Paulo` e convertida para UTC na consulta — o dia não vira às 21h.
- Cada item mostra título e uma linha de apoio curta (data/hora relativa). Sem prévia do texto da
  última mensagem na v1.

### 3. Título automático

- Gravado **no `AssistenteController::mensagem`, sincronamente, antes de enfileirar o turno**, uma vez
  só, quando `titulo` está nulo. Não no job: `registrarUsuario` roda depois do texto final do modelo,
  até 240 s adiante, e nada carregaria o título de volta ao navegador (o `fim` do SSE leva
  `{mensagem, resultados, incompleta}`, e mexer nele seria mexer no motor do turno). No controller, a
  conversa já aparece nomeada na lista, e turno que falha deixa conversa nomeada em vez de anônima.
- Regra: texto normalizado (espaços colapsados), cortado em **60 caracteres sem quebrar palavra**, com
  elipse quando truncado. Sem chamada ao modelo.
- Renomear sobrescreve e aceita até 120 caracteres; vazio volta ao automático? **Não**: vazio é
  recusado pela validação (`required`), para a lista nunca ter linha sem nome.
- O título é texto que a própria pessoa digitou e fica visível só para ela — a mesma exposição que
  `assistente_mensagens.texto` já tem. **Não** se aplica o `MascararDocumento`: ele existe para o corpus
  `assistente_pedidos`, que é lido por admin, e o `titulo` não chega a nenhuma tela de admin (o painel lê
  `assistente_pedidos.texto_mascarado`) — conferido na revisão de 08/11/2026.

### 4. Remover da lista ("Excluir")

- Ação: grava `arquivada_em = now()` **e `encerrada_em`, se ainda nulo**. Mensagens, payloads e corpus
  permanecem. As duas colunas porque `arquivada_em` sozinho deixa a linha aberta, e a retomada sem id
  devolveria a pessoa à conversa que ela acabou de esconder.
- **Arquivar é recusado com `409` enquanto há turno em voo para aquela conversa** (`PoliticaUso::emVoo`).
  Sem isso o robô termina escrevendo a resposta dentro de uma conversa escondida, com a mensagem do dia
  já gasta e o SSE devolvendo 403 no meio do stream. A alternativa — ensinar `arquivada_em` aos guardas
  do job e do stream — foi descartada: mexeria no motor do turno, que é não-objetivo.
- A confirmação é na própria tela (o viewer não tem `confirm()` nativo no app; e, no app, o padrão é
  modal do design system). O texto diz o que acontece, sem prometer o que não faz:
  > **Excluir conversa** — Ela sai da sua lista e não abre mais. As mensagens continuam guardadas no
  > sistema; para apagar de vez, use o Centro de Privacidade.
- Essa última frase é verdadeira e verificável: `LimpezaLgpdAnalista` já inclui
  `AssistenteConversa::doAtor()` com as mensagens na exportação, e a exclusão LGPD remove. A poda
  diária de 180 dias (`analista:podar-eventos`) atinge **só `assistente_pedidos`** — nunca dizer na
  tela que as mensagens são apagadas em 180 dias.
- Sem "desfazer" na v1. Arquivar a conversa corrente abre uma nova, vazia.

### 5. Endpoints

Todos dentro do grupo `/app/assistente` existente, nomes `app.assistente.conversas.*`, cada método com
`abort_unless(AcessoAssistente::permitido($request), 403)` como os de hoje.

| Método | Rota | Papel |
|---|---|---|
| GET | `/conversas` | lista JSON paginada: `{itens: [{id, titulo, atualizada_em, corrente}], proxima_pagina}`; aceita `busca` e `pagina` |
| POST | `/conversas/{id}/titulo` | renomear; `titulo` required, max 120 |
| POST | `/conversas/{id}/arquivar` | grava `arquivada_em` + `encerrada_em`; `409` se há turno em voo |
| GET | `/conversas/{id}/mensagens?antes_de={id}` | 60 mensagens anteriores, para "carregar anteriores" |

- Abrir conversa **não** é endpoint novo: a gaveta usa link `data-link` para
  `/app/assistente?conversa={id}`, e o `index` passa a aceitar esse parâmetro. Reaproveita o SPA e o
  render parcial que já existem — `resources/js/spa.js` preserva a query string em rota `/app/*`
  (conferido na revisão de 08/11/2026).
- Escrita (`titulo`, `arquivar`) leva `->block(...)` como `reiniciar` já tem. Leitura, não.
- `/conversas` e `/conversas/{id}/mensagens` são leituras locais, gratuitas, **fora** do teto diário de
  mensagens do `PoliticaUso` — o teto conta turno pago, não navegação. O kill switch
  `assistente.ativo` continua valendo para a tela inteira.
- Toda resposta parcial/JSON já sai `no-store` pelo middleware global; nada a fazer.

### 6. Tela (direção A)

Barra superior da conversa, em três peças: **☰** (abrir conversas) · **título da conversa**, com
subtítulo curto · **＋** (nova conversa). O cabeçalho atual ("O que vamos resolver?" + botão "Nova
conversa") sai; o texto de abertura e os chips de exemplo continuam, mas só no estado vazio.

Gaveta: **por cima do conteúdo no celular** (véu escurecido, fecha por toque no véu, `Esc` e botão),
**fixa ao lado a partir de 1024 px**. Dentro, de cima para baixo: título "Conversas" + fechar · busca ·
"Nova conversa" (ação sólida) · lista agrupada por data com item ativo marcado · rodapé com o nome do
ator e o consumo do dia (`28 de 40 mensagens hoje`). Esse número não tem leitor hoje: sai de
`RateLimiter::attempts(PoliticaUso::chaveMensagens($ator->id))`, duas linhas, e ficar defasado durante
um turno em voo é tolerável.

Cada item tem **⋯** com Renomear e Excluir. Alvos de toque de **44 px**; rótulos 16 px e títulos de
grupo 13 px, como a sidebar; foco visível em todo controle; `aria-expanded` no ☰ e foco preso na gaveta
aberta; animação respeitando `prefers-reduced-motion`. Listeners registrados em
`window._cleanupFunctions` — a tela vive dentro do SPA e `spa:navegou` troca só o `#app`.

O estado "pensando", o cartão de movimentações, a prévia de custo e o stream SSE não mudam.

## O que fica com o builder

- Forma exata do cursor de paginação (`pagina` inteiro ou `antes_de` por id) e dos índices novos —
  um índice que sirva `(ator_id, arquivada_em, updated_at)` é esperado, na mesma migration.
- Como o ⋯ é desenhado (menu flutuante ou linha expandida) e onde o modal de confirmação mora, desde
  que use o modal do design system e o texto acima.
- Decomposição do `assistente.js` (hoje 188 linhas num IIFE) e se a gaveta ganha arquivo próprio.
- Textos de erro e de estado vazio, no tom do produto: sem emoji, sem exclamação.
- Nome do método novo em `HistoricoConversa` e se a listagem vira serviço próprio.
- Testes: além dos 174 que já existem, prender **(a)** conversa de outro ator → 403 na lista, no
  renomear, no arquivar e no abrir; **(b)** arquivada fora da lista e 403 ao abrir; **(c)** título
  automático gerado uma vez e não sobrescrito pelo segundo turno; **(d)** renomear vazio → 422;
  **(e)** `updated_at` tocado pela mensagem, provando a ordem da lista; **(f)** mensagem em conversa
  encerrada limpa `encerrada_em` **e o turno enfileirado chega ao fim** (é o caso que prende os três
  guardas do motor); **(g)** arquivar com turno em voo → 409, e arquivar a corrente faz a visita
  seguinte abrir uma conversa vazia; **(h)** conversa sem título fora da lista. Cada asserção nova é
  quebrada de propósito uma vez, para provar que pega regressão.
