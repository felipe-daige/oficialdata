---
status: em-andamento
atualizado: 2026-09-05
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
