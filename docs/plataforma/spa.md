---
status: concluido
atualizado: 2026-11-14
owner: Codex
tags: [plataforma, spa]
---

# Navegação SPA e histórico do navegador

## Filtros automáticos de listagens — 14/11/2026

- [x] `public/js/filtros-auto.js` e CSS no layout, restritos a formulários GET com `data-filtros-auto`: digitação aguarda 350 ms, selects/datas aplicam imediatamente. Mantém GET sem JS; não marcar compra, upload, exclusão ou busca externa.
- [x] Busca no servidor antes da paginação; trocar filtro elimina `page`, paginação conserva filtros e limpar recupera o estado inicial. Resposta usa `navigateTo` com HTML já recebido, preservando cleanup/init das ações, foco/cursor, rolagem e estado da SPA.
- [x] AbortController e sequência descartam respostas antigas; navegação/Voltar cancela pendências. Falha preserva os resultados e exibe aviso. Período invertido é impedido no formulário. Campos de 44 px/16 px.
- [x] Oito telas: monitoramento, importações, dois históricos de Clearance, relatórios, arquivos, clientes e participantes.

Log 14/11/2026 — 59 testes/376 asserções de backend; Chromium com Blade/assets reais, fixtures sintéticas e transporte interceptado nos dois temas em 1440/390 px. Busca, paginação, resposta atrasada e remontagem SPA; evidências em `assets-privados/filtros-auto-20261114/`. Não é ensaio autenticado com dados de cliente nem aparelho físico.

## Console e Comunicação — 19/10/2026

- [x] Admin, Marketing e WhatsApp usam a mesma árvore do console filtrada para o ator. A fronteira SPA separa esse console do produto; Comunicação ↔ Sistema não troca o documento. Redirects respeitam a mesma regra e os middlewares continuam autorizando cada rota.

Log 19/10/2026 — Console e Comunicação.


- [x] 19/10/2026 — Clientes/participantes: listas e fichas declaram `data-spa-init`, com guardas por nó; retorno pelo histórico religa seleção e modais. ID vem da ficha restaurada, e respostas/recargas abandonadas não alteram a tela seguinte. [Contrato e regressão](../produtos/cadastros/perfil-cliente-participante/README.md#retorno-às-fichas-pelo-spa--19102026).

## Comunicação — 19/10/2026

- [x] Revisão posterior: `initMarketingFila` declarado no conteúdo da fila e ficha, além do script; seleção em memória e controles preservados após Voltar/Avançar. Respostas de view desmontada e avanço automático pendente descartados. Remoção dos quatro blocos de título/descrição registrada em [perfil de marketing](perfil-marketing.md#retorno-pelo-spa-e-remoção-dos-textos--19102026).

- [x] Casca compatível entre `/app/whatsapp`, `/app/marketing/*` e `/app/admin/novidades`: troca entre as quatro abas preserva documento/sidebar. O teste de fronteira vale também para redirects; demais fronteiras continuam com reload. `comunicacao.js` reutiliza `navigateTo` para filtros GET e lembra o endereço das abas. WhatsApp declara `data-spa-init` e guarda por nó; restauração religa SSE/listeners, preservando rascunhos na memória.

Log: 19/10/2026 — [Comunicação com estrutura compartilhada](perfil-marketing.md#estrutura-compartilhada-de-comunicação--19102026); núcleo validado também pela regressão `tests/Frontend/spa-navegacao.test.mjs`.

> **Status:** núcleo auditado e correções verificadas em 2026-10-08
> **Owner:** Codex
> **Backlog:** auditoria transversal registrada em `docs/backlog.md`.

## Contexto

A área autenticada navega entre rotas `/app/*` substituindo o conteúdo de `#app`, mantendo sidebar e shell. O retorno pelo histórico do navegador apresenta regressões visuais e funcionais em várias views.

## Espera documental no histórico — 18/10/2026

- [x] Reproduzida a espera sem acompanhamento ao restaurar um snapshot marcado como inicializado. O módulo agora identifica o elemento ativo, declara `data-spa-init` e religa o polling em `spa:navegou` e `pageshow` persistido, sem duplicar recursos.
- [x] A entrega invalida snapshots/prefetch de `/app/consulta` antes da navegação; respostas após desmontagem são descartadas. O núcleo compartilhado permanece com seu contrato existente.
- [x] Cinco cenários com Blade e bundle reais em Chromium, desktop/celular e claro/escuro: Back/Forward, reentrada, snapshot sem scripts, BFCache, entrega com prefetch antigo e resposta abandonada. Sem chamada paga.

Log: 18/10/2026 — Corrigido o ciclo de vida da espera documental no SPA. Teste: `tests/Frontend/espera-documentos-spa.test.mjs`; [registro da feature](../produtos/consulta-cnpj/README.md#correção-do-tema-escuro-e-retorno-pelo-spa--18102026).

## Estado atual / Arquitetura

### Áreas de uso frequente — 18/10/2026

- [x] Processos, Prazos, Vigilância, Relatórios e Mensagens usam entrada de 160 ms por opacidade, sem desfoque/deslocamento de toda a página. Back/Forward com snapshot dispensa a entrada; preferência por movimento reduzido preservada. A duração é do efeito visual, não uma promessa sobre o tempo do servidor.
- [x] `data-spa-init` também é aceito na raiz da view: `executarScripts()` religa o módulo depois das dependências, inclusive em snapshots atualizados sem scripts executáveis. Guardas por nó evitam duplicação.
- [x] Calendário/filtros da agenda, relatórios e formulário de Compra de imóvel extraídos para módulos públicos com `filemtime`; dados dinâmicos ficam em atributos/ilhas JSON. Chat reconstrói ações por mensagem ao reentrar, preservando mensagens, cursor, rascunho e posição da conversa em memória.

Validação: `tests/Frontend/areas-spa.test.mjs` — 16 combinações de tela × viewport 1440/390 × claro/escuro, histórico atualizado, controles funcionais, navegação local do chat, uma única navegação de documento, nenhum POST e movimento reduzido. Evidências em `assets-privados/areas-spa-20261018/`. Fixtures reais renderizados em bancos de testes isolados, rede inteiramente interceptada; sem sessão de produção, consulta paga, mensagem real ou contratação. Build e compilação Blade aprovados. Regressões existentes de núcleo, agenda, estado dos relatórios, colaboração, vigilância e processos aprovadas; três suítes antigas que importam `video-demo` foram executadas por cópias temporárias corrigindo apenas caminhos para o Playwright disponível em `video/node_modules` e explicitando o banco de teste.

Contraprova: servindo apenas o `mensagens-equipe.js` anterior pela rede simulada, Responder não abre a citação após restaurar o snapshot; o mesmo cenário passa com o módulo corrigido. Para reproduzir a suíte transversal, gerar em `/tmp/spa-fluidez-{prazos,vigilancia,relatorios,colaboracao}.json` os fixtures de mesmo nome (`prazos-redesign.php`, `vigilancia.php`, `consultas-relatorios.php`, `colaboracao.php`); Prazos exige `oficialdata_test_prazos`, os demais `oficialdata_test`, sempre `APP_ENV=testing`, cache/session array e sem chamadas externas. Executar `node tests/Frontend/areas-spa.test.mjs`.

Log: 18/10/2026 — Histórico reinicializável nas áreas solicitadas, ações do chat restauradas e entrada suave de 160 ms, com preferência por movimento reduzido.

- 20/11/2026 — **Clara (`/app/assistente`) entrou no padrão**: a raiz declara `data-spa-init="initAssistente"` e a guarda compara o ELEMENTO (`window._assistenteRaiz`), não só a marca `data-ready`. Diferente das outras telas, ela não religa o snapshot: a ilha `data-historico` do snapshot é da carga antiga e perderia as mensagens enviadas depois, então `renovarAssistente()` busca a tela de novo em XHR e troca a raiz (falhou: `location.reload()`). Regressão `tests/Frontend/assistente-spa-volta.test.mjs` (reproduz restauração + replay de `[data-spa-init]:not(script)`). Núcleo do SPA não mudou.

- 18/10/2026 — Processos e busca automática passaram a ouvir `spa:navegou`, religando snapshots atualizados sem scripts; listener eproc fica na página ativa. [Contrato e validação](../produtos/monitoramento-processos/README.md#retorno-pelo-spa--18102026), regressão `tests/Frontend/processos-spa.test.mjs`. Núcleo do SPA preservado nesta correção.

- `resources/js/spa.js` intercepta links com `data-link`, usa `history.pushState()` e trata `popstate`.
- Navegações normais substituem todo o `#app`; paginações dentro de `[data-spa-list]` substituem apenas a lista.
- Cada entrada desta aba mantém um snapshot do HTML e do scroll em cache de memória limitado a 24 páginas. `popstate` restaura esse snapshot imediatamente; se ele não existir, o SPA busca a rota novamente.
- Scripts inline já executados no carregamento inicial não são repetidos. Nos swaps, scripts externos são deduplicados e módulos conhecidos expõem funções `init*` para ligar os eventos ao novo DOM.
- `limparRecursos()` só desmonta a view quando a resposta vencedora estiver pronta para substituir o DOM. SSE, timers, animações e listeners registrados são encerrados nesse momento.
- Toda navegação e inicialização assíncrona carrega um token; respostas e retries de uma navegação abandonada não podem modificar a tela atual.

## Navegação local de colaboração (2026-10-05)

- [x] `spa:navegacao-local` é cancelável e oferece `detail.url`, `detail.isCurrent` e
  `detail.render`. A view registra `render` e consome o evento para atualizar só seu painel.
- O núcleo aguarda `render`, descarta resultados de tokens antigos e mantém URL, histórico,
  destaque e `spa:navegou` (`detail.local = true`) sem swap de `#app` nem esqueleto. Voltar/Avançar
  usa o mesmo caminho. Falha local não faz reload; no popstate restaura URL da entrada renderizada.
- Chat usa apenas `/app/mensagens/dados`; lista de tarefas busca fragmento e troca região de
  filtros/lista e cabeçalho se necessário. As demais views mantêm a navegação normal.
- `spa:conteudo-atualizado`, com `detail.prefixo` autenticado, atualiza snapshot atual e invalida
  outras entradas da feature depois de uma escrita. Retorno à lista não restaura dados/versões
  anteriores a comentário, edição, status ou criação no modal.
- Regressão reproduzível: `node tests/Frontend/colaboracao-spa.test.mjs`, usando o bundle real;
  seis combinações de viewport/tema, uma única navegação de documento durante todos os fluxos.

## Auditoria do núcleo (2026-10-08)

- [x] Cliques preservam Ctrl/Cmd/Shift/Alt, botão auxiliar, `target`, `download`, eventos consumidos e links de outra origem. Paginação parcial exige container com id e o mesmo caminho da view.
- [x] Âncoras do documento usam o navegador, sem fetch/prefetch/swap; fragmentos codificados são resolvidos. Back durante fetch invalida a resposta atrasada e encerra loading. Âncora após commit não cancela scripts em carga. Retorno entre documentos prioriza scroll salvo sobre o fragmento.
- [x] Esqueletos antigos terminam sua remoção quando outra navegação começa. Paginação libera loading global; falhas atrasadas não redirecionam nem removem o indicador de outra requisição.
- [x] Redirect HTTP confere origem e contexto da sidebar; Back/Forward reconcilia URL e `history.state`. Redirect JSON preserva opções de histórico.
- [x] Scripts externos/inline seguem ordem do HTML, preservam módulos e ilhas JSON. Cargas concorrentes são deduplicadas, falhas permitem retry, origem externa integra a identidade do script e boot inicial conserva seu token.
- [x] Escritas invalidam prefetch da feature e impedem que requisições anteriores repovoem o cache. Prefetch limitado a 24 páginas. Snapshot parcial preserva o restante da view; paginação emite `spa:navegou`.

Regressão: `node tests/Frontend/spa-navegacao.test.mjs` executa bundle/CSS reais com transporte sintético em 1440/390 px, claro/escuro. Reproduz gestos, âncoras, histórico durante fetch, esqueletos consecutivos, paginação vencedora/abandonada, dependência lenta, módulos, JSON, retry de script, prefetch após escrita e redirect no histórico. Não chama provedores nem escreve dados.

`tests/Frontend/colaboracao-spa.test.mjs` usa Blade real com dados sintéticos e a origem canônica dos links Laravel; cobre tarefas/chat em 1440/390/320 px, claro/escuro. A sidebar tem 11 testes e o contrato HTTP tem 4 testes/10 asserções em `tests/Feature/Spa/RespostaParcialNaoEArmazenavelTest.php`.

A auditoria valida o núcleo e esses fluxos; não representa homologação de todas as telas, permissões e dados reais do produto. A ausência histórica de Pest abaixo se refere à rodada de julho; o container atual executa a suíte HTTP.

## Gaps / Plano de fases

- [x] Fase 1: reproduzir retornos quebrados e identificar as causas comuns.
- [x] Fase 2: tornar o histórico determinístico para swaps completos e parciais.
- [x] Fase 3: proteger a navegação contra respostas atrasadas e reinicialização obsoleta de scripts.
- [x] Fase 4: validar navegação direta, voltar e avançar em rotas representativas.

## Testes

- `npm run build` — aprovado com Vite 7.1.12.
- `node --check` em `resources/js/spa.js`, `public/js/efd-importacao-progresso.js` e `public/js/xml-importacao-progresso.js` — aprovado.
- `git diff --check` — aprovado.
- Auditoria real em Chromium autenticado: navegação direta e retorno em cerca de 30 rotas da sidebar, incluindo Dashboard, Clientes, Notas, BI, Clearance, consultas, cadastros e importações — URL, título, conteúdo e sidebar coerentes, sem exceções JavaScript.
- Sequência dedicada Dashboard → Clientes → Notas → voltar → avançar → Alertas → voltar → BI → voltar, mais retorno imediato durante uma nova navegação — aprovada, sem erros de console ou callbacks obsoletos.
- O tempo observado para restaurar a tela anterior caiu de aproximadamente 2,4–2,7 s para 32–62 ms no mesmo ambiente.
- A suíte Pest direcionada não pôde ser executada: a imagem atual do container não inclui dependências de desenvolvimento (`vendor/bin/pest` e o comando Artisan `test` estão ausentes).

## Decisões já tomadas

- 2026-07-16 — A correção deve ficar no núcleo do SPA; não serão aplicados remendos view a view sem evidência de problema específico.
- 2026-07-16 — O histórico usa cache de memória por aba; um reload ou uma entrada expulsa do limite de 24 páginas usa fetch/full reload como fallback seguro.
- 2026-07-16 — O cleanup ocorre no commit da troca de DOM, não no começo do fetch, para a view visível continuar funcional durante a navegação.
- 2026-07-16 — Scripts autenticados sem bundle declarado não geram mais tentativas convencionais cegas para `/js/<pagina>.js`.
- 2026-07-16 — Paginação parcial também cria uma entrada restaurável do histórico.
- 2026-08-20 — **`popstate` de fragmento (`#secao`) não é navegação.** O navegador dispara
  `popstate` junto com `hashchange` quando alguém toca num link de âncora do MESMO documento. O
  handler tratava isso como volta de histórico e chamava `navegar()`: fetch da própria página +
  swap do `#app` inteiro a cada toque num atalho — medido em `/consulta/{cnpj}`, 212 KB de HTML
  rebaixados e todos os `<script>` inline reexecutados, no meio da rolagem que o atalho acabara de
  disparar (no celular a página fica sem responder ao dedo até o swap terminar). A guarda compara
  `pathname+search` do destino com `_urlRenderizada`: igual = mesmo documento, o SPA só leva o
  scroll até a âncora (ou até a posição em cache, quando a volta é para a URL sem fragmento) e
  retorna. Vale também para página PÚBLICA — o handler de clique ignora caminho fora de `/app/`,
  mas o `popstate` não ignorava nada.

- 2026-08-20 — **Modal movido para o `<body>` é portal do SPA e morre no swap (`data-spa-portal`).**
  Dois modais (`#comprovante-preview-modal` e `#expandir-paginas-modal`) se reparentam para o
  `<body>` ao abrir, para escapar de ancestrais com `transform`/`overflow`. Como o swap troca só o
  `#app`, eles SOBREVIVIAM à navegação — e o HTML novo trazia OUTRA cópia com o mesmo id (o
  `@once` é por REQUISIÇÃO, então todo fragmento AJAX do `detalhe-blocos` também carrega o modal).
  O clique achava a cópia nova, movia ela para o FIM do `<body>` — atrás do órfão — e os
  `getElementById` seguintes do MESMO clique passavam a devolver o ÓRFÃO: o iframe carregava no
  modal escondido e o exibido ficava com `about:blank`. O preview abria **em branco** e só um F5
  resolvia. `limparRecursos()` agora remove `body > [data-spa-portal]` (devolvendo o
  `overflow-hidden` do body se o órfão estava aberto), e cada handler ainda deduplica e lê os
  filhos DENTRO da própria instância — swap parcial de container não passa pelo `limparRecursos()`.

- 2026-09-09 — **Fragmento do SPA sai `no-store`: o cache do navegador indexa por URL.** Todo
  controller da área logada responde DUAS coisas no mesmo endereço (`Concerns\RespondeAjax`): a
  página inteira na navegação e, sob `X-Requested-With`/`Accept: json`, só o fragmento do `#app` —
  sem `<html>`, sem `<head>`, sem `@vite`, sem sidebar. Nenhuma das duas declarava `Vary`, e
  `no-cache, private` deixa a resposta **armazenável**; como andar pelo produto é andar pelo SPA, o
  fragmento era quase sempre o último gravado sob o endereço da página. Carregamento comum não
  mostrava nada: `no-cache` obriga revalidar e o servidor devolve a página inteira. Mas
  **restauração de sessão e recarga de aba descartada pulam a revalidação**
  (`LOAD_SKIP_CACHE_VALIDATION`) — e aí o navegador pinta o fragmento cru como documento. Era o
  "site abre só com HTML" ao restaurar as abas depois de reiniciar o PC: dados certos, zero CSS, e
  **nem sidebar nem topbar** — é isso que denuncia fragmento, e não folha de estilo faltando. O
  corte está em `App\Http\Middleware\RespostaParcialNaoArmazenavel` (global, no
  `bootstrap/app.php`): resposta escolhida por cabeçalho não entra no cache, então não há o que
  pintar. Nada se perde — o SPA tem cache próprio em memória (`_prefetchCache`) e nunca dependeu do
  cache HTTP. `text/event-stream` não é atingido (o `EventSource` não manda nenhum dos dois
  cabeçalhos), e a página inteira segue `no-cache, private`. Teste:
  `tests/Feature/Spa/RespostaParcialNaoEArmazenavelTest.php`.

## Decisões em aberto

- Nenhuma para esta correção.

## Log de progresso

- 2026-10-11 — Relatórios guarda estado por entrada SPA/conta/ator em `history.state`, preservando F5/Back sem repetir pesquisas ou compras. Init idempotente, DOM restrito à view e abort/cleanup de requisições; Compra de imóvel deixa de agendar reload após sair. Contrato e validação em [Relatórios](../produtos/relatorios/README.md); regressão do núcleo SPA existente também aprovada, sem alteração adicional do núcleo nesta correção.

- 2026-10-09 — Marcas de init de Alvos e Compra de imóvel passaram de `data-*` para propriedades dos nós: snapshots iniciais guardavam as marcas sem listeners e bloqueavam a reinicialização no retorno. Regressão `node tests/Frontend/consultas-relatorios-spa.test.mjs` aprovada em 1440/390 px claro/escuro, com Blade/bundle reais e transporte sintético.

- 2026-10-08 — Auditoria transversal: gestos/origem, âncoras, corridas de histórico/paginação, esqueletos órfãos, redirects/layout, ordem/tipo/retry de scripts e cache após escrita corrigidos; regressões de navegador, sidebar e contrato HTTP registradas.

- 2026-10-08 — Links de recarga registram a origem local em `return_to`; `/app/saldo` propaga ao checkout e o comprovante oferece retorno por SPA, preservando o contexto da consulta.

- 2026-10-05 — Navegação local cancelável e invalidação de snapshots por feature; chat e tarefas atualizam seus painéis com URL/Back/Forward coerentes, validados no SPA real.

- 2026-07-16 — Auditoria inicial de `resources/js/spa.js`, layouts autenticados e respostas AJAX iniciada.
- 2026-07-16 — Reproduzido o intervalo quebrado: `popstate` alterava a URL, desmontava a view atual e aguardava novo fetch antes de reconstruir o DOM.
- 2026-07-16 — Implementados snapshots de histórico, restauração de scroll, proteção por token, fallback de recarga e reinicialização explícita dos módulos externos.
- 2026-07-16 — Adicionado cleanup reinicializável aos módulos de progresso EFD/XML.
- 2026-07-16 — Corrigido `});` excedente em `participantes-importados.blade.php`, que causava `Unexpected token ')'` após navegação SPA.
- 2026-07-16 — Validação transversal e sequência final em navegador limpo concluídas sem erros.
- 2026-08-20 — Guarda de fragmento no `popstate` (ver decisões). Medido em Chromium com emulação de
  celular (390×844, toque real) na `/consulta/00000000000191`: antes, cada toque num atalho do
  dossiê disparava `GET /consulta/{cnpj}` + `GET /api/csrf-token` e trocava o `#app`; depois, zero
  requisições e `#app` intacto. Voltar e avançar entre fragmentos continuam pousando na posição
  certa (0 e 2059px na medição), também sem rede.
- 2026-08-20 — Preview do comprovante abria em branco (ver decisões). Reproduzido em Chromium
  headless com um fixture de 2 cópias do modal e o `onclick` real extraído do blade: antes,
  `{"copias":2,"visiveis":1,"src":"about:blank","titulo":""}`; depois,
  `{"copias":1,"visiveis":1,"src":"/preview.pdf?preview=1","titulo":"Comprovante X"}`. O mesmo
  defeito atingia o modal de compra de páginas (`_expansao-paginas`), onde a conta — páginas,
  total, saldo depois — era escrita na cópia errada e o usuário via os campos vazios com o botão
  de confirmar sem `origem`.
- 2026-09-09 — Reproduzido fora do navegador, em rota pública: `GET /precos` devolve 375.567 bytes
  com `<html>` e `assets/app-*.css`; o MESMO `GET /precos` com `X-Requested-With: XMLHttpRequest`
  devolve 340.870 bytes sem `<html>` e sem CSS — e os dois com cabeçalhos idênticos
  (`cache-control: no-cache, private`, `vary: Accept-Encoding`). `Vary` não aparecia em lugar nenhum
  do código. Depois do middleware, em produção: página inteira `no-cache, private`; fragmento
  `max-age=0, no-cache, no-store, private`.

- 2026-09-22 — Guarda de contexto do SPA inclui `/app/whatsapp` no console, alinhada ao servidor. Entrada/saída do produto recarrega o layout antes de fetch ou snapshot de histórico; teste em `tests/Frontend/sidebar-contexto.test.mjs`.
