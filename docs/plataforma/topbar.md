---
status: concluido
atualizado: 2026-09-07
owner: Felipe / Claude
tags: [plataforma, topbar, navegacao, novidades]
---

# Topbar da área logada

> **Status:** entregue em 2026-08-17. Tour guiado é o único item aberto (o botão está no ar, marcado "em breve").
> **Peças:** `resources/views/autenticado/partials/topbar.blade.php` +
> `topbar-acoes.blade.php` · `app/Support/Breadcrumb.php` ·
> `app/View/Composers/TopbarComposer.php` · `public/js/topbar.js`

## Por que existe

A sidebar diz **para onde ir**; ela não diz **onde você chegou** — e desde que virou rail de 64px
(2026-08-15) nem o rótulo do item ativo fica visível sem hover. Faltava também um lugar para o que
é global e carrega estado: saldo, alertas, novidades.

```text
Home › Cadastros › Clientes        [ 💳 Saldo R$ 541,73 (+ Recarregar) ] (?) (🚀) (🔔) (avatar)
└── trilha                          └── pílula de saldo                   └── ações
```

| Peça | O que faz | Estado |
|---|---|---|
| Trilha | `Home › Grupo › Tela` | ✅ |
| Saldo + Recarregar | Leitura para todos, recarga só para o dono | ✅ |
| `?` | Tour guiado | 🔜 botão no ar, marcado **em breve** (apagado + selo "breve") e com toast ao clicar |
| 🚀 | Novidades do produto, com badge do não lido | ✅ |
| 🔔 | Central de Alertas | ✅ (migrou da sidebar) |
| Avatar | Iniciais do ATOR (`x-avatar-usuario`) e atalho para `/app/perfil` | ✅ |

## Decisões

**O sino saiu da sidebar.** Ele era a única entrada do menu que carregava estado, e manter duas
cópias do mesmo contador é a armadilha que já tirou a troca de visão do menu do usuário: dois
controles para o mesmo estado divergem na primeira mudança. A contagem nasce hoje no
`TopbarComposer` (cache `topbar:alertas_ativos:{id}`, 60s) e as regras de módulo continuam iguais —
`painel` **ou** `processos` abrem o sino (`ModuloRotas::MODULOS_ALTERNATIVOS`).

**A trilha não tem tabela de nomes própria.** Ela lê o catálogo do Ctrl+K
(`PaletteRegistry::catalogo()`), gateado por `build()` antes de ir para o HTML — mandar destino que
o acesso não abre é anunciar rota escondida. Casamento por **prefixo de segmento, o mais longo
vence**: `/app/processos/123` casa `/app/processos` e o id não vira rótulo. Caminho sem destino
registrado cai na humanização dos segmentos (`/app/consulta/planos` → `Consulta › Planos`) — numa
tela de detalhe, isso é melhor do que faixa vazia.

**Dois caminhos fogem do catálogo, e é de propósito.** O console admin (`Home › Admin › <tela>`,
nomeado pelo `AdminNav`) e o **resultado de consulta**: `/app/consulta/lote/{id}` não é filho de
destino nenhum — o painel mora em `/app/consultas` e a lista em `/app/consulta/historico` —, então
o casamento por prefixo não pega nada e a humanização entregava `Consulta › Lote`, muda sobre QUAL
lote e sem volta para a lista. Desde **2026-09-07** a trilha é
`Home › Consulta › Histórico › Lote {id}` (`Breadcrumb::trilhaDoLoteDeConsulta()` + gêmeo no
`topbar.js`), com os dois crumbs do meio clicáveis porque os dois são rota de verdade — e o href do
histórico sai do **registro gateado**, então acesso que não abre a lista recebe só o texto.

**Toda a trilha é caminho de volta, e só a tela atual é negrito** (2026-08-18). Cada crumb antes
do último leva `href`: `Home` vai para a rota inicial da conta, o crumb do **grupo** — que é seção
de sidebar, não rota — aponta para o **primeiro destino do grupo que este acesso abre**
(`Breadcrumb::hrefDoGrupo()`, null quando esse destino é a própria tela atual, para não vender
clique que não sai do lugar) e o crumb da tela volta para a tela, o que só aparece em página de
detalhe. O destaque (`.topbar__trilha-atual`) ficou exclusivo do último crumb: quando o caminho de
volta também vinha em negrito, não sobrava contraste para dizer onde a pessoa parou. E o peso caiu
de `font-bold`/`gray-900` para **`font-semibold`/`gray-700`** — a tela atual só precisa vencer o
caminho de volta (gray-500 normal), não o H1 logo abaixo. Crumb do meio
**sem** rota — só acontece no caminho que não casou o registro, onde o link daria 404 — usa
`.topbar__trilha-texto`: mesmo cinza dos links, sem hover, porque não há para onde ir.

**O rótulo perde o prefixo do grupo.** O catálogo qualifica ("Admin — Novidades") porque no Ctrl+K
o item aparece solto; na trilha o grupo já é o crumb anterior, e sem o corte saía
"Admin › Admin — Novidades".

**Abaixo de 1024px sobra só a tela atual.** Entre 768 e 1024 os três crumbs disputavam largura e
truncavam TODOS ("Home › Cad… › Cli…"): três reticências não dizem onde a pessoa está.

**No celular as ações entram na faixa que já existe** (`.mobile-auth-topbar`), não numa segunda
barra — duas faixas empilhadas comem a dobra de uma tela de 640px. O saldo sai abaixo de `sm`
(ele já aparece no rodapé da sidebar) porque custava o nome da marca; sino e foguete ficam, porque
esconder alerta de quem só usa celular é esconder o alerta.

**Todo link da topbar leva `data-no-active`.** O `setActiveLink` do `layout.js` pinta qualquer
`[data-link]` genérico de `text-gray-600` — sem o atributo, o rótulo branco do botão azul nascia
cinza sobre `#1e4fa0`. Achado no print headless antes de entregar, não em produção.

## SPA

O swap troca só o `#app`; a topbar sobrevive. O `spa.js` emite **`spa:navegou`** (evento, não
chamada direta: quem escuta é opcional) e o `topbar.js` repinta a trilha. O algoritmo é **gêmeo**
de `App\Support\Breadcrumb` — o servidor faz o primeiro render para a faixa não nascer vazia.
Mudou a regra num lado, mude no outro; `tests/Feature/Layout/TopbarTest.php` guarda o lado servidor.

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

- `tests/Feature/Layout/TopbarTest.php` — trilha (prefixo, id, prefixo do grupo, último crumb sem
  href, todo crumb anterior COM href e um só negrito no HTML), presença das cinco ações, ausência
  do sino na sidebar, regras do badge e do painel.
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

- **2026-09-30** — `?` acende nas telas com tour guiado (consulta pelo alvo); nas demais segue em breve ([tour guiado](tour-guiado.md)).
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
