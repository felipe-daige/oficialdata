---
status: concluido
atualizado: 2026-12-20
owner: OficialData
tags: [produtos, tarefas, equipe, colaboracao]
---

# Tarefas e conversas da equipe

- [x] 20/12/2026 — Uma agregação calcula os quatro indicadores sobre as tarefas visíveis. A página de 20 itens reutiliza a contagem só quando a seleção coincide com o indicador.

Log de 20/12/2026 — O Estúdio lê os campos da linha e o nome do responsável. Busca, prazo, situação e permissões mantêm os filtros da colaboração.

- [x] 20/12/2026 — Em Tarefas no Estúdio, os nomes dos responsáveis seguem o [padrão de exibição](../plataforma/design-system/README.md#nomes-e-documentos-no-estúdio).

Log 20/12/2026 — Conferidos o nome do responsável e a preservação do texto digitado no título da tarefa.

- [x] 20/12/2026 — **Nova tarefa** fica no topo do Estúdio. O resumo da conta e os filtros continuam no painel.

Log 20/12/2026 — Conferidos o link de criação e o cabeçalho no celular e no desktop em ambos os temas.

- [x] 20/12/2026 — `/app/tarefas?estudio=1` mostra as tarefas visíveis com busca, situação e seleção pessoal ou da equipe.

Log 20/12/2026 — Lista integrada ao Estúdio com criação e detalhe nas rotas de colaboração.

## Contexto

Camada opcional de trabalho sobre consultas, resultados, investigações, processos e clientes.
Consultar ou abrir um resultado nunca cria tarefa. Conversar ou mencionar colega também não
exige tarefa. Colaboração é entre membros da mesma conta; compartilhamento com escritórios
externos não faz parte desta entrega.

## Estado atual / Arquitetura

- [x] 18/10/2026 — Reentrada SPA do chat reconstrói as bolhas a partir da conversa em memória para religar Responder/citação, preservando mensagens, cursor, rascunho e scroll. Conversas seguem navegando localmente sem reconstruir a raiz. Transição de entrada passou a 160 ms por opacidade; histórico e movimento reduzido sem entrada animada.

Log 18/10/2026 — Regresso ao chat corrigido e validado em 1440/390/320 claro/escuro: troca sem HTML, respostas atrasadas, Voltar, rascunhos/anexos, busca e comentários, com transporte simulado, sem mensagens reais. [Evidências e contrato compartilhado](../plataforma/spa.md#áreas-de-uso-frequente--18102026).

- Tarefa com fluxo visual Preparar → Executar → Revisar → Concluir, plano de etapas, progresso e cronômetro persistente. No desktop, o plano ocupa a coluna principal e o tempo fica na lateral; no celular, a próxima ação e o cronômetro ficam próximos das orientações.

- `/app/mensagens`: chat interno com Geral fixado, individuais, busca, última mensagem e contadores; sidebar, Ctrl+K e Equipe e acessos. Caixa inicial com pendentes (mensagens não lidas), cartões e atalhos de um clique; filtro Todas, busca e retorno Conversas. Polling adaptativo de 3–10 segundos, pausado com aba oculta.
- `/app/tarefas`: Minhas tarefas, Tarefas da equipe, Conversas e Meus avisos; busca, situação,
  responsável e recorte pela origem. Indicadores de pendências, atrasos e revisão.
- `/app/tarefas/nova`: abre a lista com modal de criação; atalhos abrem o mesmo modal sobre a tela atual, com tarefa ou conversa avulsa ou vinculada à origem.
- `/app/tarefas/{id}`: dados, comentários, menções, anexos privados e histórico de alterações.
- `ColaboracaoController`, `ColaboracaoService`, `ColaboracaoAssunto` e `ColaboracaoRegistro`.
- Tabelas `colaboracao_assuntos`, `colaboracao_registros` e `colaboracao_avisos`.
- Atalhos nos resultados individuais e no lote, toolbar da investigação, processo e cliente.
- Menu e Ctrl+K: Tarefas e equipe. Topbar: avisos pessoais com atualização a cada 45 segundos.
- Permissão `tarefas`, independente dos demais módulos e editável na tela de equipe; chave
  ausente usa preset do papel. Operador pode trabalhar, Leitura só lê, dono/admin gerenciam.
- Avisos internos: responsável, criador e pessoas selecionadas nas menções; ator não recebe
  aviso de sua própria ação. Nenhum e-mail, WhatsApp ou mensagem externa é disparado.

## Fluxos

**Chat da equipe:** escolher membro ativo ou Geral e escrever na própria tela, sem modal.
Troca de conversa consome `spa:navegacao-local`: mantém a raiz, busca apenas JSON e preserva
busca, rascunhos, anexos e posição do histórico; URL e Voltar/Avançar ficam sob o núcleo SPA.
No celular, caixa de entrada e conversa ocupam telas separadas; o botão Conversas retorna à caixa de entrada. No desktop a lista lateral permanece disponível. Rascunhos de texto
permanecem durante trocas na mesma aba. Histórico carrega em lotes de 50; atualização incremental
busca a partir do último ID, sem lacunas. Falha preserva texto/anexos; só sucesso confirmado gera bolha. POST devolve `id` e `registro`
no mesmo contrato do histórico, com texto, autor, horário e links autorizados dos anexos.
O cursor de leitura fica separado das bolhas confirmadas pelo POST: só respostas sequenciais
avançam o cursor, e `mais` incremental dispara a próxima página imediatamente, sem pular mensagens.
`envio_id` (UUID opcional para clientes antigos) fica em `dados`; repetição do mesmo envio pelo
mesmo autor/canal devolve o registro persistido. Lock da conta serializa a criação e a deduplicação;
repetição confirmada é encontrada antes da quota, e anexos de uma corrida duplicada são removidos.
Timeouts: polling GET e POST 30 s; busca/localização GET 15 s; falhas de leitura usam espera crescente até 30 s; reconexão/retorno
à aba retomam a busca. Nenhuma repetição automática de POST.

**Respostas citadas:** ação Responder mantém autor/trecho acima do composer e permite cancelar.
`dados.resposta_id` guarda somente o ID; o servidor exige comentário no mesmo assunto autorizado.
A leitura resolve autor/trecho atual (até 240 caracteres) em lote, sem consultas por bolha.
Citação acompanha o rascunho por conversa, permanece após falha e integra a identidade do envio.
Clicar abre até 25 mensagens anteriores, original e 25 seguintes, mesmo fora do histórico carregado.

**Busca no histórico:** GET `/app/mensagens/dados?busca=...` consulta comentários do canal autorizado,
com substring literal sem distinção de maiúsculas, limite de 200 caracteres e páginas de 20 por
cursor `antes`. `%` e `_` são texto literal. Busca vazia retorna lista vazia; UI orienta digitar.
`localizar=<id>` exige mensagem no mesmo canal e devolve contexto cronológico. Esses modos nunca
confirmam leitura nem alteram o cursor incremental. Composer, arquivos, citação e histórico ficam
montados; ao fechar, restaura-se a posição de rolagem. Polling continua verificando acesso sem marcar
leitura enquanto o histórico está oculto. Abort/versionamento descartam respostas antigas; falhas
permitem nova tentativa. Destaques usam nós de texto/`mark`, nunca HTML vindo das mensagens.
Voltar à busca preserva resultados; Voltar ao histórico restaura a conversa. Sem índices/migrations
novos: a busca literal percorre o texto do canal, sem benchmark de volume extremo nesta entrega.

**Privacidade:** `chat_chave = geral` para Geral e chave canônica dos dois IDs para individual,
com `criado_por` e `chat_destinatario_id`. UNIQUE por conta/chave e lock da conta impedem duplicação.
`ColaboracaoService::visiveis` restringe individuais aos dois usuários em leitura, listagem,
avisos, rotas antigas e download. Dono/admin não veem conversas entre outros colegas. Endpoints
de tarefas não editam canais nem aceitam comentários no chat. Conversas antigas por assunto
mantêm sua visibilidade compartilhada; não viram individuais automaticamente.

**Participação:** Geral acompanha membros ativos com módulo `tarefas`; novos membros veem
histórico, removidos perdem acesso à conta anterior e deixam de receber avisos. Bloqueados,
anonimizados e pessoas sem módulo não aparecem como destinos. Leitura apenas lê; operadores e
gestores enviam. Avisos de mensagem vão ao outro participante ou à equipe atual, excluindo autor.

**Anexos do chat:** até três arquivos de 10 MB. Individual usa
`arquivos/{owner_id}/mensagens-privadas/{ano}/{mes}/{ULID}/{nome}`: conta na quota, mas não aparece
nem pode ser baixado/excluído por Meus Arquivos compartilhado. Download autorizado pelo registro
para os participantes. Geral usa armazenamento compartilhado normal. Opção interna
`ArquivoUsuarioService::armazenar(..., conversaPrivada: true)` preserva quota e lock.

**Leitura e API:** GET `/app/mensagens/dados` não cria canal; primeiro POST cria. Cabeçalho
`X-Mensagens-Leitura: 1` marca apenas registros retornados, quando conversa está visível e histórico
no fim. IDs de até 50 mensagens já carregadas (`lidos[]`) também podem confirmar leitura ao reabrir; só avisos do ator no assunto autorizado são alterados. Prefetch não marca leitura. JSON usa `private, no-store`; respostas de telas antigas são
ignoradas. Nenhuma mensagem externa é enviada.


**Confirmações:** ✓ Enviada significa persistência confirmada pelo servidor; ✓✓ Lida significa
que todos os destinatários dos avisos daquele envio confirmaram leitura (no Geral, todos os
avisados no momento do envio). Sem destinatários, permanece Enviada. `confirmar[]` aceita até 50
IDs; a consulta é restrita ao canal autorizado e ao autor, sem expor nomes ou dados de terceiros.
A caixa inicial não marca leitura. Clientes enviam confirmação só com conversa aberta, aba visível
e histórico no fim; prefetch nunca marca. Estados de até 50 envios próprios ainda não lidos são
rechecados; mensagens de páginas carregadas recebem o estado atual.

**Atualização:** `contatos=0` omite lista/cabeçalho, preservando autorização e leitura em cada GET.
Lista é renovada no próximo polling após 15 s, nas trocas e no envio. Intervalo normal varia de
3 s com atividade a 10 s ocioso; reduz requests ociosos de 12 para aproximadamente 6/min por aba.
Foi escolhido polling curto com requisições finitas: SSE de consultas existente acompanha jobs
transitórios; chat manteria conexões PHP abertas por sessão. Não foi criado stream permanente.

**Conversa:** criar título/mensagem, selecionar pessoas para mencionar e enviar. Não tem
responsável, prazo ou estados de tarefa. O atalho da mesma origem reabre uma conversa existente;
nenhuma escrita acontece no GET. Comentários podem conter até três anexos de 10 MB.

**Criação em modal:** fechar/reabrir preserva rascunho por origem, com novo formulário autorizado no servidor; salvar atualiza lista/contadores ao fundo sem fechar a confirmação. Formulário carregado sob demanda, validação JSON preservando campos, foco contido e devolvido ao atalho, Escape e trava de rolagem. Ao salvar, a confirmação oferece Abrir tarefa/conversa sem navegar automaticamente. Conversa já existente na origem é reaberta; autorização e validação continuam no servidor.

**Tarefa:** filtros, abas e paginação atualizam a região da lista. Comentários, edição e andamento enviam AJAX e recebem JSON com o fragmento autorizado, sem redirect nem reload. Campos de outros formulários com rascunho permanecem; se os dados-base mudaram, a versão antiga continua protegendo contra sobrescrita. Escritas invalidam snapshots antigos da feature para Voltar mostrar dados salvos. Responsável obrigatório, data de entrega opcional, prioridade Normal/Alta/Urgente.
Pendente → Em andamento → Em revisão → Concluída. O responsável executa e descreve a entrega.
Criador ou dono/admin revisa, aprova ou devolve para ajustes com justificativa. Também pode
cancelar, reabrir, editar dados e redistribuir. Histórico registra ator e valores antes/depois.
Data de entrega é organização interna, não cálculo de prazo judicial; atraso usa o dia brasileiro.

**Autorização:** `account_id` sempre vem de `AccountContext`, autoria do ator real, nunca do
owner apresentado pelo middleware legado. Origem é validada por conta e módulo no servidor;
responsável/menção exige membro ativo com acesso. Leitura não recebe atribuição de execução.
Revogar módulo, retirar membro ou fechar a janela de investigação impede acesso aos assuntos e
avisos vinculados. Origem excluída preserva discussão e histórico, com aviso de remoção.

**Anexos:** `ArquivoUsuarioService::armazenar` aplica quota e salva em `arquivos/{owner_id}/...`.
Download valida conta, assunto, registro e path; nenhum path enviado pelo navegador é aceito.
Arquivos permanecem na central Meus Arquivos; se removidos lá, download do comentário retorna 404.

**Concorrência:** alteração e histórico são transacionais; edição/status usa a versão do último
registro e trava a linha. Formulário velho é recusado. Prefetch SPA não busca rotas de colaboração; snapshots internos são invalidados após escrita. Prefetch não marca leitura; avisos são marcados ao abrir efetivamente o assunto.

## Produtividade da tarefa (2026-10-09)

- Criador e gestores planejam até 30 etapas (uma por linha, 200 caracteres por etapa), com estimativa opcional de 1 a 10.080 minutos. Etapas mantidas pelo título preservam a conclusão; duplicatas são correspondidas uma a uma. O plano só muda em Pendente ou Em andamento.
- Responsável, criador e gestores executam; acesso de Leitura, colegas sem atribuição e outras contas não alteram etapas nem tempo. Marcar/desmarcar exige Em andamento; tarefas com etapas pendentes não podem ser entregues para revisão. Sem etapas, o fluxo anterior permanece.
- Iniciar tarefa começa o cronômetro. Pausa/retomada não muda o status. Tempo total e sessões são acumulados por tarefa, incluindo retrabalho; continuam ao fechar a aba. Entrega para revisão, cancelamento e troca de responsável pausam automaticamente. Devolução para ajustes deixa o tempo parado até a retomada explícita.
- `ProdutividadeTarefa` guarda snapshots no JSON `dados` dos registros existentes, tipo `produtividade`: etapas, estimativa, segundos acumulados, início/ator e sessões. POST `/app/tarefas/{id}/produtividade` usa lock do assunto, versão do histórico e autorização da conta. Sem migration e sem escrita a cada segundo. O registro de cada ação preserva autoria e avisos internos.
- O navegador atualiza o mostrador a cada segundo e revalida a tela a cada 30 s enquanto visível, e ao retornar à aba. GET com `X-SPA-Prefetch` não confirma avisos nem gera visitas artificiais na trilha. Atualizações descartam respostas antigas e preservam rascunhos, foco e rolagem; planos em edição mantêm a versão anterior diante de conflito. Falhas de envio não confirmam etapas nem pausas.
- Tempo registrado auxilia organização interna: não há timesheet financeiro, exclusividade entre cronômetros de tarefas diferentes nem dedução automática de inatividade. O usuário pausa nas interrupções.

## Instalação

Sem nova migration, conforme AGENTS.md. A migration inicial existente declara o schema novo e
expõe `instalarColaboracao()`. Para banco já migrado:

```bash
docker exec oficialdata-app-1 php artisan colaboracao:instalar
docker exec oficialdata-app-1 php artisan route:cache
docker exec oficialdata-app-1 php artisan view:clear
npm run build
```

O comando cria as três tabelas ausentes e acrescenta as colunas de chat quando faltarem,
em transação e com lock, sem reexecutar a migration de usuários nem alterar dados existentes.

## Gaps / Plano de fases

- [x] 2026-10-09 — Mobile: atalhos para tempo/etapas/entrega/conversa, cronômetro compacto com ajuda expansível, etapas tocáveis na linha inteira e ações principais de 48 px em largura total.

- [x] 2026-10-09 — Refatorar detalhe da tarefa com etapas, progresso, próxima ação, estimativa e cronômetro persistente; pausa automática e atualização entre abas com rascunhos protegidos.

- [x] Responder citando mensagem, cancelar, persistir referência autorizada e localizar original fora do histórico carregado; rascunhos preservam citação.
- [x] Busca paginada no histórico completo da conversa, com contexto, destaque seguro e preservação do composer e posição do histórico.

- [x] Confirmação imediata, cursor independente, recuperação incremental, polling adaptativo, deduplicação de envio e recibos de leitura; caixa inicial e atalhos revisados.

- [x] Navegação local do chat, modal com rascunhos e lista atualizada, filtros e ações de tarefa sem refresh.
- [x] Chat com Geral, individuais privados, histórico, anexos, avisos e tela responsiva.
- [x] Tarefas e conversas independentes, vínculo opcional e autoria pessoal.
- [x] Delegação, execução, entrega, revisão, devolução, conclusão e histórico.
- [x] Comentários, menções selecionadas, anexos privados e avisos individuais.
- [x] Listagem pessoal/equipe e integração nas telas existentes.
- [x] Criação de tarefas e conversas em modal compartilhado, preservando a tela de origem.
- [x] Instalação aditiva, idempotência, rotas de tarefas e mensagens ativas e views compiladas no ambiente em execução.

Rotinas recorrentes, workflows, indicadores avançados, financeiro e colaboração entre contas
são possíveis extensões; não estão implementados neste módulo.

## Testes

Produtividade (2026-10-09): colaboração + contas **110 testes/584 asserções** aprovados em PostgreSQL de testes; Pint, sintaxe JS e build Vite aprovados. `tests/Frontend/tarefa-produtividade.test.mjs` usa Blade/CSS/JS reais e transporte sintético em Chromium: 1440/390/320 px, claro/escuro, etapas, timer avançando/parado, retomada, falha de escrita, sincronização concorrente, rascunhos, foco e alternância de tema; sem overflow/erros JS. Regressão `colaboracao-spa.test.mjs` aprovada nos seis cenários. Prévia visual em `assets-privados/tarefas-produtividade-20261009/`. Sem tarefas reais alteradas ou chamadas pagas; navegador não homologou sessão real de produção nem aparelho físico.


Citações e busca (2026-10-05): Pest colaboração + Accounts **103 testes/521 asserções**,
Pint nos dois arquivos PHP alterados, sintaxe JS e compilação Blade no container principal aprovados. Chat reexecutado após reforço do isolamento de busca/contexto entre contas: **19 testes/174 asserções**.
SPA e Blade reais com transporte/dados sintéticos em Chromium, 1440/390/320 px, claro/escuro:
busca vazia/sem resultado/falha/resposta atrasada, paginação, destaque sem XSS, contexto antigo,
citação no rascunho/troca/falha/confirmação, clique na citação/cancelamento, restauração exata de scroll, navegação Voltar/Avançar e regressões de tarefas.
Revisão visual em `/tmp/chat-busca-*` e `/tmp/chat-contexto-*`. Nenhuma mensagem real ou externa.
Backend executado em PostgreSQL de testes; navegador usa transporte sintético, sem sessão real
nem teste de carga de produção.

Regressão de conversa vazia (2026-10-05): **17 testes/140 asserções** de mensagens aprovados em banco isolado; teste novo falhou com HTTP 422 antes da correção. Geral e individual sem assunto aceitam `depois=0`, continuam sem escrita no GET e recebem a primeira mensagem; cursor negativo é recusado. A SPA também cobre canal vazio seguido de primeiro recebimento em 1440/390/320 px, claro/escuro.

Otimização e caixa de entrada (2026-10-05): colaboração + contas **100 testes/471 asserções**
aprovados; chat final **16 testes/126 asserções**, em PostgreSQL temporário exclusivo
`oficialdata_test_mensagens_spa_20261005`. Pint, sintaxe JS e build Vite aprovados.
SPA/Blade reais com dados/transporte sintéticos em Chromium, 1440/390/320 px, claro/escuro:
pendentes/Todas, atalhos e retorno, navegação/rascunhos/anexos/Voltar, envio confirmado antes do GET,
69 mensagens concorrentes em duas páginas após falha 503, ordenação e ausência de duplicatas/XSS,
✓/✓✓, alternância do tema e regressões do modal/lista/edição/status/comentários de tarefas.
Prévias revisadas em `/tmp/chat-inicio-*` e `/tmp/chat-otimizado-*`, fora de docs.

Medição por `mede custo` (requisição HTTP interna com middleware e query log, dados sintéticos de
três membros e uma mensagem; bytes JSON sem compressão; uma amostra por cenário, não benchmark
concorrente nem latência de rede):

| Cenário | Antes: ms / consultas / bytes | Depois: ms / consultas / bytes |
|---|---|---|
| Primeiro envio, sem UUID (canal novo) | 190,16 / 25 / 8 | 89,29 / 21 / 159 |
| Carga inicial | 41,30 / 18 / 638 | 62,55 / 17 / 681 |
| GET ocioso completo | 37,40 / 17 / 501 | 42,03 / 15 / 521 |
| GET ocioso compacto | inexistente | 18,66 / 10 / 47 |
| Compacto com leitura e recibo pendente | inexistente | 12,87 / 12 / 69 |
| Envio UUID em canal já existente | inexistente | 16,72 / 20 / 159 |

No log anterior, os GETs ociosos registravam 19 consultas, das quais duas montavam o cursor do
próprio instrumento; a tabela desconta essas duas. O instrumento final prepara o cursor antes
do query log. Tempos variam com aquecimento/carga: a carga inicial não apresentou ganho de latência.
O ganho está na confirmação sem outro GET, na resposta compacta (~91% menor; ~86% com recibo),
menos consultas repetidas e menos requests ociosos. O ciclo ativo cai de 5 para 3 s; o ocioso chega
a 10 s, deliberadamente. Não houve teste de carga de produção nem envio em conversas reais.


Usabilidade SPA (2026-10-05): **48 testes / 269 asserções** de colaboração aprovados em banco
temporário isolado. `node tests/Frontend/colaboracao-spa.test.mjs` usa Blade e bundle SPA reais,
com transporte/dados sintéticos, em 1440/390/320 px, claro/escuro. Confere ausência de novo request
de documento e de HTML ao trocar chat, identidade da raiz/composer/busca, respostas atrasadas,
Voltar/Avançar, rascunhos/anexos, erro e reabertura do modal, lista ao salvar, filtros, comentários,
status, edição, versões de rascunhos e retorno à lista após escrita. Fixtures geradas sem escrita
real por `tests/Frontend/fixtures/colaboracao.php`; exige build, container de teste e Playwright
já instalado em `video-demo`. Pint, sintaxe JS, build e compilação Blade aprovados.


`tests/Feature/Colaboracao/MensagensEquipeTest.php`: 11 testes/79 asserções aprovados (Geral,
autoria, canal bidirecional, isolamento inclusive do dono, endpoints legados, anexos/quota,
revogação, leitura, remoção, prefetch e paginação anterior/incremental). Colaboração + Accounts:
92 testes/399 asserções antes do último teste adicional; chat reexecutado após a extensão.
Pint, Vite e compilação Blade aprovados. Seis prévias sintéticas Chromium em 1440/390/320 px,
claro/escuro, sem overflow ou erros JS, conferindo histórico, troca, rascunhos, erro/envio e XSS.
Nenhum envio externo ou chamada paga.


`tests/Feature/Colaboracao/ColaboracaoTest.php`: opcionalidade, autoria, conta alheia, módulo,
leitura, remoção/bloqueio, janela de investigação, delegação, revisão, versões, avisos,
XSS, anexos privados e atraso na data brasileira. Regressões: `tests/Feature/Accounts/` e
`ConsultaLoteResultadoEmFocoTest.php`.

Validação final: **32 testes próprios / 145 assertions** e **58 regressões de contas e
resultado de consulta / 221 assertions**, todos aprovados em execuções sequenciais. Pint e
build Vite aprovados. Três testes de janela fechada da investigação aprovados com
`BUSCA_BENS_PUBLICA=false`. A suíte ampla de investigação ainda contém duas expectativas
antigas fora desta entrega (background literal navy e texto antigo de erro JavaScript).

Prévias sintéticas em Chromium: quatro telas em 1440/390/320 px, claro/escuro, Inter e piso
14 px, sem overflow horizontal; menções e edição conferidas. Nenhuma chamada paga.

## Decisões

- 2026-10-05 — Tarefa é opcional; conversa e menção não criam tarefa automaticamente.
- 2026-10-05 — Primeiro escopo é equipe da mesma conta, com permissão independente e gate da origem.
- 2026-10-05 — Entrega exige descrição; aprovação fica com criador ou gestor da conta.

## Log de progresso

- 2026-10-09 — Ajustes mobile da tarefa: atalhos nativos sem navegação SPA, linhas inteiras para marcar etapas, ajuda de tempo expansível e botões maiores. Chromium em 1440/390/320 px claro/escuro aprovado, incluindo âncoras, toque, ajuda, foco/rascunhos e alternância; três regressões de etapas/permissões (22 asserções) aprovadas. Mesma pasta de evidências da produtividade; dados fictícios, sem aparelho físico.

- 2026-10-09 — Detalhe da tarefa refatorado com fluxo, etapas verificáveis, estimativa e cronômetro persistido no histórico; revisão/redistribuição pausam o tempo. Testes backend/SPA e revisão desktop/celular nos dois temas aprovados; rota ativada e views atualizadas.

- 2026-10-05 — Resposta com citação persistida em `dados`, autorização por conversa, cancelamento e localização do original; rascunho e falha preservados, com Pest/Pint e SPA nos dois temas.
- 2026-10-05 — Busca literal paginada no histórico completo, contexto autorizado, destaque seguro e retorno preservando composer/rolagem; testes backend e SPA desktop/celular, claro/escuro.

- 2026-10-05 — Corrigido HTTP 422 no polling de Geral/individual nunca iniciados: `depois=0` é cursor válido de canal vazio; valores negativos continuam recusados. Regressão reproduzida antes da correção e coberta em Pest e SPA.

- 2026-10-05 — Contato selecionado usa superfície/borda azul e avatar azul sólido com iniciais brancas; avatares da caixa inicial e cabeçalho usam azul suave. Contraste e seleção revisados em desktop/celular, claro/escuro.

- 2026-10-05 — Envio confirmado imediatamente, UUID contra repetição, cursor/paginação sem lacunas, polling adaptativo e recibos ✓/✓✓; caixa de pendentes e contatos com atalhos. Backend, SPA real, tarefas, dois temas e celular validados; medições e limites registrados acima.

- 2026-10-05 — Chat passou a navegação local com histórico SPA; modal preserva rascunho e atualiza a lista; filtros/comentários/edição/status sem refresh, com guardas de concorrência. 48 testes e seis cenários Chromium com SPA real aprovados.

- 2026-10-05 — Mensagens entregues e rotas ativadas: Geral e individuais privados, anexos protegidos fora da central com quota, atualização, rascunhos e histórico; testes de conta/chat e seis prévias aprovados.

- 2026-10-05 — Criação passou a modal compartilhado; URL direta abre sobre a lista, erros preservam campos e confirmação oferece acesso ao assunto. Pint, Blade e 34 testes/164 assertions aprovados; fluxo do modal conferido no Chromium em 1440/390/320 px, claro e escuro.

- 2026-10-05 — Atalhos Tarefas e conversas e Atividade no cabeçalho de Equipe e acessos com ícones, borda, foco visível e área de toque de 44 px, responsivos e compatíveis com os temas.

- 2026-10-05 — Por orientação do usuário, Tarefas e equipe e Equipe e acessos ficam no grupo Organização da sidebar; acessos do Início e da tela de membros preservados.

- 2026-10-05 — Tela `/app/perfil/equipe` ganhou faixa “Trabalho da equipe” com atalho visível “Abrir tarefas e conversas”, respeitando o módulo.

- 2026-10-05 — Acesso facilitado: Início → Escritório → Tarefas e equipe / Conversas; Equipe e acessos direto no menu e na colaboração para gestores.

- 2026-10-05 — Implementados tarefas opcionais, conversas, delegação, revisão, histórico, anexos e avisos; integração às consultas, investigação, processos e clientes, com testes e revisão visual.

- 2026-10-05 — Instalação operacional concluída e reaplicada sem perda de dados; nove rotas, compilação Blade, build e 90 testes aprovados, com 24 prévias responsivas.

Validação dos atalhos: Blade compilado. A suíte geral de navegação contém expectativas anteriores sobre cockpit, link de monitoramento e seletor no cabeçalho; testes de ordem do menu e abas foram adequados aos acessos diretos.
