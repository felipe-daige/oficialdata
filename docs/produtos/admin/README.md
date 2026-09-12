---
status: em-andamento
atualizado: 2026-09-12
owner: Codex
tags: [produtos, admin]
---

# Admin Console

> **Status:** em andamento
> **Owner:** Codex
> **Backlog:** `docs/backlog.md` -> "Admin console"

## Contexto
A area `/app/admin` concentra as telas operacionais internas da OficialData. As views usam o layout autenticado e a subnav compartilhada `autenticado.admin.partials.nav`.

## Estado atual / Arquitetura
Rotas sob `/app/admin` usam `EnsureAdmin`. As principais views ficam em `resources/views/autenticado/admin/`.

### Acordos comerciais por conta

**Console próprio (2026-09-11):** `/app/admin/acordos` (Comercial → Acordos personalizados) lista
TODA conta com condição negociada — nome, cobrança, assentos ocupados/inclusos, vigência,
mensalidade e estado — e concede acordo novo pela conta responsável. O formulário é o mesmo partial
da ficha e **posta no mesmo endpoint** (`app.admin.usuarios.assinatura`): a tela é leitura e
navegação, nunca um segundo caminho de escrita. Assentos vêm do `AccountService` (membros +
convites em aberto), nunca de contagem própria. Antes dela, uma concessão só reaparecia se alguém
abrisse a ficha certa por acaso.

**Nome do acordo:** `acordo_personalizado.rotulo` (60 caracteres) substitui "Personalizado" em toda
tela que exibe plano, resolvido em `EntitlementService::planFor()`. O rótulo é do contrato; a linha
de plano `personalizado` continua única.

🔴 **Cortesia não cobre emolumento de cartório.** A cobrança padrão `cortesia` degrada para `custo`
(margem 0) em toda `FontePrecoDinamico` — matrícula, inteiro teor, pesquisa prévia de bens, certidão
de óbito —, porque o valor é do cartório e sai da nossa conta PJ. A exceção escrita naquela fonte
continua soberana e pode zerá-la de propósito. Regra em `AcordoComercial::regra()`.

Corporativo com assinatura vigente já cobra ao custo, sem precisar de acordo especial. Trial concede recursos, mas cobra investigação a R$ 1 por fonte. Use Personalizado para condições diferentes dessas regras; domínio de e-mail não concede benefício.

Em Usuários → Plano e assinatura → Personalizado, admin define cobrança padrão (tabela, custo ou
cortesia), exceções por fonte (incluindo preço fixo), liberação do Cenprot Nacional, assentos,
armazenamento e benefícios de API, Clearance, score e agenda. O campo de busca localiza fontes.
Prazo pode ser por meses ou data exata, sem teto de anos; status cancelada revoga o acordo. Campos
vazios de benefícios herdam o plano. A mensalidade fica registrada para cobrança administrativa.

A edição deve ocorrer no dono; membros herdam as condições. Regras ficam no JSON existente
`account_subscriptions.acordo_personalizado`, com auditoria de antes/depois e motivo. Não há concessão
por domínio nem novo saldo automático. Acordo ao custo usa a cotação para emolumentos; custo desconhecido
usa tabela. Cortesia total sem exceção cobrada inclui os demais produtos; nos outros modos, serviços
fora do catálogo mantêm sua tabela. Testes: `AcordoComercialTest`, `PlanoPersonalizadoTest`,
`AcordoCortesiaRepasseTest` e `AdminAcordosTest`.

### Trilha de consultas por usuário

Em `/app/admin/consultas?user={id}`, o filtro reúne lotes da conta própria e os executados pelo usuário em outras contas. A autoria vem de `credit_transactions.actor_user_id` ligado ao lote ou do evento `consulta_criada` em `account_activity_logs`. Não depende do vínculo atual na equipe, nem atribui ao membro todas as consultas dos colegas.

**O seletor lista TODA pessoa do sistema (2026-09-12), agrupada pela conta dela, com o dono marcado
`★` e a contagem de lotes ao lado — inclusive `(0)`.** Antes ele era montado a partir da evidência,
então assento que nunca consultou não existia na tela; para o operador, "não aparece" é
indistinguível de "não usou" e de "a trilha quebrou". Num escritório com 12 logins em 2 contas,
8 sumiam do seletor. Zero é resposta; ausência não é. Fonte: `usuariosDaTrilha()`, com `LEFT JOIN`
nos dois lados (pessoa sem conta e pessoa sem lote continuam listadas).

**O alvo do clique é que diz o recorte** — não existe um segundo campo "Mostrar". A linha da CONTA
aplica `escopo=conta`; a de uma pessoa aplica `escopo=pessoa`:

| `escopo` | O que aparece |
|---|---|
| `conta` (padrão) | Tudo que a CONTA consumiu — dono e assentos juntos —, mais o que a pessoa executou em conta de terceiro |
| `pessoa` | Só o que ela mesma pediu; no DONO entram também os lotes sem nenhum registro de autoria, que é dele que o dinheiro saiu |

Conta inteira é o padrão porque o lote é sempre cobrado do dono e executado por qualquer assento.

**Desenho do seletor** (`_seletor-pessoa.blade.php`): popover no idioma `data-pop` do app, com busca
por nome/e-mail/conta, contas ordenadas por USO (25 contas, a maioria de uma pessoa — em ordem
alfabética os escritórios ficavam no meio delas) e assentos indentados sob o dono. A contagem do
dono leva o rótulo **"na conta"**, e só quando há assentos: sem ele, a Mariana aparecia com 8 ao
lado do nome numa conta em que o uso próprio dela é **zero**. Assento sem consulta mostra `—`, não
some. Escolher uma linha já aplica o filtro, levando fonte, período e busca que estavam na tela.

**Celular (2026-09-12).** O painel ocupa a largura toda da barra abaixo de 768px, a linha volta a
44px em `(pointer: coarse)` e o card do pedido deixa de repetir a conta: o e-mail do titular, o
rótulo "Conta responsável" e o e-mail do executor são `trilha-so-desktop`. Eram 4 linhas iguais em
todo card — o card caiu de **305px para 240px** num viewport de 390, e o que identifica (o nome,
que é o link do filtro) ficou.

🔴 **Hidden não conta como filtro por padrão** — `_token`, `page` e `tab_id` não são filtro —, e o
seletor guarda a pessoa escolhida exatamente num hidden. O acordeão do celular passou a mostrar só
"Filtros", sem número, com a lista já recortada. Quem é filtro agora se declara com `data-filtro`
(`public/js/mobile-filters.js`), e `user` e `lote` levam o atributo. Contrato travado nos dois
lados: `tests/Frontend/mobile-filters-contagem.test.mjs` (4 casos, `node`) e a guarda de fiação em
`TrilhaUsuariosEEscopoTest`.

### Três pernas de autoria

| Perna | Cobre | Desde |
|---|---|---|
| `credit_transactions.actor_user_id` + `source_id` do lote | toda consulta PAGA | 2026-09-12 (a amarra do débito) |
| `account_activity_logs.acao = 'consulta_criada'` | toda consulta, paga ou grátis | 2026-09-09 |
| `pagina_vista` em `/app/consulta/lote/{id}` até **5s** depois de o lote nascer | a consulta GRÁTIS antiga, que não deixa débito | retroativo |

🔴 A terceira existe porque consulta grátis anterior a 2026-09-09 não tinha rastro legível nenhum:
o lote caía no dono por descarte e a tela dizia que o titular consultou quando foi um assento (lote
#535 — quem executou foi a Cecília, e a trilha respondia "Mariana"). O caminho carrega o ID, então
não há adivinhação de lote; o que precisa de trava é o tempo, porque abrir o lote de um colega meia
hora depois é leitura, não autoria. Cinco segundos é o redirect do `executar` e nada mais — em
produção recuperou 31 lotes, nenhum com dois atores.


A tela identifica a conta responsável e os executores, com o mesmo recorte nos lotes, fontes, resumo e pedidos em andamento. Consultas novas registram autoria mesmo sem débito; histórico antigo só identifica executor quando existe evidência persistida. Testes em `AdminTrilhaConsultasTest` cobrem autoria compartilhada, contagem sem duplicação e saída da equipe.

🔴 **A perna do ledger esteve MORTA até 2026-09-12, e o filtro não listava assento nenhum.** O débito
sai antes de o lote existir (o lote é o comprovante do que foi cobrado), então `source_type`/`source_id`
ficavam nulos e o `JOIN` de autoria nunca casava; a outra perna, o log `consulta_criada`, só existe
desde 2026-09-09. Na prática o filtro mostrava só donos de conta: 11 consultas de 3 assentos das contas
35 e 37 estavam invisíveis, e o operador concluía que ninguém da equipe tinha consultado. Hoje os cinco
pontos que abrem `ConsultaLote` chamam `SaldoService::vincularOrigem()` logo depois do `create()`, e o
histórico foi reconciliado por `saldo:vincular-debitos-orfaos` (157 débitos, 28 estornos). Quem for
ampliar a trilha: **teste que monta a linha do ledger na mão não prova nada aqui** — foi exatamente o
que deixou o defeito passar. Exercitar o serviço que cobra (`ExecutarLoteAvulsoService`,
`ClearanceLoteService`) é o que pega.


## Kanban de desenvolvimento
`/app/admin/pendencias` organiza tarefas compartilhadas em Backlog (`aberta`),
Em desenvolvimento (`em_desenvolvimento`), Em revisão (`em_revisao`) e Concluído
(`resolvida`). Arrastar ou usar o seletor salva via PATCH sem recarregar; busca por título/contexto
e filtro de vencidas funcionam no quadro inteiro. Criação, edição de critérios de aceite,
lembrete e exclusão permanecem disponíveis. Todas as concluídas são exibidas.
Não há ordenação manual dentro das colunas: a carga prioriza lembretes vencidos.
Concluir registra autor/data; sair de Concluído limpa esses campos. Etapas intermediárias
contam como abertas nos indicadores e lembretes. Usa a coluna status existente, sem migration.

## Gaps / Plano de fases
- [x] Gerenciar acordos por conta: regras por fonte, prazo exato, benefícios, limites e Cenprot.
- [x] Incluir consultas executadas em contas compartilhadas na trilha do usuário, com conta responsável e executor identificados.
- [x] Transformar pendências em Kanban com quatro etapas, movimentação persistente, edição, busca e filtro de vencidas.
- [x] Tornar toda a area `/app/admin/*` utilizavel em celulares: subnavegacao rolavel, formularios sem zoom no iOS, tabelas em cards, acoes empilhadas e modais adaptados ao viewport.
- [x] Padronizar largura das views admin, alinhando Comercial, Detalhe de usuario e Auditoria ao mesmo comportamento visual das demais abas (era `max-w-7xl`; desde 2026-08-16 e a sidebar retratil, `w-full`).
- [x] Redesenhar o detalhe de usuario em `/app/admin/usuarios/{id}` como cockpit operacional: conta/acesso, financeiro, uso, acoes controladas e auditoria.
- [x] Melhorar `/app/admin/pendencias` com lista priorizada, formulario lateral e resolvidas escaneaveis.
- [x] Adicionar Mensageria / E-mail ao catalogo de status em `/app/admin/integracoes` (hoje `/app/admin/fontes`) ([task](integracoes-mensageria-email.md)).
- [x] Transformar `/app/admin/usuarios` em CRUD operacional: criar usuario, editar perfil/acesso, alterar assinatura/plano, ajustar trial, anonimizar conta preservando dados fiscais e gerenciar usuario existente por modal rapido na listagem.
- [x] Melhorar a confirmação de exclusão/anonimização de usuário com modal contextual, resumo de impactos e confirmação explícita por `ANONIMIZAR`.
- [x] Adicionar monitoramento de armazenamento em `/app/admin/armazenamento`, separando saúde física da VPS e quota lógica por conta ([task](armazenamento.md)).
- [x] Transformar `/app/admin` em uma visão geral simples e útil, com KPIs executivos,
  alertas operacionais acionáveis e resumos comercial/de uso ([task](dashboard-visao-geral.md)).
- [x] Reorganizar o console: 13 abas planas → 6 grupos com subaba, Fontes absorve Integrações,
  Visão Geral vira fila de trabalho, quarentena filtra ruído e rótulos convergem
  ([task](reorganizacao-console.md)).

## Testes
Kanban: 19 testes / 72 asserções em `AdminPendenciaHttpTest` e `AdminPendenciaModelTest` cobrem etapas, conclusão/reabertura, validação, autorização e renderização SPA. Demais alterações visuais: Validacao recomendada: navegar por `/app/admin`, `/app/admin/usuarios`, `/app/admin/comercial`, `/app/admin/auditoria`, `/app/admin/pendencias` e `/app/admin/fontes` e comparar largura/espacamento. (`/app/admin/integracoes` redireciona para `/app/admin/fontes` desde 2026-08-10.)

Responsividade: validar em 320 px, 375 px e 768 px; confirmar ausencia de rolagem horizontal da pagina, acesso a todas as abas da subnav, campos e botoes com area de toque adequada, tabelas legiveis como cards e modais contidos na altura visivel.

Detalhe de usuario: validar `/app/admin/usuarios/{id}` com usuario comum, admin, bloqueado, com e sem pagamentos/atividade. Testes focados em `tests/Feature/Admin/AdminUsuariosHttpTest.php`, `tests/Feature/Admin/AdminUsuariosServiceTest.php` e `tests/Feature/Admin/AdminUsuarioShowAcoesTest.php`.

CRUD de usuarios: validar criacao por admin, edicao de dados cadastrais, troca de plano/assinatura, ajuste de trial, bloqueio contra auto-exclusao e trilha em `admin_action_logs`.

Armazenamento: validar leitura física do volume local, faixas 70/85 e paridade do uso por conta com `/app/arquivos`. Testes focados em `tests/Feature/Admin/AdminArmazenamentoTest.php`.

Visão geral: validar filtros de período, KPIs, saúde de disco, pendências e integrações,
além dos links para as telas responsáveis. Testes focados em
`tests/Feature/Admin/AdminAnalyticsServiceTest.php` e `tests/Feature/Admin/AdminConsoleHttpTest.php`.

## Decisoes ja tomadas
- 2026-09-11 - A trilha DIZ quando uma fonte foi re-executada (`consultas:backfill-fonte`), com a hora, o status que ela tinha antes e o motivo, e soma as chamadas pagas da mesma fonte no pedido ("R$ 0,48 · 2 chamadas"). Medido no lote 622: sem isso a linha da CEAT se apresentava como uma consulta que deu certo as 23:55, escondendo o `607` de R$ 0,24 das 13:34, o estorno ao cliente e a segunda chamada paga por nos. O sinal sai de `_fontes_meta.<fonte>.backfill`, que o comando ja gravava e ninguem lia. A coluna Codigo mostra a SEQUENCIA das chamadas (`607 → 200`, em ambar): vem do ledger, agregada na ordem do relogio, e do `backfill.codigo_anterior`, que o comando le ANTES de apagar `_fontes_erro` — senao o codigo que falhou morria exatamente quando a pergunta nasce.
- 2026-08-16 - O container padrao das views admin autenticadas e `w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8` (era `max-w-7xl mx-auto ...` desde 2026-07-08): com a sidebar retratil, o espaco que o rail devolve tem que virar conteudo. O que `/app/admin/comercial` fazia sozinho desde 2026-07-15 virou a regra. **Exceção:** formulario de coluna unica continua centrado — `planos-editar` (`4xl`; a barra fixa de salvar é `position: fixed`, logo centrada na viewport — fica ~32px à esquerda do form, desalinhamento conhecido e pré-existente), `usuarios/edit` (`5xl`), `usuarios/create` (`7xl`), `kits-editar` (`3xl`).
- 2026-07-08 - O detalhe de usuario continua sem migrations e sem novas rotas; metricas novas sao derivadas no `AdminUsuariosService` e acoes sensiveis permanecem na pagina com confirmacao.
- 2026-07-10 - Exclusao admin de usuario deve seguir o padrao LGPD do projeto: anonimizar PII e bloquear login, preservando dados fiscais e trilhas.
- 2026-07-10 - Alteracao de plano pelo admin atua em `account_subscriptions` local e nao sincroniza Mercado Pago; quando a cobranca real existir, o operador deve ajustar o MP separadamente.
- 2026-07-10 - A exclusao/anonimizacao admin usa modal contextual no front, mas a garantia de seguranca continua no backend: motivo obrigatorio e `confirmacao=ANONIMIZAR`.
- 2026-07-13 - O painel de armazenamento mantém duas métricas explicitamente separadas: disco físico inteiro da VPS e consumo lógico da quota por conta. Alertas são visuais em 70%/85%, sem histórico ou notificação automática.
- 2026-07-13 - A visão geral admin é um cockpit de leitura e decisão: sem gráficos,
  com período aplicado somente às métricas temporais e atalhos para cada problema operacional.

## Decisoes em aberto
Nenhuma.

## Log de progresso
- 2026-09-11 — Console `/app/admin/acordos` (lista, concessão e nome próprio do acordo) e cortesia
  que para no emolumento de cartório. Plano `personalizado` seedado em produção pela primeira vez.
- 2026-09-10 — Gestão de acordos comerciais por conta com preço de custo, cortesia, preço fixo, benefícios e vigência auditada.
- 2026-09-09 — Trilha por dono ou executor histórico, incluindo contas compartilhadas e consultas sem débito; filtro, resumo, paginação e pedidos em andamento consistentes.
- 2026-09-09 — Trial Corporativo: extensão pela data de expiração sem limite de duração ou novo saldo, inclusive saldo zerado; campos monetários aceitam centavos.
- 2026-09-05 — Pendências convertidas em Kanban de desenvolvimento; etapas persistentes, edição, busca, filtro de vencidas e alternativa acessível ao arrastar.
- 2026-07-15 - Comercial deixou o card central `max-w-5xl`, passou a largura total e ganhou bloco DANFE único com comparação padrão × valor em uso; 9 testes / 22 asserções verdes. Detalhe em [`comercial-full-width.md`](comercial-full-width.md).
- 2026-07-13 - `/app/admin` redesenhado no padrão DANFE Modernizado: quatro KPIs,
  operação agora (disco, pendências e integrações), comercial/conversão e uso do produto;
  ApexCharts removido. 14 testes focados / 75 asserções verdes junto ao armazenamento.
- 2026-07-13 - `/app/admin/armazenamento` implementado com saúde do disco, espaço livre, uso lógico agregado e tabela pesquisável por conta; detalhe em [`armazenamento.md`](armazenamento.md).
- 2026-07-10 - Adaptacao mobile transversal concluida em `/app/admin/*`: subnav horizontal com alvos de toque, inputs de 16 px/44 px no mobile, planos e auditoria em cards, grids responsivos, acoes full-width, modais limitados por `100dvh` e barra fixa de edicao com safe area. Build Vite, compilacao Blade e 49 testes focados do admin passaram.
- 2026-07-10 - Cards de `/app/admin/usuarios` refinados para celular: identidade ganhou cabecalho proprio, dados operacionais foram organizados em grade compacta de duas colunas, acoes ficaram lado a lado e o modal rapido passou a ocupar corretamente a largura util com rodape reduzido.
- 2026-07-10 - CRUD operacional de usuarios entregue: create/edit, assinatura/plano local, trial, anonimização LGPD, logs administrativos e testes focados adicionados. A listagem ganhou modal rapido ao clicar no nome/gerenciar para alterar plano e saldo de usuarios existentes sem sair da tela.
- 2026-07-10 - Confirmacao nativa de exclusao substituida por modal contextual reutilizavel em `_delete_zone.blade.php`, com impactos separados entre alterado/preservado e botao final bloqueado ate `ANONIMIZAR`.
- 2026-07-08 - Comercial, Detalhe de usuario e Auditoria alinhadas ao container full-width admin.
- 2026-07-08 - Detalhe de usuario redesenhado com KPIs, blocos operacionais, painel de acoes controladas e empty states.
- 2026-07-08 - Corrigido erro 500 em `/app/admin/auditoria`: `AdminUsuarioAcaoController` restaurado e view de detalhe de usuario recriada.
- 2026-07-08 - Auditoria alinhada ao design das outras views admin: header padrao, descricao, nav e tabela com thead cinza/badge de acao.
- 2026-07-08 - Pendencias redesenhada com foco em vencidas, form lateral e lista de resolvidas. Cards de KPI removidos para reduzir ruido visual.
- 2026-07-08 - Iniciada inclusao de Mensageria / E-mail no catalogo de integracoes admin.
- 2026-07-08 - Mensageria / E-mail adicionada ao catalogo de integracoes e criada no banco como status Operacional.
