---
status: concluido
atualizado: 2026-10-18
owner: Codex
tags: [produtos, admin, redesign, especificacao, e2e, headless]
---

# Admin — especificação de implementação e revisão integral

## 1. Objetivo e instrução de execução

Implementar a nova área administrativa da OficialData, com sete seções, dados reais, navegação
completa e revisão em navegador headless para desktop/celular e claro/escuro. Entregar interface
funcional, testes, evidências e documentação. Esta é uma tarefa de implementação completa, não
apenas de protótipo, planejamento ou troca de CSS.

O usuário aprovou o estudo visual e pediu esta spec para encaminhar a outro agente executar
autonomamente. Ao receber o pedido de execução, trabalhar até concluir implementação, correções,
E2E e revisão final; resolver escolhas ordinárias de implementação sem depender de respostas
durante a noite. Não substituir requisitos por sugestões para uma próxima sessão. Não declarar
pronto por tempo decorrido, por ter acabado o build ou por existirem capturas.

**Esta spec escrita não significa implementação executada.** Atualizar os checkboxes conforme
evidência real. Prazo desejado é a próxima manhã; não há garantia técnica de horário. Havendo
impedimento real, concluir tudo que independe dele e registrar precisamente o que falta.

Autoridade: pedido do usuário → AGENTS.md/CLAUDE.md → esta spec → código/contratos atuais → imagens.
Corrigir divergências documentais descobertas, sem reabrir regras comerciais ou integrações.

## 2. Referências visuais e decisões fechadas

Diretório privado: `/var/www/html/assets-privados/admin-conceitos-20261018/`.

| Arquivo | Resultado obrigatório |
|---|---|
| `01-central.png` | Central do dia com prioridades, atalhos, indicadores e atividades |
| `02-contas.png` | Tabela de contas com painel contextual lateral da conta selecionada |
| `03-operacao.png` | Fila de trabalho com pedido, eventos e revisão no painel lateral |
| `04-comercial.png` | Pedidos de trial com contexto; acesso a todos os controles comerciais |
| `05-fontes-provedores.png` | Catálogo/saúde com contexto; caixa, mensalidades e tempos |
| `06-comunicacao.png` | Conversas, mensagens e contexto; acesso a clientes novos/funil/novidades |
| `07-sistema.png` | Recursos e detalhe contextual; armazenamento, mapas, bases e auditoria |

O “perfeito” do usuário e o pedido de implementar abrangem o conjunto. Não pedir nova aprovação
para as imagens 04–07. Preservar os sete arquivos; alternativas anteriores já foram eliminadas.
Não gerar mais imagens nem reconstruir o desenho a partir de outra referência.

Obrigatório acrescentar **Trilha de consultas** à Central, junto de Localizar conta, Abrir
atendimento e Consultar auditoria. A imagem 01 original foi preservada a pedido do usuário;
a ausência desse quarto atalho no bitmap não cancela o requisito.

Imagens definem composição, hierarquia e interação pretendida; nomes, contagens, valores, datas,
textos auxiliares e estados são ilustrativos. Não copiar números falsos para o produto nem
inventar dados para preencher blocos. Marca real, contratos, preços e estados vêm do sistema.
Adaptar ao design system existente e aos dois temas. Evitar telas apenas parecidas com o desenho,
com botões sem destino, painéis estáticos ou seções antigas inacessíveis.

## 3. Orientação e evidência disponível

Ler primeiro `docs/README.md`, o [README do admin](README.md), esta spec e:

- `docs/plataforma/design-system/README.md`, `sidebar.md` e `topbar.md`.
- `app/Support/AdminNav.php`, `PaletteRegistry.php`, sidebar, layout, topbar e `resources/js/spa.js`.
- Controllers/views/services dos fluxos abaixo, guiado pelas rotas registradas.
- Memórias de contas, trial, planos, WhatsApp e provedores conforme o código alterado.
  Para fonte específica, começar em `docs/provedores/origens.md`; para tribunal, no índice estadual.

Conferido em 18/10, em leitura: `route:list --path=app/admin --json` retorna **102 rotas**, das
quais **38 GET/HEAD**. Inclui formulários, redirecionamento e downloads; não são 38 itens de menu.
Existem também `/app/marketing/*` e `/app/whatsapp/*`. Revalidar ao começar.

Artefatos existentes confirmados:

| Assunto | Pontos de implementação |
|---|---|
| Menu/permissões | `AdminNav`, `EnsureAdmin`, `EnsureMarketing`, `EnsureWhatsappAcesso`, `AccountContext` |
| Central/contagens | `AdminAnalyticsController`, `AdminAnalyticsService`, `FilaOperacionalService`, `AuditoriaReceitaService` |
| Contas/pessoas | `AdminUsuariosController`, `AdminUsuariosService`, `AccountService`, `Account`, `AccountMember` |
| Escritas administrativas | `AdminAcaoService`, `AdminUsuarioAcaoController`, `AdminActionLog` |
| Trilha | `AdminTrilhaConsultasController`, `TrilhaConsultasService`, seletor de pessoa/conta |
| Demais áreas | Controllers `Admin*`, `resources/views/autenticado/admin/`, Marketing e WhatsApp |
| Respostas SPA | `RespondeAjax::isAjaxRequest()` e layout `autenticado.layouts.app` |

Node do host: v24.18.0. Playwright disponível em `video/node_modules/playwright/index.mjs`;
Chromium em `/root/.cache/ms-playwright/chromium-1243/chrome-linux64/chrome`. Descobrir novamente
se mudou; não depender desses números de versão. Não usar a configuração de vídeo como suíte
do admin: criar runner próprio e pequeno para este trabalho.

Pest/Pint executáveis confirmados no `oficialdata-app-test-1` (PHP 8.3). `phpunit.xml` força
`APP_ENV=testing`, PostgreSQL `oficialdata_test`, sessão/cache array, mail array e fila sync.
Isso não configura automaticamente um servidor HTTP para E2E. Alguns testes frontend antigos
importam `video-demo/node_modules`, enquanto a instalação confirmada está em `video/node_modules`;
resolver o runner necessário sem mover diretórios nem alterar massivamente testes alheios.

## 4. Limites de mudança e proteção do ambiente

- A working tree é compartilhada e serve produção. Inventariar alterações prévias e reler cada
  arquivo antes do patch. Não usar reset/restore/checkout de arquivos, stash global ou cópia
  antiga para regravar trabalho de outras sessões. Commits somente de hunks próprios.
- Não criar migrations, alterar schema por conveniência visual, editar vendor ou reinventar
  cobrança, acordos, permissões, fontes, estornos, emolumentos ou contratos de integração.
- Reutilizar serviços de domínio e endpoints de escrita. Novos GETs de composição/pesquisa são
  permitidos com autorização no servidor. Painel novo não autoriza um segundo caminho de escrita.
- Não alterar contas reais, conceder trial, mudar preços/gates, apagar documentos, emitir
  consultas pagas ou disparar WhatsApp/e-mail reais para provar a UI. E2E de escrita é isolado.
- Não reiniciar aplicação/worker, migrar produção ou aplicar seeds de teste nela. Sem limpeza
  global de cache compartilhado. Build final é parte da entrega; validar o manifest publicado.
- Preservar sidebar das verticais, portal da API, login e landing. Alterações compartilhadas
  necessárias têm regressão direcionada. Não impor o menu do admin ao usuário comum/marketing.
- Assets privados e evidências nunca vão para `docs/` nem para pastas públicas. Não exibir tokens,
  senhas ou PII real nos relatórios, traces ou prints compartilháveis.

## 5. Navegação final e cobertura das telas

Fonte única continua sendo `AdminNav`; derivar dela sidebar, subnav, breadcrumbs e destinos da
busca. Consolidar nove grupos em sete, mantendo a autorização de cada folha pelo ator.

| Seção | Entrada proposta | Destinos obrigatórios |
|---|---|---|
| Central | `/app/admin` | Prioridades, quatro atalhos, métricas auditáveis e atividades |
| Contas e pessoas | `/app/admin/usuarios` | Contas, Pessoas, Trilha `/app/admin/consultas`; criar/editar/ficha e ações existentes |
| Operação | **novo GET** `/app/admin/operacao` | Fila agregada, atendimento assistido, documentos/quarentena, pendências, crédito, bloqueios de cartório, LGPD, rótulos |
| Comercial | `/app/admin/qualificacoes` | Planos, acordos, comparativo, trial, kits, parâmetros `/app/admin/comercial`, cadastro |
| Fontes e provedores | `/app/admin/fontes` | Catálogo/saúde, provedores/caixa/mensalidades e tempos (Teste TJGO retirado em 19/10/2026) |
| Comunicação | `/app/whatsapp` | WhatsApp, Clientes novos `/app/marketing`, Funil, Novidades |
| Sistema | **novo GET** `/app/admin/sistema` | Visão geral, armazenamento, mapas, bases locais e auditoria |

Não reaproveitar `/app/admin/comercial` como outra página apagando o formulário de parâmetros.
Preservar nomes e caminhos existentes e `/app/admin/integracoes` como redirecionamento. GETs
adicionais para detalhes/pesquisa podem ser criados se realmente necessários, todos com gate.
Rotas estáticas novas vêm antes de parâmetros genéricos conflitantes.

Criar inventário reproduzível de **cada rota** anterior: método, nome, destino atual, grupo novo,
gate, cenário de teste e evidência. Diferenciar página, formulário, download, redirecionamento e
ação. A cobertura exige zero rota perdida; não manter cópia do menu antigo como segunda árvore.
“Mais” pode agrupar folhas menos usadas, mas elas precisam ser encontráveis por nome na busca.

Links `/app/*` usam navegação canônica; downloads, exportações e binários não entram no SPA.
Rotas públicas a partir da área logada seguem a convenção target blank sem data-link.
Entradas diretas, refresh, voltar/avançar e troca entre admin/marketing/WhatsApp/plataforma
devem reconstruir a casca correta quando necessário. Rever também o reconhecimento do contexto
nesses caminhos, hoje dividido entre sidebar, SPA e topbar.

### Busca global

Reutilizar a abertura/teclado do Ctrl+K existente e `PaletteRegistry`. A busca da casca administrativa
deve encontrar telas, contas, pessoas e pedidos internos por identificador conhecido, sem executar
consulta externa. Um campo decorativo ou somente pesquisa da tabela não cumpre o requisito.
Pode acrescentar um GET admin com resultados limitados/paginados, debounce e cancelamento.
Não pré-carregar todas as pessoas, documentos ou pedidos no HTML. Projetar apenas campos
necessários; máscaras canônicas, autorização antes da pesquisa e nenhum resultado financeiro
para marketing. Consultas parametrizadas, limite por categoria e estado vazio/erro/carregando.
Seleção leva à conta/pessoa/pedido certo, mantém escopo e não dispara escrita. ESC fecha; setas,
Enter, Tab, foco inicial/restaurado e abertura por toque funcionam.

## 6. Comportamento por seção

### Central

Fila operacional acima do negócio, usando `FilaOperacionalService` como fonte de contagem e
sem somar filas de entidades diferentes como se fossem pedidos únicos. Exibir impacto, antiguidade
quando disponível e próximo passo. Vermelho só para bloqueio real; zero e estado desconhecido
são diferentes. Não inventar saúde por falta de dados. Incluir trial conforme fila real.
Atalhos Localizar conta, Trilha de consultas, Abrir atendimento e Consultar auditoria funcionais.
Manter métricas atuais e seus detalhamentos: receita aprovada, MRR, consumo/custo quando medidos;
nunca tratar saldo promocional como receita. Período só afeta métricas temporais, não a fila.
Atividades vêm de registros existentes, com origem/data/ator; não fabricar um feed de eventos.

### Contas e pessoas

- Aba Contas agrega por conta, sem uma linha para cada membro nem duplicar saldo/assinatura.
  Mostrar conta, responsável, total de pessoas, plano efetivo e saldo real; busca, ordenação,
  paginação, filtros de plano/status e estados vazios/erro funcionam no servidor.
- Aba Pessoas lista titulares e membros, inclusive sem uso; papel e vínculo claros. Conta própria
  e participação em outra conta não devem apagar uma à outra. Identificar sem inferência por e-mail.
- Painel da conta: titular, membros, plano/acordo, saldo, uso e última atividade com a mesma
  definição da lista. Contagem de pessoas inclui titular; assentos ocupados/convites seguem
  `AccountService`, sem misturar convite com pessoa ativa. Dados desconhecidos aparecem como tal.
- Painel de pessoa distingue uso dela e total da conta. Preservar autoria histórica, inclusive
  consultas em outra conta e membros que saíram. Não promover titular a executor por descarte.
- Reaproveitar `q`, `ordenar`, `page`; acrescentar parâmetros explícitos para aba e seleção.
  `accounts.id`, `users.id` e ID de pedido são domínios distintos. Links da ficha atual continuam
  recebendo user ID; trilha preserva `user` e `escopo=conta|pessoa` existentes.
- Seleção sincronizada à URL/history; fechamento/voltar preserva filtros, página e rolagem.
  Refresh e link direto restauram o contexto. Request lento anterior não pode sobrescrever
  seleção posterior: AbortController/token de seleção e teste de corrida.
- Ficha completa, criar/editar, saldo, plano/acordo, trial, fontes sensíveis, acesso API,
  bloqueio, permissões e anonimização continuam acessíveis e com validação/auditoria existentes.

### Operação

Implementar composição de leitura que una itens das filas existentes sem criar nova tabela,
novos estados persistidos ou um segundo motor de transição. `FilaOperacionalService` atualmente
fornece totais/atalhos, não lista individual: criar serviço de leitura complementar e compartilhar
os predicados reais de cada fila para que badges, totais e itens coincidam.

Cada item carrega chave composta tipo+ID, tipo, estado original, título, timestamps, prioridade
derivada, conta/titular/executor quando existentes, valor retido quando aplicável e destinos de
detalhe/revisão/trilha. IDs iguais de filas diferentes não podem selecionar o item errado.
Dados sem conta ou autoria continuam listados sem inventar vínculo. Não forçar evento financeiro
ou trilha de consulta em tarefa interna que não os possui.

Filtros de fila, busca, ordenação e paginação antes do recorte final; não juntar primeiras páginas
independentes e chamar isso de ordenação global. Priorizar bloqueio e mais antigo; desempate
determinístico. Evitar carregar fila inteira em PHP. Estados próprios podem receber rótulo
visual compartilhado, mas conservam semântica e origem na revisão.

Painel lateral traz pedido, quem paga, quem solicitou, valor/eventos e próxima ação. “Revisar
decisão” abre o formulário correto da entidade; cancelamento não grava, validação aparece junto
do campo e confirmação usa motivo/auditoria existentes. Mostrar resolvido/atualizar contagens
somente após resposta de sucesso. Envio duplo por listeners duplicados não é aceitável.
Retentar, liberar, estornar, protocolar, entregar, casar documento e descartar mantêm contratos.
Tarefas internas conservam Kanban e suas quatro etapas, incluindo seletor acessível sem arrastar.

### Comercial

Reaproveitar solicitações de trial e sua triagem/conclusão; revisar conta, responsável e respostas
no contexto lateral. Trial atual: sete dias do Empresarial, aprovação manual, sem saldo.
Preservar recusa, erros, estados já processados e histórico. Não reintroduzir bônus pela imagem.
Planos atuais versus registros internos/históricos separados; cotas preservadas ao salvar.
Acordos editados no titular pelo endpoint existente de assinatura; membros herdam. Preservar
vigência, rótulo, cobrança por fonte, exceções e benefícios. Não trocar domínio por benefício.
Kits, comparativo, parâmetros e opções de cadastro conservam todas as funções, inclusive criar,
editar, excluir/resetar e validação. Não prometer sincronização com gateway por alteração local.

### Fontes e provedores

Tabela com filtros e detalhe lateral reutilizando o contrato atual de edição; publicação e
disponibilidade são eixos separados. Origem institucional, provider de execução e chave comercial
continuam distintos, incluindo caminhos diretos condicionais. Preservar pausa por env como
overlay read-only, controle manual/automático, limiares, previsão e estados sem medição.
Preço de venda, custo medido, base comercial, captcha e moeda não se confundem; `pronta()` não
prova saúde/homologação. Nenhuma chamada de descoberta ou teste pago por abrir a tela/painel.
Caixa/mensalidades, pós-pago, leitura explícita de saldo, fila de crédito, tempos e ferramentas
permanecem acessíveis. Não consolidar fontes/cards de produto nem alterar provedores por UX.

### Comunicação

Desktop com lista/conversa/contexto; mobile com uma área por vez, retornos claros e composer
visível com teclado/viewport reduzido. Conservar busca, filas Todas/Minhas/Aguardando/Resolvidas
quando existentes, rascunhos, anexos, erros/retry de envio, destinatário e streaming/polling.
Sair da tela cancela conexão/listeners; voltar não duplica mensagem nem polling.
Contato da conversa, lead, conta, titular e executor são relações distintas; vincular pedido
somente com evidência real, nunca extraindo um # do texto e confiando nele sem validação.
Projeção do contexto depende do ator: marketing não ganha saldo/consumo/documentos/impersonação
porque o layout da imagem de admin os comporta. Revogação individual do WhatsApp continua valendo.
Clientes novos, funil, registros de contato e novidades preservam telas/formulários completos.
Não executar disparo de marketing como etapa automática do redesign.

### Sistema

Overview composto de dados existentes, sem nova stack de monitoramento. Disco físico, uso lógico
por conta, mapas, bases e auditoria separados. Painel pode trocar de recurso sem perder contexto.
Preservar limites e formulários atuais. Teto de mapas é gasto da plataforma, não limite por plano;
atualização de bases conserva agendamento e fila existentes, sem rodar carga real como smoke.
Auditoria mantém filtros, antes/depois, motivo e ator. Não inventar backup/deploy/restart na UI.

## 7. Componentes, estado e critérios visuais

Implementar casca admin e componentes compartilhados: cabeçalho, resumo, subnav, filtros,
lista/tabela/cards, estado vazio/erro/carregando, seleção, painel e barra de ações. Views finas,
projeções nos services, sem SQL repetido em Blade. CSS sob escopo do admin; comportamento de
Marketing/WhatsApp respeita a identidade do ator. Não duplicar a sidebar/topbar por tela.
Paginar no servidor e usar agregações/eager loading para evitar N+1 por linha/fonte/pessoa.
Registrar contagem de queries/tempo em fixtures representativas e revisar crescimento com o
tamanho da página; seleção de item não deve recarregar todo o catálogo ou executar chamadas externas.
Respostas parciais seguem o contrato real do SPA (HTML onde já é HTML); JSON de endpoints novos
tem contrato explícito. Não devolver layout completo dentro do miolo nem trocar tipo legado sem teste.

Usar Inter herdada, corpo 16 px, apoio mínimo 14 px, navegação 16 px, alvos móveis ≥44 px e
campos móveis 16 px. Badges com background inline compatível; tokens de tema da plataforma.
Contraste medido: texto normal ≥4,5:1; texto grande ≥3:1; foco/controles essenciais ≥3:1.
Estados têm texto/ícone, campos com label, erros associados e aria-live nos feedbacks necessários.
Botões têm foco visível; modais fecham/restauram foco corretamente; detalhe persistente não
prende teclado como se fosse modal. Nenhuma barra fixa cobre campo, conteúdo ou foco.

Em telas largas, lista e contexto simultâneos como referências; em largura insuficiente,
detalhe ocupa a área útil e retorna à lista. Não forçar duas colunas comprimidas em 768/1024 px.
320 px mantém conteúdo e rótulos, sem reduzir fonte nem esconder ação essencial. Documento e
dinheiro formatados canonicamente; nomes extensos quebram linha. Rolagem horizontal do body é
falha; tabela excepcional pode ter contêiner explícito, mas fluxos móveis preferem cards.

Inicialização SPA idempotente, descarte de listeners/timers/streams, respostas tardias descartadas,
foco e rolagem preservados, assets versionados corretamente. Conferir snapshots/prefetch para
não reintroduzir valores antigos depois de uma ação. Telas navegam com e sem entrada SPA.

## 8. Ambiente de testes e E2E verdadeiro

Antes de qualquer teste que grave, demonstrar qual banco a aplicação **resolve**, não só qual
variável foi exportada. PostgreSQL de produção é `oficialdata`; testes usam outro banco.
O app-test monta `.env` real. `Http::fake` dentro de Pest não afeta outro processo HTTP.
`SESSION_DRIVER=array` não sustenta login entre requisições de navegador.

Preparar servidor HTTP de teste separado, loopback/porta exclusiva, código atual e assets reais:

1. Usar banco PostgreSQL dedicado `oficialdata_test_admin_e2e` ou nome exclusivo equivalente,
   sessão persistente nesse banco, cache isolado e logs/storage próprios. O runner recusa iniciar
   se ambiente não for testing ou nome/conexão resolverem para produção. Não modificar `.env` real.
2. Inicializar schema com migrations existentes e fixtures sintéticas somente nesse banco.
   Seeds determinísticos, relógio controlado quando necessário e IDs descobertos na fixture.
   Não executar RefreshDatabase concorrente no mesmo banco de outra sessão. Isolar também Pest
   se houver outra suíte usando `oficialdata_test`; não relaxar o force=true de `phpunit.xml`.
3. Servir o Laravel real, rotas reais, middlewares, CSRF, login, sessão, services e persistência.
   Preferir front-controller/runner exclusivo de teste e provider de doubles exclusivo testing.
   Nenhuma rota de login mágico, bypass de admin ou backdoor acessível em produção.
4. Fixtures incluem admin, usuário comum, marketing, WhatsApp revogado, titular com membros,
   pessoa sem uso, conta vazia, nomes longos, acordo, trial pendente/concluído, itens de cada fila,
   fontes em estados distintos, conversas e documentos sintéticos. Preparar termos/verificação
   necessários para passar pelos middlewares reais, sem desligá-los globalmente.
5. Dobrar na borda todas as integrações externas: HTTP, SDKs, robôs, shell/processos, mail,
   gateways, WhatsApp, captchas, downloads externos e jobs com efeito externo. Requisições
   inesperadas devem falhar. Permitir só servidor de teste e banco/serviços locais previstos.
   A consulta do navegador ao endpoint Laravel NÃO é interceptada nos cenários E2E principais.
6. Login pelo fluxo real com usuário sintético. Não pedir credencial pessoal do usuário para
   trabalhar à noite. Segredos de fixture/storageState ficam privados e nunca no relatório/git.
7. Verificar no banco de teste que ações e logs ocorreram uma vez e no alvo certo. Limpeza apenas
   de dados identificados do teste, sem flush/truncate em conexões não verificadas.

Se a infraestrutura dedicada não subir, continuar trabalho independente e tentar alternativa
segura no container de teste. Não chamar HTML renderizado + route.fulfill de E2E integrado.
Essa alternativa serve à revisão visual, mas o E2E permanece pendente e isso bloqueia o aceite
integral. Nada de testes declarados verdes por stub genérico que devolve sucesso para toda URL.

## 9. Matriz de testes e revisão

### Camadas obrigatórias

| Camada | O que prova | Evidência |
|---|---|---|
| Pest/HTTP | Dados, autorização, validação, transições, auditoria e projeções | Comando, exit code, contagem real e log |
| Browser integrado | Navegação, formulário real, gravação no banco teste e atualização da UI | Runner, cenário, resultado, trace em falha |
| Visual headless | Legibilidade, contraste, composição, foco/hover/disabled e tema | Capturas reais inspecionadas + medidas |
| Smoke final | Assets/build final e leitura das telas no ambiente entregue | URLs, data, resultado e limitações explícitas |

As camadas se complementam. Snapshot textual, regex de classes, screenshot ou build sozinho não
provam os demais. Teste atualizado não pode apenas trocar o rótulo antigo: validar o novo contrato.

### Viewports, temas e estados

- Sete entradas principais em **320×740, 390×844, 768×1024, 1024×768, 1440×900 e 1920×1080**, todos
  em **light/dark**: mínimo 84 combinações visuais de entrada.
- Todas as páginas internas inventariadas (listas, fichas, formulários e revisão) em 1440/390,
  nos dois temas. Downloads verificam status, autorização e conteúdo em vez de screenshot da página.
- Jornadas integradas críticas em desktop 1440 e mobile 390 × light/dark. Estado vazio, sem
  resultado, carregando, erro recuperável, item indisponível e validação cobertos por componente
  e nas jornadas que mudam de comportamento; não multiplicar screenshots idênticos sem propósito.
- Touch real no contexto mobile (`hasTouch`/`isMobile`), teclado desktop, menu móvel, painel,
  modais, safe area e composer com viewport reduzido. Testar também desktop com 200% de zoom/reflow.
- Toggle pelo botão real, persistência em reload/SPA, preferência inicial do sistema sem escolha
  salva e alternância com painel/modal aberto. Não basta injetar data-theme uma única vez.
- Verificar hover/pointer efetivos antes de afirmar cobertura do rail da sidebar; contexto
  headless que não expõe hover não prova esse ramo. Produzir cenário compatível ou declarar limite.
- Capturar e inspecionar layout completo e recortes de estados/foco. Esperar fontes, estabilidade
  do layout e resposta prevista, sem timeout longo arbitrário mascarando problema.

Em cada cenário registrar console errors, pageerror, requests falhos, respostas 4xx/5xx inesperadas,
overflow, fonte/tamanho, medidas relevantes e controle selecionado. Erros esperados de testes
negativos são identificados por cenário, não escondidos por allowlist genérica.

### Jornadas mínimas integradas

| ID | Jornada e asserções de resultado |
|---|---|
| E01 | Login sintético admin → sete grupos → cada entrada → navegação direta e SPA sem sidebar errada |
| E02 | Central → Trilha de consultas → filtros → detalhe → voltar com estado; período não esconde fila |
| E03 | Buscar conta → selecionar → painel → outra conta rápida → ficha → voltar; nunca mostra resposta antiga |
| E04 | Pessoas titular/membro/sem uso → painel → trilha escopo pessoa/conta; saldo, autoria e números corretos |
| E05 | CRUD de usuário sintético, campos inválidos/válidos; plano, acordo e saldo com motivo/cancelar/confirmar e log |
| E06 | Trial pendente → revisão → cancelar não muda → aprovação só uma vez, sete dias e nenhum saldo; já processado tratado |
| E07 | Operação por cada tipo → selecionar → revisar → estado/contagem atualizados; IDs iguais de tipos diferentes isolados |
| E08 | Consulta pendurada: simular reteste/liberação/estorno na borda, provar valores e desfecho reais do serviço existente |
| E09 | Quarentena: anexo sintético, identificação/casamento/descartar; preservação de pedido e prevenção de vínculo errado |
| E10 | Atendimento assistido: revisão, protocolo, upload/entrega e erro; sem chamada ou aviso externo real |
| E11 | Pendências: criar/editar, quatro etapas, seletor sem drag, resolver/reabrir, vencidas e exclusão no fixture |
| E12 | Fontes: filtrar/selecionar/editar, pausa por env não vira manual, automático não modifica preço; caixa/mensalidade/tempo |
| E13 | Planos/acordos/kits/parâmetros/cadastro: abrir, validar e salvar; herança/motivo e valores não enviados preservados |
| E14 | Comunicação: busca, conversa/contexto correto, rascunho, envio/anexo com borda simulada, erro/retry e sair/voltar sem duplicar |
| E15 | Marketing/funil/novidades: filtros, contato, formulário e publicação em fixture; nenhum disparo externo |
| E16 | Sistema: seleção, quota/disco distintos, mapas/teto, bases/agendamento e auditoria com dados de teste |
| E17 | Permissões: visitante, comum, membro, marketing, WhatsApp revogado; GET direto, busca e endpoints novos sem vazamento |
| E18 | Impersonação: banner, leitura permitida, escrita bloqueada, saída; ações sensíveis e LGPD só na fixture |
| E19 | Busca global: tela, conta, pessoa e pedido; vazio/erro, teclado/toque, resposta tardia e autorização |
| E20 | Fluxo de seleção/voltar/avançar/refresh em mobile e desktop; filtros, scroll, tema e deep link preservados |

Para cada ação administrativa adicional inventariada, ligar a teste existente adequado e
cenário browser da família. Ação acessível somente por subformulário também entra. Cenários
condicionais indisponíveis em produção são preparados no ambiente de teste, não omitidos.

### Regressões existentes e comandos

Revalidar caminhos antes de rodar. Usar Pest no app-test, nunca no container principal:

```bash
docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Admin tests/Unit/Admin'
docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/BonusQualificacao/AdminQualificacoesTest.php tests/Feature/Whatsapp tests/Feature/Marketing'
docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Provedores/PainelProvedoresTest.php tests/Feature/Advocacia/AdminCertidaoQuarentenaTest.php tests/Feature/Advocacia/AtendimentoAssistidoOperadorTest.php tests/Feature/Advocacia/FilaCreditoProvedorTest.php'
node --test tests/Frontend/sidebar-contexto.test.mjs tests/Frontend/sidebar-visao-foco.test.mjs
npm run build
```

Esses comandos pressupõem isolamento confirmado e ausência de concorrência no banco de teste.
São baseline, não substituto de novas regressões semânticas e do runner browser entregue.
Incluir casos de `TrilhaUsuariosEEscopoTest`, `AdminAcordosTest`, `Impersonacao*`, `ConsoleReorganizadoTest`
e navegação SPA. Corrigir expectativas antigas de seis grupos para sete com verificação de
destinos/permissões. Não apagar teste que expôs regressão para deixar a suíte verde.
Pint somente nos PHP alterados. Rodar regressões adicionais de cobrança/entitlements quando o
caminho executado for afetado; não gastar a noite rodando fontes externas ou suíte indiscriminada.

## 10. Sequência de trabalho e pontos de controle

- [x] **F0 — Baseline:** git diff prévio, inventário de rotas/views, imagens vistas, baseline dos
  testes relevantes, conexão de teste comprovada e harness HTTP/headless funcionando. Preparar
  fixtures e diretório de evidências. Resolver infraestrutura cedo, antes de refatorar sete áreas.
- [x] **F1 — Casca e navegação:** sete grupos, gates por folha, subnav, breadcrumbs, busca global,
  componentes e tema. Validar E01/E17/E19 e mobile; nenhuma folha órfã.
- [x] **F2 — Central e Contas:** dados reais, atalho Trilha, lista/contexto, escopos, CRUD/ficha e
  preservação de estado. E02–E06/E20 e revisão visual antes de propagar padrão.
- [x] **F3 — Operação:** composição de filas, prioridade/paginação, painel e caminhos de revisão.
  E07–E11, valores/contagens e contratos de escrita preservados.
- [x] **F4 — Demais áreas:** Comercial, Fontes, Comunicação e Sistema, todas as subpáginas e ações;
  E12–E16/E18. Sem deixar telas antigas fora do novo padrão por serem menos visíveis.
- [x] **F5 — Revisão integral:** inventário completo, matrix visual, teclado/toque/tema e jornadas;
  inspecionar capturas, corrigir falhas e rerodar cenários afetados. Validar regressões compartilhadas.
- [x] **F6 — Build e entrega:** build final do estado entregue, smoke final, revisão após última
  mudança, docs/backlog, commits de hunks próprios, evidências e relatório de aceite.

Commits pequenos e coerentes com docs no mesmo commit, sem capturar alterações de outras sessões.
Se precisar trabalhar em cópia isolada para ensaio, montar explicitamente código/assets certos no
servidor de teste; não validar uma cópia e publicar outra sem revalidar. Não substituir trabalho
concluído por screenshot/mockup nem encerrar ao concluir só a casca.

## 11. Evidências, revisão final e definição de pronto

Salvar binários, traces, JSONs, inventário e logs sanitizados em
`assets-privados/admin-redesign-validacao/<execucao>/`. Testes/runner reutilizáveis em
`tests/Browser/Admin/` e suporte em `tests/Support/` ou estrutura existente equivalente.
Não deixar o único runner em `/tmp`; documentar o comando exato de preparação e execução, sem segredos.

Relatório estruturado contém: revisão/commit, hora, ambiente/baseURL, isolamento verificado,
comandos e exit codes, contagens passed/failed/skipped por camada, inventário de destinos,
viewports/temas, cenário → arquivo de captura/trace, defeitos encontrados/correção/reteste e
limitações. “Skipped” ou simulado é discriminado. Caminho de arquivo sem execução não é evidência.
Status do relatório só vira concluído se os requisitos abaixo forem verdadeiros.

Fazer uma passada final de revisão do código e do produto após o último fix, conferindo
permissões, autoria/caixa, URLs, regressões SPA, listeners, queries e estados móveis; abrir as
capturas, não apenas produzi-las. Se houver outro agente revisor autorizado no ambiente, pode
usá-lo; não é necessário e não substitui a revisão do resultado efetivamente entregue.

Checklist de aceite integral:

- [x] Sete seções implementadas, fiéis à composição aprovada, com dados e ações reais.
- [x] Todas as rotas/folhas anteriores mapeadas e funcionais; sem perda de formulários/downloads.
- [x] Central tem o quarto atalho e métricas auditáveis sem receita promocional fictícia.
- [x] Contas/contexto e Operação/contexto funcionam, inclusive seleção rápida e retorno móvel.
- [x] Busca global, permissões por ator, trilha e transições existentes testadas.
- [x] Nenhuma migration, regra comercial ou contrato externo alterado para acomodar desenho.
- [x] E2E integrado prova Laravel+sessão+CSRF+DB teste; efeitos externos simulados somente na borda.
- [x] 84 combinações principais e páginas internas revisadas nos dois temas; zero overflow de body,
  erro JS inesperado, CTA sem destino, foco encoberto ou texto abaixo do piso.
- [x] Jornadas críticas passam em desktop/celular light/dark; cenários negativos provam bloqueios.
- [x] Testes apropriados/Pint/build passam; falhas prévias distinguíveis, sem regressão introduzida.
- [x] Build/manifest/assets finais conferidos, leitura final no ambiente entregue e sem ação real
  de cobrança, consulta paga, envio de mensagem ou alteração de cliente como teste.
- [x] Evidências completas, runner reproduzível, docs atualizados e commits só do próprio trabalho.

Entregar ao usuário resumo curto com telas/URLs, mudanças principais, testes realmente executados,
contagens, link do relatório/capturas e riscos/pendências reais. Não escrever “tudo pronto e E2E”
se houve só HTML simulado, se faltou autenticação real no servidor de teste ou se há fluxo crítico
sem evidência. Defeitos críticos ou ações inacessíveis significam trabalho ainda em andamento.

## 12. Registro e manutenção

Durante a execução, marcar fases acima e atualizar status/data/log do README do admin no mesmo
commit. `docs/backlog.md` recebe uma linha. Ajustar memórias de sidebar/topbar/design system e
features efetivamente afetadas, sem duplicar contratos ou colocar evidências binárias em docs.
Esta spec permanece junto do produto como contrato de aceite; resultado resumido vive no README.

Log: 18/10/2026 — Spec escrita com inventário verificado, critérios de implementação integral,
E2E isolado, matriz headless e evidências. Nenhuma implementação/teste do redesign executado nesta etapa.

## Execução concluída — 18/10/2026

O aceite, comandos, evidências e limites estão no [README](README.md#aceite-e-reprodução).
Pedido posterior do usuário prevalece sobre a imagem inicial: KPIs são atalhos no topo, com
receita/MRR restritos a pagamentos aprovados e saldo sem admins ou duplicação por assento.
Marketing e identidade/rascunhos do WhatsApp fazem parte da entrega. Trials continuam sete dias
sem saldo; o plano efetivo segue a configuração/comercial vigente, sem redefinição pelo redesign.

102 rotas anteriores preservadas, 106 rotas administrativas publicadas, 84 combinações principais,
164 verificações internas, E01–E20 em quatro modos com retestes registrados, 44 invariantes de
persistência e 611 regressões aprovadas, seguidas de 54 retestes. Build/Pint/frontend aprovados.
As 29 falhas comerciais anteriores de Entitlements foram reproduzidas no baseline e permanecem
explicitamente fora da afirmação de suíte verde; nenhuma falha deste aceite foi ocultada.

Log: 18/10/2026 — Implementação, correções e revisão final concluídas; os registros anteriores
“sem implementação” descrevem apenas a etapa inicial de especificação. Evidências privadas em
`assets-privados/admin-redesign-validacao/20261018/`, sem credenciais de produção nos testes.
