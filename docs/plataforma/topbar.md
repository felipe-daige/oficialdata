---
status: concluido
atualizado: 2026-12-20
owner: Felipe / Claude
tags: [plataforma, topbar, navegacao, novidades]
---

# Topbar da área logada

## Faixa móvel em Consultas

- [x] Com o tour ativo e as sete ações presentes, a faixa de ações pode ocupar a segunda linha. De 320 a 355 px, as margens laterais de 6 px deixam espaço para sete botões de 44 px, sem rolagem horizontal.

## Faixa móvel em uma linha — 26/10/2026

- [x] A faixa do celular (abaixo de 768 px) é sticky em toda tela e ocupava ~121 px de 844 em duas linhas. Agora é **uma linha de 69 px**: menu, troca de espaço (API), novidades, avisos da equipe, sino, tema e perfil; a logo volta de 480 px para cima. Em 320 px tudo ainda cabe numa linha; se não couber, as ações quebram para a segunda (a altura é mínima, não fixa: `--app-mobile-header-height: 64px`).
- [x] **Recolhe ao rolar** para baixo e volta ao rolar para cima (`topbar.js`, classe `mobile-auth-topbar--recolhida`). O sentido conta por acumulado de 24 px; não recolhe perto do topo, com o painel de novidades aberto, com o menu aberto ou com foco na faixa, e reaparece a cada tela nova do SPA. Sem `transform` em repouso, para o painel de novidades (fixo) continuar preso à tela.
- [x] **Plano e cotas** saíram da faixa e moram no topo do menu lateral no celular (`.sidebar__plano-movel` em `x-sidebar.layout`, cores do fundo navy em `sidebar.css`). É o mesmo partial do header, então a atualização do `topbar.js` alcança as duas cópias. Console (admin, marketing, WhatsApp) não ganha o bloco, igual ao header dele.
- [x] O tour "em breve" saiu do celular; no desktop continua. Decisão do Felipe em 26/10/2026, que substitui a de manter todos os controles em duas linhas (18/10).

Log 26/10/2026 — `TopbarTest` (+3), `PortalApiTest` (banco da API) verdes; `SidebarTest` com as mesmas 4 falhas de antes da mudança (menu Bens/monitoramento/chip de visão), conferidas desfazendo o trecho. Chrome headless com a ficha real de processo e o portal API: 390/320/600/1440 px, claro/escuro, recolher e voltar ao rolar, menu aberto e painel de novidades. Prints em `assets-privados/processo-ficha-cabecalho-20261026/`.

## Console administrativo — 18/10/2026

- [x] 19/10/2026 — Atalho de WhatsApp removido do cabeçalho por solicitação do usuário. No celular, sua posição passa à troca Plataforma ↔ API para todos os usuários; ícone de 44 px, nome acessível e formulário POST/CSRF compartilhados com o desktop.

- [x] Em Admin, Marketing e WhatsApp, o admin usa busca interna por conta, pessoa, pedido ou tela; o marketing vê “Relacionamento com clientes”. Saldo, recarga, plano pessoal, tour e aviso cadastral pessoal saem dessa casca. As demais áreas conservam a topbar do produto.
- [x] Controles de 44 px; em 320 px as ações ocupam segunda linha, sem esconder notificações, equipe, tema ou perfil. Paleta mantém foco, Escape e descarte de respostas atrasadas; servidor autoriza pelo ator.

Log 18/10/2026 — Cabeçalho do console validado em seis larguras e dois temas, navegação integrada e regressões compartilhadas. [Execução e evidências](../produtos/admin/README.md).

## Estrutura única e borda alinhada — 16/10/2026

- [x] Plataforma e API usam o mesmo header desktop e móvel, plano/cota, saldo/recarga, avatar e troca de espaço. A borda da faixa de 64 px encontra exatamente a marca da sidebar; aviso de cadastro ocupa faixa abaixo. O portal só muda cores, destinos e atalhos próprios.

Log 16/10/2026 — 43 testes/288 asserções, Pint e Chromium claro/escuro em quatro larguras. [Contrato e evidências](api/area-isolada.md#encontro-entre-header-e-sidebar--16102026).

## Geometria compartilhada — 16/10/2026

- [x] `/app` e API usam `x-layout.header` e os tokens de `public/css/layout-canonico.css`: mínimo de 64 px no desktop, controles de 44 px e faixa móvel em duas linhas com mínimo de 120 px. Avisos e conteúdo continuam aumentando a altura naturalmente. **Espaço API** passa a usar `x-icone-api` (terminal SVG de 20 px), preservando POST de troca e posição.

Log 16/10/2026 — Componentes e medidas compartilhados com a API; [contrato e validação](api/area-isolada.md#casca-compartilhada-com-o-portal-api--16102026).

## Troca para o espaço API — 16/10/2026

- [x] Botão **Espaço API** próprio no desktop, entre plano/cotas e os controles, separado dos ícones de notificações; troca por POST e preserva a visão profissional. No cabeçalho móvel voltou em 19/10/2026, a pedido do Felipe, como primeiro controle da linha de ações. [Contrato do portal](api/area-isolada.md).

Log 16/10/2026 — Posição revisada por orientação do usuário; login/saldo/cota compartilhados, sem emissão ou chamada paga. Chromium em 1440/390/320 px, claro/escuro: foco e largura conferidos; header móvel sem o botão e acesso pelo menu. Evidências em `assets-privados/api-portal-20261016/`.

## Foco no celular — 16/10/2026

- [x] `topbar.js` observa a altura real da faixa móvel com `ResizeObserver` e atualiza somente `scroll-padding-top` do documento. Inclui o aviso de cadastro, acompanha sua remoção e restaura o recuo anterior no desktop; preserva o recuo inferior dos rodapés.

Log 16/10/2026 — Corrigido foco por Tab escondido pelo topo: 28 clientes acessíveis em 320/390/1440 px, claro/escuro, com e sem aviso (12 cenários sem foco encoberto). Fixture isolada e rede interceptada; evidências em `assets-privados/topbar-foco-20261016/`. JS público com `filemtime`, sem build.

## Estado atual — 11/10/2026

- [x] Plano e cotas restantes visíveis no header compartilhado, sem abrir menu ou clicar.
- [x] Cards repetidos de consumo removidos do painel, etapas da consulta, processos e vitrine de planos; saldo mantém o painel detalhado; perfil oferece link para a área financeira.
- [x] Trilha `Home › Grupo › Tela` removida de toda a área logada; cada tela mantém seu título.
- [x] Celular com identificação/plano na primeira linha e ações na segunda: `?`, novidades, equipe quando permitida, alertas, tema e perfil. Alvos de toque de 44 px, inclusive em 320 px.

**Peças:** `resources/views/autenticado/partials/topbar.blade.php`, `topbar-acoes.blade.php`,
`topbar-plano-conteudo.blade.php`, `autenticado/layouts/app.blade.php`,
`app/View/Composers/TopbarComposer.php` e `public/js/topbar.js`.

## Aviso de cadastro pendente — 12/10/2026

- [x] Header de desktop e celular mostra **Complete seu cadastro** e **Completar dados** enquanto houver pendências pessoais.
- [x] `App\Support\PendenciasCadastro` calcula nome/sobrenome ausentes, telefone ausente/inválido pela regra `TelefoneBr` e CPF ausente/inválido. Não há coluna `flagged`: o estado é derivado, sem migration ou bloqueio de acesso. CNPJ e OAB opcionais não geram aviso.
- [x] O destino `/app/perfil?completar=1` sinaliza as pendências junto dos campos e foca o primeiro; salvar atualiza o aviso dos dois headers imediatamente. Correção parcial mantém as pendências restantes; conclusão oculta a faixa.
- [x] A pessoa é sempre o **ator** de `AccountContext`, inclusive ao navegar em telas que usam o dono como usuário autenticado. Leitor pode executar apenas `PATCH app.perfil.update` nos próprios dados; permissões da conta permanecem intactas.

Peças: `autenticado/partials/aviso-cadastro.blade.php`, `public/css/aviso-cadastro.css`,
`PendenciasCadastro`, `topbar.js` e formulário de perfil. O resumo do plano transporta também
as pendências do ator para atualizar a faixa a cada navegação SPA. A sequência das requisições
impede que uma resposta iniciada antes do salvamento restaure um aviso antigo.

Validação: 4 testes de pendências, 25 do header, 20 de equipe e 7 do perfil; 2 testes frontend.
Chromium com cadastro fictício em 1440/768/390/320 px, claro/escuro: largura, foco, botão de
44 px, contraste do CTA ≥4,5:1, navegação SPA e desaparecimento após salvar. Na revisão visual,
o salvamento foi simulado; persistência e autorização foram verificadas no banco de testes.

## Plano e consumo

O resumo reutiliza `components/franquia-consumo.blade.php`, variante `header`, e a contagem
canônica de `FranquiaConsumo::paraUsuario()`. Mostra o nome do plano e a relação **restantes/limite**;
na escada vigente, consultas e certidões ordinárias compartilham a cota. Planos legados continuam
exibindo seus eixos próprios. Sem cota declarada, informa `Sem cotas mensais`.

O primeiro render é do servidor. Como a topbar sobrevive ao swap do `#app`, `spa:navegou`
consulta `GET /app/conta/resumo-plano` (`app.conta.resumo-plano`, `ResumoPlanoController`) e
atualiza as duas cópias. Respostas superadas não sobrescrevem a leitura mais recente; falha preserva
o último resumo. A rota exige autenticação, usa `private, no-store` e só lê dados locais.

O plano e as cotas pertencem ao dono da conta; o avatar permanece do ator. Colaboradores, inclusive
leitores sem módulos, podem ler o resumo, mas as rotas de cobrança continuam exclusivas do dono.
O avatar continua sendo um link direto para `/app/perfil`.

## Espaço e legibilidade

Desktop: plano/cotas à esquerda, saldo e ações à direita. Celular: primeira linha com menu, marca
e plano; segunda linha com todos os controles. Em telas de até 380 px o texto do eixo ordinário
encurta para `consultas livres`, mantendo o título com a descrição completa, que inclui certidões.
O `?` tem ícone de 22 px no celular e continua disponível também nas telas sem tour pronto.

O painel de novidades é `fixed` no celular, com 12 px de margem. Ao abrir, seu topo é calculado
pelo fim real do header; a altura de rolagem acompanha esse valor, inclusive quando as cotas quebram
linha. Textos, superfícies, foco e contadores seguem os tokens dos temas claro/escuro.

Todo link da topbar mantém `data-no-active`, para o SPA não sobrescrever a cor de seus rótulos.
O sino permanece exclusivo da topbar; a contagem é do dono e a leitura de novidades é do ator.

A trilha não tem mais ponto de render no layout. Os helpers de `Breadcrumb` permanecem para
compatibilidade; suas regras históricas não autorizam reintroduzir a navegação no header.

## Novidades (o foguete)

Changelog do produto escrito pelo operador em **`/app/admin/novidades`** (grupo Sistema): anunciar
uma fonte nova não deveria exigir deploy.

- `novidades` — `titulo`, `resumo` (a linha que o painel mostra), `conteudo` (opcional), `tipo`
  (`novidade` · `melhoria` · `correcao`, cada um com sua cor), `url` ("Saiba mais"),
  `publicado_em`. **Nulo = rascunho**, e rascunho não aparece para ninguém.
- `novidade_leituras` — `(user_id, novidade_id)` único. Tabela própria, e não uma data em `users`,
  porque o badge conta **itens** não lidos: com uma data só, abrir o painel zeraria o que fosse
  publicado depois no mesmo dia.
- **Badge** = não lidas, publicadas nos últimos `Novidade::JANELA_BADGE_DIAS` (60) **e depois de a
  conta existir**. Sem o piso do cadastro, quem abre conta hoje herda o changelog inteiro como não
  lido — 20 itens de urgência falsa no primeiro login.
- **Leitura é do ATOR**, nunca do dono: dentro de `/app` o `ResolveAccountContext` apresenta o
  owner aos fluxos legados, e marcar lido pelo owner faria a novidade sumir do colaborador que
  nunca a viu.
- O painel busca `/app/novidades` (JSON) **ao abrir**, não no full load: a faixa sobrevive à
  navegação SPA e markup renderizado no boot ficaria velho na tela durante a sessão inteira.
  Abrir marca tudo como lido (`POST /app/novidades/lidas`).
- 🔴 **No celular o painel é `fixed`, não `absolute`.** Na faixa mobile o foguete tem sino, tema e
  avatar à direita; ancorado no botão, o painel de 320px começava em x = −98px no 390px. O estilo
  do modo compacto mora no `topbar-acoes.blade.php` (largura da tela − 12px de cada lado, abaixo
  da faixa).

### Rotas

| Rota | Nome | O que faz |
|---|---|---|
| `GET /app/novidades` | `app.novidades.index` | JSON: 15 últimas publicadas + `nao_lidas` |
| `POST /app/novidades/lidas` | `app.novidades.lidas` | Marca todas as publicadas como lidas |
| `GET /app/admin/novidades` | `app.admin.novidades.index` | Console (EnsureAdmin) |
| `POST /app/admin/novidades` | `…store` | Cria (rascunho, ou publicada com `publicar_agora`) |
| `PUT /app/admin/novidades/{id}` | `…update` | Edita o texto |
| `POST /app/admin/novidades/{id}/publicar` | `…publicar` | Liga/desliga a publicação |
| `DELETE /app/admin/novidades/{id}` | `…destroy` | Exclui |

## O chip de saldo virou a ÚNICA porta do financeiro (2026-08-17)

O rodapé da sidebar deixou de listar `Planos`, `Saldo` e `Faixa Comercial`: as três viraram abas
de `/app/saldo`, e quem leva até lá é o chip desta faixa. Não recriar essas linhas no menu do
usuário — dois controles para o mesmo destino divergem, como já aconteceu com a troca de visão e
com o sino de alertas. Detalhe da mudança: [`sidebar.md`](sidebar.md), seção "Rodapé: 1 destino
por assunto".

## Testes

- `tests/Feature/Layout/TopbarTest.php` — ausência da trilha visual, presença do plano e das ações,
  leitura das cotas/trial do dono por colaboradores, autenticação/cache do resumo, novidades e
  helpers históricos de navegação. 25 testes/99 asserções aprovados em 11/10/2026.
- Revisão no navegador: 1440/768/640/390/320 px nos dois temas, resumo explícito, botões sem
  sobreposição, painel de novidades, ajuda no celular e navegação SPA.
- `tests/Frontend/topbar-calculos.test.mjs` aprovado. Na suíte adicional `PlanosViewTest`, cinco
  expectativas antigas de cotas/textos da vitrine divergem do estado atual; não foram alteradas
  as regras comerciais nesta tarefa.
- `tests/Feature/Admin/AdminNovidadesTest.php` — gate de admin, rascunho por padrão,
  publicar/despublicar, vocabulário de `tipo`, exclusão.

## Aberto

- **Tour guiado**: desde 2026-08-18 o botão se anuncia como **em breve** — apagado, com borda
  tracejada, selo "breve" sob o ícone e `aria-disabled` —, e o toast do clique diz o mesmo e
  oferece o Ctrl+K no lugar. Botão com a mesma cara dos vizinhos promete ação pronta, e quem
  descobre a verdade só depois de clicar aprende a desconfiar da barra inteira. Quando a trilha
  guiada existir, ela pendura em `[data-topbar-tour]`: some o selo e a classe
  `.topbar__icone--em-breve`, o lugar na barra não muda. **Desde 2026-09-30 isso já acontece nas
  telas que têm tour** (hoje só a consulta pelo alvo) — ver [tour guiado](tour-guiado.md). Nas
  demais o botão segue "em breve".

## Log

- **2026-12-20** — Conferidos a etapa de alvos e o catálogo em 320 px nos dois temas, com tour e acesso ao espaço API.
- **2026-12-09** — Ctrl+K ganha as seis telas do registro de imóveis (certidões do imóvel, monitor registral, pesquisa no Brasil inteiro, qualificada, protocolo eletrônico, cadeia dominial), cada uma com a trava da sua tela (`onr_*` em `PaletteRegistry::build`). A trilha do topo dessas telas passa a nomeá-las.

- **2026-10-19** — Troca Plataforma ↔ API no header mobile e remoção do WhatsApp administrativo. Chromium em 1440/390/320 px, claro/escuro, com Blade real e ator sintético: foco, hover, alternância de tema, largura e POST/CSRF nos dois sentidos; casca administrativa também exercitada. Capturas em `/tmp/topbar-troca-mobile-20261019/`; transporte interceptado, sem sessão real de produção. TopbarTest: 25 aprovados, uma divergência de rota da trilha (`/consultas` × `/app/consultas`), fora dos arquivos alterados.

- **2026-10-14** — Nome do plano por `App\Support\Planos\NomePlano` (topbar, resumo e sidebar): acordo vigente vence o trial, como em `planFor()`. Na escada, só o eixo de consultas diz "consultas ordinárias livres"; localização e crédito mantêm o próprio rótulo.

- **2026-10-12** — Aviso de cadastro pessoal pendente no header, link para completar dados e atualização imediata/SPA; validado em desktop/celular e nos dois temas.

- **2026-10-11** — Plano/cotas visíveis no header, cards repetidos e trilha global removidos; controles mobile reorganizados incluindo `?`, painel de novidades acompanha a altura real; 25 testes e revisão claro/escuro desktop/celular.

- **2026-10-05** — Ação Recarregar, convite de bônus e sinal de novidades alinhados ao azul de ação `#1e4679` da área autenticada.
- **2026-09-30** — Painel do foguete no celular deixou de vazar pela esquerda (virou `fixed` na largura da tela).
- **2026-09-30** — `?` acende nas telas com tour guiado (consulta pelo alvo); nas demais segue em breve ([tour guiado](tour-guiado.md)).
- **2026-09-25** — Corrigida trilha dos cálculos, com retorno à listagem e distinção por fluxo no servidor e no SPA.

- **2026-09-07** — a trilha do resultado de consulta passa a ser
  `Home › Consulta › Histórico › Lote {id}`, e o link **"Histórico de consultas"** sai do cabeçalho
  de `autenticado/consulta/lote.blade.php`: era a mesma volta que a trilha já oferece, desenhada um
  palmo abaixo dela. O id entra no crumb porque "Lote" sozinho nomeia toda tela de resultado do
  produto.
- [x] **2026-09-06** — Mobile: ações e menu com área de toque de 44 px, espaçamento de 8 px, tour em breve oculto e marca só com símbolo abaixo de 480 px para acomodar o botão de tema.

- **2026-08-18** — a trilha vira caminho de volta: **todo crumb anterior ao último é clicável**
  (Home, grupo e tela) e o **destaque ficou só na tela atual**, em `font-semibold` + `gray-700` no
  lugar do `font-bold` + `gray-900`. Antes a faixa inteira era negrito e não clicava: dizia onde a
  pessoa estava e obrigava a caçar a volta na sidebar. Gêmeo em `public/js/topbar.js` junto.
  Auditadas as 179 rotas GET de `/app/*`: a trilha resolve em todas, e nenhuma view desenha trilha
  própria — o único ponto de render é este partial.
- **2026-08-18** — o avatar deixa de ser um boneco genérico e passa a mostrar as **iniciais do
  ator**, a mesma peça (`x-avatar-usuario` + `App\Support\AvatarUsuario`) do hero de `/app/perfil`
  e do rodapé da sidebar — eram três desenhos para a mesma pessoa, e nenhum dizia quem era. O
  círculo azul agora é pintado pelo componente; `.topbar__perfil` ficou só como alvo de clique.
  Junto: o tour guiado passa a se anunciar **em breve**, e o atalho do perfil aponta para
  `/app/perfil` (a rota `/app/conta` virou 301 — ver [sidebar.md](sidebar.md)).
- **2026-08-17** — o chip de saldo vira a única porta do financeiro: `Planos`, `Saldo` e
  `Faixa Comercial` saem do rodapé da sidebar e viram abas de `/app/saldo`; o avatar passa a
  apontar `/app/perfil`.
- **2026-08-17** — entregue: trilha + saldo + tour (botão) + novidades (com console admin) +
  alertas (migrado da sidebar) + atalho do perfil. Removidas as regras mortas de
  `.sidebar__brand-alerts` do `app.css`.


## Colaboração opcional — 2026-10-05

- [x] Avisos da equipe são pessoais, com badge atualizado a cada 45s e destino Meus avisos; [contrato](../produtos/colaboracao.md).

### Log de progresso

- 2026-10-05 — Avisos da equipe são pessoais, com badge atualizado a cada 45s e destino Meus avisos; [contrato](../produtos/colaboracao.md).
