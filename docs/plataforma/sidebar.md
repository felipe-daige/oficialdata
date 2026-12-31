---
status: concluido
atualizado: 2026-12-28
owner: Felipe / Claude
tags: [plataforma, sidebar]
---

## Navegação do produto

### Navegação do Estúdio

- [x] 28/12/2026 | No topo do **Quadro**, até 1365 px, **Caderno** e **Nova investigação** ficam só com o ícone; até 600 px, Nova investigação sai do topo e a criação fica em **Casos**. O nome do caso, que sumia entre 720 e 820 px, tem lugar em toda largura. Em **Pessoas**, a lista de casos se prende ao cartão e não passa da borda da tela.

- [x] 28/12/2026 | Até 820 px o topo não mostra a trilha (**Início › Consultas**): fica só o título da tela. Ficha, Quadro, Histórico e demais telas internas mantêm a seta de voltar, com 44 px. O Início continua no menu.

- [x] 24/12/2026 | O resumo do plano ocupa 8 px a menos na abertura do menu em celulares com altura intermediária. Em 390 × 844, os 12 links cabem com alvos de toque de 44 px.

- [x] 22/12/2026 | **Livres no Plano** soma as unidades disponíveis e os limites dos tipos da variante `estudio` de `x-franquia-consumo`. O resumo e o anel do menu recolhido a 64 px usam a mesma soma. **Plano** abre `/app/saldo`. O saldo em reais vem de `SaldoService` e só aparece para o titular. Sem tipos disponíveis, ficam o link do plano e o saldo.
- [x] **Ver por Tipo** abre as barras individuais sobre os links do menu. Esc e clique fora fecham o painel e devolvem o foco. Com 20% ou menos de um tipo, o anel, a linha e o botão ficam em âmbar. Consultas também avisa no resumo. Quando a cota acaba, o resumo usa o [relógio do servidor](camada-consultas/cota-diaria.md#consumo-nas-telas).
- [x] Depois de uma consulta, `atualizarSaldoCota` atualiza o tipo informado em `data-franquia`. `estudio-consumo.js` lê `GET /app/investigacao/estudio/consultas?modo=consumo` para atualizar todos os tipos, o horário de referência e o saldo. O mesmo acesso do Estúdio protege a resposta privada. A leitura dispensa a montagem do catálogo e não reserva unidades.

Log de 22/12/2026 | `estudio-consumo.mjs` cobre o total, o painel, o anel, os alertas, o foco e a atualização depois de uma consulta simulada nos dois temas.

- [x] 20/12/2026 — Os seis painéis usam `estudio-base.css`, `estudio-navegacao.js` e os estilos do painel. Paginação só entra com mais de uma página. Documentos e Monitoramento ativam as gavetas na primeira abertura. Planos dispensa a assinatura adicional. O menu reutiliza conta, plano e cota dentro do GET do painel.

Log de 20/12/2026 — Removido `estudio.js` dos seis painéis. [Medições e limites do ensaio](#desempenho-dos-painéis-do-estúdio).

- [x] 20/12/2026 — Em celulares na horizontal com barra lateral e até 500 px de altura, os links do menu, o caminho e a ação principal preservam 44 px de altura para toque.

Log 20/12/2026 — O símbolo da OficialData usa a largura útil do botão recolhido. Em Histórico, o botão de voltar preserva uma área de toque separada do menu desde 320 px. Conferido o menu aberto e fechado nos dois temas, incluindo a rotação para paisagem.

- [x] 20/12/2026 — **Meu perfil** e **Sair** ocupam uma linha no rodapé do Estúdio, com um divisor e 15 px entre as áreas de toque de 44 px de altura. O perfil abre `/app/perfil`. A saída mantém o nome acessível **Sair da conta** e o formulário POST com proteção CSRF. Recolhido, o menu conserva os dois ícones e seus nomes acessíveis.

- [x] 20/12/2026 — O menu do Estúdio e o resumo do cabeçalho mostram unidades **disponíveis**. Os cartões de consulta mostram as **usadas** no período. Com 12 de 175 usadas hoje, o saldo do dia é 163.

- [x] **Especiais Livres no Mês** mostra o saldo do ciclo mensal da assinatura. No teste manual, o rótulo muda para **Especiais Livres no Teste** e o aviso **Limite do Teste Atingido** aparece quando o saldo disponível chega a zero.

Log 20/12/2026 — O Estúdio pede o saldo a `FranquiaConsumo::especiais()`, que lê o limite e as unidades livres em `FranquiaCota`. A linha só aparece em planos com essa [cota](camada-consultas/cota-diaria.md#contrato).

- [x] 20/12/2026 — O cabeçalho do Estúdio traz o caminho de navegação à esquerda, a ação da tela e o tema à direita. A entrada mostra apenas **Início**. Nas demais telas, os links levam para os níveis anteriores, como em **Início › Casos › Resumo**. A página atual usa Inter de 15 px no desktop e 14 px no celular. A barra mantém 64 px de altura no desktop e 56 px até 820 px. Busca, abas, filtros e resumos ficam abaixo da barra. O menu móvel pertence à sidebar e o indicador de consultas mantém saldo, limite e período no rodapé.

Log 20/12/2026 — A área de navegação marca a página atual com `aria-current`. A largura disponível determina quando ocultar o primeiro nível ou reduzir a volta a uma seta com nome acessível.

Log 20/12/2026 — Os painéis preenchem os slots de `x-estudio.header`. Acervo e Processos chamam `setHeader` de `estudio-navegacao.js` ao navegar. Estilos em `estudio-navegacao.css`. Conferidos os dois temas em seis painéis, de 320 a 1.920 px.

Log 20/12/2026 — Pest cobriu os saldos do Comercial, planos mensais e a ausência de cotas. Conferidos no Chromium o acesso ao saldo, o foco e a abertura por toque nos dois temas.

- [x] 20/12/2026 — Menu do Estúdio com 64 px recolhido e 248 px aberto no desktop. A partir de 1.200 px, o alfinete fixa o menu e reserva a largura na página. Sem escolha salva, a fixação começa em 1.600 px.

Log 20/12/2026 — A preferência `od-estudio-menu-fixo` fica no navegador. Foco e ponteiro abrem sobre o conteúdo. O celular mantém o menu por toque e o fechamento por Escape.

- [x] 20/12/2026 — Cabeçalho compacto em Equipe, Planos e preços, Tarefas e Relatórios, com o resumo e as ações da conta.

Log 20/12/2026 — O painel usa as margens compartilhadas do Estúdio e dispensa a descrição fixa.

- [x] 20/12/2026 — O piloto usa `x-estudio.sidebar`, `x-estudio.header` e `estudio-navegacao.js`. O tema fica no cabeçalho. O menu mostra perfil, saída por POST, plano e cotas livres de `FranquiaConsumo`. A barra expande por foco, ponteiro ou toque e fecha com Escape.
- Relatórios, Tarefas, Equipe e Planos e preços usam as rotas autenticadas com `estudio=1`. O piloto exige titular administrador com acesso a consultas, além das permissões de cada tela. A comparação mensal em `/app/planos?estudio=1` usa `MatrizPlanos` e encaminha a contratação para a tela atual.
- `estudio-paginacao.js` registra `od-paginacao`. Listas locais chamam `paginacaoEstudio(atual, total)` e tratam o evento `paginar` com páginas a partir de 1. Views Blade usam `x-estudio.paginacao` com paginador e filtros na URL. Acima de 100 páginas o controle recebe o número digitado.

Log 20/12/2026 — Conferidos os atalhos, a troca de tema e a paginação em Chromium com dados de teste.

### Histórico do menu

Log 19/12/2026 — Atalhos diretos ao Estúdio e navegação por toque entre as três seções do piloto.

- [x] 19/12/2026 — A barra do piloto expande com mouse ou foco por teclado e recolhe ao sair. Em telas pequenas, o botão de menu abre a navegação sobre o conteúdo. Escape fecha a barra.

- [x] 19/12/2026 — Estúdio · Início, Estúdio · Casos e Estúdio · Pessoas abrem em página completa, preservando o fragmento da URL. A rota exige administrador titular com permissão de consultas.

- [x] 10/12/2026 — Início, Consultar, Investigação, Relatórios, Histórico e Clara abrem diretamente. Jurídico reúne Processos, OAB e Cálculos. Escritório reúne Tarefas, Mensagens, Clientes, Arquivos e Equipe. As permissões do ator determinam os destinos visíveis.
- Histórico reúne consultas, vencimentos e monitoramento de CNPJ. Investigação abre o acervo de bens. Processos, Relatórios e Clientes também têm abas próprias. Vigilância, Prazos e Radar seguem acessíveis pelo Ctrl+K conforme a permissão.
- A preferência de visão continua gravada para serviços que a utilizam (relatório, alertas, score, resumo semanal e portal da API), lida por `User::visaoNavegacao()`.
- [x] 11/12/2026 — Troca de visão apagada do código: `POST /app/visao`, `salvarVisao`, `x-visao-chips`, `x-sidebar.visao`, `User::secoesAbertasPara`/`*Colapsado` e o JS do popover. As seções abaixo que descrevem a faixa de visão são história.
- [x] 10/12/2026 — Área fiscal apagada (entrega 3): endereço fiscal antigo (`/app/notas`, `importacao`, `clearance`, `bi`, `catalogo`, `resumo-fiscal`, `score-risco`, simulador de regimes) cai na rota `app.fiscal.saiu`, que leva ao Início com o aviso; `AvisoFiscalNoSpa` mostra o toast também na navegação SPA. Vale para cliente e admin. Saíram as famílias de abas fiscais, `x-sidebar.grupo-produto` e o módulo de equipe `relatorios`.

### Desempenho dos painéis do Estúdio

Em `node tests/Browser/estudio-paineis.mjs`, o navegador filtra nomes com acento e abre a gaveta de Monitoramento. O teste retém a resposta até a segunda tentativa de envio para conferir o bloqueio de duplicatas, a retomada após erro e o valor original na reabertura.

Após integrar os selos de cota e a identificação de pessoas e empresas até `03bf9b101`, o Estúdio passou a ler seis eixos da franquia em uma consulta. Na nova série de sete pares por porte, com cache quente, Monitoramento passou de 43 para 38 comandos SQL, Documentos de 28 para 23, Relatórios de 25 para 20 e Tarefas, Equipe e Planos de 24 para 19. Os totais se repetiram nos três portes. O comparativo completo abaixo registra a primeira série, antes desse agrupamento.

Com 240 assinaturas, a mediana estimada até o primeiro uso de Monitoramento caiu de 15.051 para 481 ms com cache quente. Na primeira série o número de comandos SQL ficou em 43 nos três portes. A resposta HTML cresceu cerca de 1% porque cada painel ganhou um `template`. Os ícones e controles internos só passam a ocupar o DOM quando a pessoa abre a gaveta. A janela de comparação usa lotes de até 50 pares com resultados elegíveis. O número de leituras pode crescer por lote e por conjunto de dados, sem consulta individual da última execução.

<details>
<summary>Ensaio local em 20/12/2026, antes e depois por tela</summary>

A referência é `ee9c6880d`. Cada titular de teste tem 4, 48 ou 240 assinaturas, tarefas, convites, pedidos com JSON de aproximadamente 24 KiB, uploads e comprovantes. Uma em cada quatro assinaturas renova por validade. Cada uma tem uma execução bem-sucedida. Os testes de regressão também cobrem pares de sucesso, erros posteriores e grupos. O catálogo descarta kits incapazes de conter a seleção antes de calcular disponibilidade e preço. A regra de correspondência exata continua valendo.

Medianas de sete pares com Pest, PostgreSQL de teste e Chromium em 1440 × 900. Frio significa cache Laravel de teste limpo e contexto novo do navegador. Quente repete a leitura no mesmo contexto. O banco e o sistema operacional continuam ativos. PHP mede a requisição no Laravel, o pico é o acréscimo de memória durante a requisição e resposta é o HTML sem compressão. JS mede tempo de script no Chromium. Uso estima o tempo até o primeiro quadro com menu, tema e painel ativos, somando o tempo de servidor de cada amostra à reprodução local do HTML com seus recursos. A reprodução alterna as versões. Carga compartilhada e latência de produção limitam a extrapolação. Valores únicos coincidem após arredondamento.

| Tela | Porte | Cache | SQL | PHP (ms) | Pico (KiB) | Resposta (KiB) | JS (ms) | Uso (ms) |
|---|---:|---|---:|---:|---:|---:|---:|---:|
| Documentos | 4 | frio | 53 → 31 | 49,4 → 41,7 | 593 → 537 | 51,2 → 51,0 | 6,4 → 6,3 | 194,4 → 168,4 |
| Documentos | 4 | quente | 34 → 28 | 31,5 → 37,2 | 593 → 537 | 51,2 → 51,0 | 2,4 → 2,3 | 81,5 → 78,0 |
| Documentos | 48 | frio | 53 → 31 | 246,1 → 53,8 | 1717 → 927 | 109,1 | 8,3 → 10,8 | 409,3 → 204,8 |
| Documentos | 48 | quente | 34 → 28 | 173,1 → 49,9 | 1717 → 927 | 109,1 | 3,9 → 3,5 | 233,3 → 103,4 |
| Documentos | 240 | frio | 53 → 31 | 133,6 → 78,9 | 8029 → 2369 | 109,5 | 8,6 → 7,8 | 278,6 → 208,5 |
| Documentos | 240 | quente | 34 → 28 | 118,1 → 74,9 | 8029 → 2369 | 109,5 | 4,3 → 3,0 | 169,8 → 119,2 |
| Equipe | 4 | frio | 157 → 27 | 96,6 → 34,4 | 879 → 419 | 6,2 → 6,0 | 5,1 → 4,4 | 185,7 → 124,4 |
| Equipe | 4 | quente | 138 → 24 | 81,7 → 25,5 | 879 → 419 | 6,2 → 6,0 | 1,5 → 1,3 | 114,0 → 60,4 |
| Equipe | 48 | frio | 157 → 27 | 92,0 → 33,7 | 978 → 496 | 15,4 → 15,2 | 6,6 → 5,6 | 205,0 → 141,3 |
| Equipe | 48 | quente | 138 → 24 | 80,6 → 32,2 | 978 → 496 | 15,4 → 15,2 | 1,7 | 122,0 → 73,8 |
| Equipe | 240 | frio | 157 → 27 | 222,8 → 57,4 | 1406 → 828 | 55,5 → 55,3 | 11,5 → 4,6 | 367,3 → 157,3 |
| Equipe | 240 | quente | 138 → 24 | 162,0 → 56,1 | 1406 → 828 | 55,5 → 55,3 | 1,7 → 1,6 | 209,8 → 106,4 |
| Monitoramento | 4 | frio | 487 → 46 | 451,1 → 62,6 | 2271 → 551 | 34,0 → 34,1 | 23,3 → 7,6 | 727,1 → 250,1 |
| Monitoramento | 4 | quente | 464 → 43 | 435,4 → 53,5 | 2268 → 551 | 34,0 → 34,1 | 3,2 → 2,1 | 486,5 → 97,6 |
| Monitoramento | 48 | frio | 2159 → 46 | 3573,9 → 97,5 | 4243 → 1790 | 337,5 → 340,9 | 20,3 → 8,6 | 3728,7 → 262,8 |
| Monitoramento | 48 | quente | 2136 → 43 | 3385,1 → 89,7 | 4241 → 1790 | 337,5 → 340,9 | 14,1 → 4,4 | 3458,4 → 156,4 |
| Monitoramento | 240 | frio | 9455 → 46 | 14953,8 → 241,2 | 13028 → 7931 | 1663,3 → 1680,5 | 59,7 → 21,2 | 15379,6 → 640,7 |
| Monitoramento | 240 | quente | 9432 → 43 | 14681,2 → 236,4 | 13025 → 7931 | 1663,3 → 1680,5 | 78,3 → 16,0 | 15051,3 → 480,6 |
| Planos | 4 | frio | 171 → 27 | 96,4 → 33,5 | 958 → 460 | 10,8 → 10,6 | 5,4 → 4,9 | 207,5 → 123,0 |
| Planos | 4 | quente | 152 → 24 | 81,4 → 27,8 | 958 → 460 | 10,8 → 10,6 | 1,6 | 116,9 → 67,4 |
| Planos | 48 | frio | 171 → 27 | 97,5 → 29,7 | 958 → 460 | 10,8 → 10,6 | 5,8 → 4,5 | 210,9 → 114,9 |
| Planos | 48 | quente | 152 → 24 | 82,8 → 27,0 | 958 → 460 | 10,8 → 10,6 | 1,6 → 1,4 | 128,8 → 61,7 |
| Planos | 240 | frio | 171 → 27 | 149,3 → 41,9 | 958 → 460 | 10,8 → 10,6 | 8,6 → 4,4 | 238,0 → 138,0 |
| Planos | 240 | quente | 152 → 24 | 135,7 → 32,0 | 958 → 460 | 10,8 → 10,6 | 1,6 → 1,3 | 170,1 → 68,4 |
| Relatórios | 4 | frio | 181 → 28 | 124,3 → 36,5 | 1067 → 453 | 12,6 → 12,4 | 10,2 → 9,3 | 238,7 → 122,8 |
| Relatórios | 4 | quente | 162 → 25 | 124,2 → 25,5 | 1067 → 453 | 12,6 → 12,4 | 1,8 → 2,0 | 161,6 → 69,7 |
| Relatórios | 48 | frio | 197 → 28 | 159,7 → 26,2 | 1602 → 534 | 24,2 → 24,1 | 12,0 → 12,2 | 341,8 → 184,6 |
| Relatórios | 48 | quente | 178 → 25 | 143,3 → 23,4 | 1602 → 534 | 24,2 → 24,1 | 2,8 → 3,2 | 208,9 → 72,7 |
| Relatórios | 240 | frio | 197 → 28 | 118,7 → 38,7 | 1602 → 534 | 24,2 → 24,1 | 10,8 → 10,1 | 237,5 → 157,0 |
| Relatórios | 240 | quente | 178 → 25 | 114,2 → 33,6 | 1602 → 534 | 24,2 → 24,1 | 2,8 → 2,5 | 163,4 → 78,7 |
| Tarefas | 4 | frio | 162 → 27 | 101,3 → 28,4 | 926 → 442 | 7,7 → 7,5 | 9,7 → 4,9 | 206,3 → 136,7 |
| Tarefas | 4 | quente | 143 → 24 | 84,4 → 22,1 | 926 → 442 | 7,7 → 7,5 | 1,6 → 1,7 | 123,2 → 51,5 |
| Tarefas | 48 | frio | 162 → 27 | 110,0 → 36,2 | 980 → 480 | 14,4 → 14,2 | 8,1 → 6,1 | 214,6 → 127,0 |
| Tarefas | 48 | quente | 143 → 24 | 88,1 → 26,3 | 980 → 480 | 14,4 → 14,2 | 2,3 → 2,5 | 128,6 → 66,8 |
| Tarefas | 240 | frio | 162 → 27 | 110,3 → 28,4 | 980 → 480 | 14,4 → 14,3 | 8,7 → 6,0 | 314,9 → 129,3 |
| Tarefas | 240 | quente | 143 → 24 | 99,4 → 24,6 | 980 → 480 | 14,4 → 14,3 | 2,9 → 2,8 | 168,7 → 73,3 |

</details>

## Console administrativo

- [x] 26/11/2026 — Console com links e submenus de 16 px, linhas de 44 px e textos auxiliares da trilha a partir de 14 px.
- [x] 26/11/2026 — Grupos com várias telas abrem o submenu da sidebar usando os destinos autorizados de `AdminNav`. Analytics executivo tem acesso direto após a Central.

# Sidebar — refatoração por frequência de uso

## Assistente em destaque — 13/11/2026

- [x] No produto, Assistente IA aparece abaixo de Início: admin na própria conta abre o chat; demais usuários veem “Em breve” e abrem a apresentação, sem acesso operacional. No console, o atalho continua reservado ao admin autorizado. A home mantém mapa de ferramentas e painel, com destaque do assistente acima deles.
- Log 13/11/2026 — Gate compartilhado com rotas/ferramentas/job, sem herança ou impersonação. 12 testes/75 asserções e revisão Chromium de Blade real em 390/1440 px, claro/escuro; usuários sintéticos. [Contrato](../produtos/assistente-ia/README.md).

## Morfologia dos rótulos — 08/11/2026

A regra: **item de menu é substantivo seco; título da tela e texto explicativo podem ser longos.**
Quase todo item já era assim (Processos, Vigilância, Clientes, Arquivos) — sobravam três sintagmas
coordenados, e dois deles repetiam a mesma palavra em linhas vizinhas do grupo Organização.

| Antes | Agora | Por quê |
|---|---|---|
| Prazos e audiências | **Prazos** | O Ctrl+K já chamava `/app/prazos` de "Processos — Prazos": encurtar removeu uma divergência que existia, não criou uma. `audiencia` segue nas keywords da paleta. |
| Tarefas e equipe | **Tarefas** | Nomeia o quadro de tarefas. `equipe` segue nas keywords. |
| Equipe e acessos | **Equipe** | Com "Tarefas" liberando a palavra, o destino fica com o nome do objeto que ele administra. `acessos` e `permissao` entraram nas keywords para não perder a busca. |

Renomeado nas TRÊS superfícies que nomeiam o mesmo destino — sidebar, `PaletteRegistry` (que é o
que o `Breadcrumb` lê) e `AbasConta`. Deliberadamente **não** mexidos: o `<h1>` das telas
(`Agenda de prazos`, `Tarefas e equipe`), a grade de atalhos do dashboard, a cópia da landing e as
frases explicativas do 403 — são prosa ou outra superfície, não vocabulário de navegação.

Mantidos como estão, apesar de fugirem da forma: **Assistente IA** (o `IA` distingue do assistente
de cálculos, que já existe e é outra coisa), **Clearance** e **Radar** e **OAB** (nomes próprios do
produto, como a marca os usa), **Notas fiscais** (termo composto consagrado).

`tests/Feature/Monitoramento/AgendaPrazosTest.php` assertava `Prazos e audiências` dentro de um
teste de TELA — estava dependendo do rótulo do menu. Passou a assertar o `<h1>` da própria página.

## Ícone do item: a classe não é decorativa — 08/11/2026

- [x] O SVG do item **Assistente IA** era o único dos 23 sem `class="sidebar__item-icon"`. A classe
  carrega `@apply w-5 h-5 shrink-0` (`resources/css/app.css`) e `html.sidebar-rail
  .sidebar__item-icon { flex-shrink: 0 }`. Sem ela o ícone não tinha `shrink-0`: no rail de 64px o
  rótulo conserva a largura (a animação é por opacidade, não `display`), então o flex esmagava
  justamente aquele ícone. Também herdava a cor errada, por faltar `color: var(--sb-cor-texto-3)`.
  Medido depois da correção: 20×20 nos quatro cenários (claro/escuro × aberto/rail), igual aos
  vizinhos. **Ícone novo na sidebar nasce com a classe — `width`/`height` inline não bastam.**

Log 08/11/2026 — Pedido do Felipe ("melhore a morfologia" e "o ícone do assistente encolhe quando
fecha"). As falhas de `SidebarTest` (4), `DashboardVisoesTest` (7, chave `cockpit`) e
`PlanosViewTest` (6, cota de armazenamento) são de outras frentes em voo e não citam nenhum destes
rótulos.

## Radar no grupo Jurídico — 19/10/2026

- [x] Item **Radar** (`/app/processos/radar`) logo depois de Vigilância, nas visões advogado e imobiliária, com o mesmo gate da tela e da aba (`RadarDistribuicaoService::liberadoPara` do ator; hoje só admin). Ctrl+K e trilha ganham "Processos — Radar" com gate `radar` no `PaletteRegistry`. Na rota do radar acende só o Radar (maior correspondência vence Processos).

Log 19/10/2026 — Pedido do Felipe. Teste em `tests/Feature/Monitoramento/RadarDistribuicaoTest.php` (admin vê depois de Vigilância e no Ctrl+K; cliente não). Conferido claro/escuro, desktop e celular. As 6 falhas de `SidebarTest` (`/consultas`, Bens, Mensagens) são anteriores e não tocam o item. [Feature](../produtos/radar-distribuicao/README.md).

## Caminhos ativos do console — 19/10/2026

- [x] `AdminNav::caminhosDoGrupo()` exporta os mesmos destinos reconhecidos por `grupoDoCaminho()` ao atributo `data-active-paths`. A sidebar persistente do SPA reconhece Trilha de consultas como Contas e pessoas e identifica as demais folhas de cada grupo.

Log 19/10/2026 — Caminhos ativos do console.


## Conta completa no portal API — 19/10/2026

- [x] Menu do perfil passa a oferecer Minha conta, Saldo e extrato (responsável), Status dos serviços e Suporte, com identificação por e-mail e grupos separados para troca/console e saída. Estilo e comportamento canônicos preservados, ícones uniformes e texto de 16 px.

Log 19/10/2026 — [Conteúdo, gates e validação em desktop/celular nos dois temas](api/README.md#conteúdo-e-design-do-menu-da-conta--19102026).

Log 19/10/2026 — Ícone de Espaço Plataforma alterado para o pulso de Status dos serviços, mantendo dimensões e traço canônicos.

## Admin no perfil da API — 19/10/2026

- [x] Perfil expansível do portal inclui Admin para o ator administrador, apontando diretamente para o domínio da plataforma; membros comuns não herdam o atalho do responsável admin.

Log 19/10/2026 — [Implementação e validação desktop/celular nos dois temas](api/README.md#admin-no-perfil-expansível--19102026).

## Sete áreas administrativas — 18/10/2026

- [x] `AdminNav` é a fonte única de Central, Contas e pessoas, Operação, Comercial, Fontes e provedores, Comunicação e Sistema; subnav e busca derivam dessa árvore. Cada folha mantém seu gate pelo ator; revogar WhatsApp conserva Marketing/Funil sem abrir o inbox.
- [x] A casca do console usa os mesmos drawer/rail e painel fixo da plataforma, com largura limitada e áreas de toque de 44 px. Trocar entre produto e console recompõe a navegação; marketing não recebe folhas administrativas.

Log 18/10/2026 — Sete grupos, autorizações e navegação direta/SPA exercitados com usuários sintéticos no servidor isolado. [Execução e evidências](../produtos/admin/README.md).

## Menu da conta e sidebar API — 18/10/2026

- [x] Item API removido do expansível da conta da plataforma por solicitação do Felipe. O portal API usa o rodapé canônico com avatar/nome do ator e opções de troca para Plataforma e Sair, conservando formulários POST/CSRF, paleta e comportamento compartilhado de rail/drawer.

Log 18/10/2026 — Removido atalho redundante e substituído rodapé próprio da API pelas classes e comportamento do menu de conta da plataforma. Validação: 43 testes/564 asserções do portal aprovados; Chromium em 1440/1024/768/390/320 px, claro/escuro, mais seis cenários com abertura, foco e Escape do menu. Capturas revisadas em `/tmp/api-sidebar-canonica/`; views reais com ator sintético e rede interceptada, sem sessão de produção.

## Posição durante a rolagem — 17/10/2026

- [x] O painel da sidebar permanece preso à viewport no desktop e no tablet, na plataforma e em `api.oficialdata.com.br`. A `aside` conserva a pegada no fluxo; `public/css/layout-canonico.css` fixa somente `.sidebar__panel`. Rail, expansão de 256 px, rolagem interna e drawer móvel preservados.

Log 17/10/2026 — Reproduzido deslocamento de 76 px no fim da página com o CSS anterior; regressão detecta `top: -76` antes e exige `top: 0`/rodapé na viewport depois. `tests/Frontend/consulta-barra-sidebar.test.mjs` aprovado no Chromium em 1440/1024/768/390/320 px claro/escuro, incluindo tablet de toque, cascas reais, expansão, drawer/Escape e tema; dados sintéticos/rede interceptada, sem sessão real. Capturas em `/tmp/consulta-barra-verificacao/`.

## Junção com o header — 16/10/2026

- [x] Marca e header desktop compartilham a borda em 64 px nos dois espaços; rail de 64 px e painel de 256 px preservados. Aviso de cadastro abaixo da faixa, sem deslocar o encontro. A API usa os partials reais da topbar e mantém troca/logout no rodapé do menu.

Log 16/10/2026 — [Contrato e validação da junção](api/area-isolada.md#encontro-entre-header-e-sidebar--16102026).

## Casca reutilizada no portal API — 16/10/2026

- [x] `x-sidebar.layout` aceita `brandHref`/`tagline` e é usado pela plataforma e API, com `x-sidebar.item` e menus próprios. Tokens compartilhados: rail 64 px, expansão 256 px, drawer `min(320px, 88vw)` e marca de no mínimo 64 px. A API troca apenas destinos/ícones/estado ativo e tintas semânticas. `layout.js` compartilhado controla o drawer, foco, Escape, overlay e fechamento na troca de breakpoint; sidebar móvel fechada não recebe Tab.

Log 16/10/2026 — [Contrato e validação da casca compartilhada](api/area-isolada.md#casca-compartilhada-com-o-portal-api--16102026).

## Espaço API — 16/10/2026

- [x] Histórico: acesso API pelo menu da conta abriu o novo portal no subdomínio em 16/10. Esse item foi removido em 18/10 por solicitação do Felipe; a troca de espaço continua no cabeçalho. O portal tem menu próprio; as três visões profissionais permanecem intactas. [Contrato](api/area-isolada.md).

Log 16/10/2026 — API ligada ao portal com login único; header móvel preservado sem novo botão, conforme orientação do Felipe. Chromium em 1440/390/320 px, claro/escuro: foco e largura conferidos; header móvel sem o botão e acesso pelo menu. Evidências em `assets-privados/api-portal-20261016/`.

> **Status:** concluído (revisão por feedback, 2026-10-01)
> **Owner:** Felipe / Claude
> **Backlog:** entrada em `docs/backlog.md`

## Entrada do sistema (2026-10-05)

- [x] 2026-10-12 — Espaçamento da rede ampliado: linhas com 48 px no desktop, 40 px no tablet e 32 px no celular; títulos separados dos atalhos por 22 px no desktop, botões com maior recuo e atalhos de pelo menos 44 px. Rolagem vertical natural preservada.

- [x] 2026-10-11 — Títulos dos grupos abrem a tela principal por SPA, com fallback para um atalho permitido. Relatórios oferece Essencial, Completo, Busca de bens, Inquilino, Compra de imóvel e Seus relatórios conforme os gates do ator e o módulo da conta; `?tipo=` abre o formulário escolhido.

- [x] 2026-10-08 — Mapa inicial com Mensagens da equipe e grupo Relatórios filtrado pelos destinos permitidos e `RelatorioPedidoService::liberadoPara` do ator; novos formatos continuam só admin. Resumo da rotina atualizado. 74 testes/1.162 asserções do conjunto público/navegação, prévia desktop/mobile claro/escuro em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/posicionamento-20261008/`.

- [x] Mensagens em Organização e Ctrl+K, com gate do módulo `tarefas`, para `/app/mensagens`.

- [x] 10/12/2026 · **Tela inicial nova** (entrega 2 da navegação): "Quem você quer investigar?" com um campo só (`App\Support\BuscaInicio` reconhece CPF, CNPJ, placa e matrícula pelo formato; `GET /app/inicio/busca`, rota `app.dashboard.busca`), os seis assuntos da landing (abrem Consultas com `?assunto=`, que pré-marca o chip do catálogo por `AssuntosCatalogo::chipNoCatalogo`, ou `?entrada=placa`), "Continue de onde parou" (`InicioService::recentes`: consultas, investigações e relatórios da conta, gate pelos destinos do `PaletteRegistry`, selo do histórico), "Acompanhando" (só com processo monitorado ou OAB), Clara e WhatsApp comercial. O mapa em rede e o painel por visão saíram: `?painel=1` redireciona ao Início; views, `/app/dashboard/atividade` e `/app/dashboard/dados` apagados. `PainelAdvogadoService`, `PainelImobiliariaService` e o cockpit do `DashboardDataService` ficaram sem tela e saem na entrega 3.
- [x] `/app/dashboard` abre um mapa limpo de ferramentas inspirado na landing, com links diretos filtrados pelo `PaletteRegistry::build` (gates e módulos da conta).
- [x] A entrada não monta KPIs, atividade, trial ou gráficos. O painel anterior continua em `/app/dashboard?painel=1`, no link “Ver painel”. Fiscal aparece na visão contador; a visão pessoal continua na sidebar.

- [x] 2026-10-11 — Início em rede, conforme o fluxograma do hero da landing: marca central, conexões curvas e ferramentas com atalhos satélites diretamente visíveis no desktop. O seletor de categorias foi substituído após feedback do usuário. Títulos abrem a ferramenta; no celular, cada nó oferece “Atalhos” em popover nativo com fechamento por botão/Escape. Permissões e visão fiscal preservadas.

`autenticado/dashboard/index.blade.php` mantém os destinos filtrados; `public/js/dashboard.js` mede as conexões com `ResizeObserver`, destaca a ramificação por hover/foco e anima um pulso curto, respeitando movimento reduzido. Cleanup remove listeners, observer e popovers ao sair via SPA. Sem JavaScript/suporte a popover, os atalhos ficam visíveis e a rolagem é natural.

### Rede por visão (2026-10-11)

- [x] Contador: Consultas (inclui Monitorar CNPJs), Inteligência fiscal na primeira linha à direita, Investigação sem atalho de bens, Calculadoras somente com simulação tributária, Relatórios Essencial/Completo/histórico e Rotina do escritório. Processos, OAB, prazos e cálculos judiciais não entram na rede.
- [x] Advogado: Consultas, Investigação, Calculadoras judiciais, Processos/OAB/prazos/vigilância, Relatórios e Rotina do escritório. Fiscal, simulador tributário e monitoramento de CNPJs não entram na rede.
- [x] Imobiliária: Consultas, Investigação/bens, Relatórios e Rotina do escritório; prioriza Inquilino e Compra de imóvel entre os formatos permitidos. Sem fiscal, acompanhamento processual ou cálculos judiciais.
- [x] Os grupos e atalhos continuam sujeitos aos gates do ator/módulos da conta. A visão filtra a navegação do Início, sem mudar autorização das rotas. O centro da rede acompanha a quantidade de grupos; não há nó fiscal isolado no rodapé.
- [x] A troca pela sidebar recarrega o dashboard inteiro após salvar a preferência, evitando HTML de prefetch/snapshot de outra visão, inclusive depois de entrada SPA; em outras páginas, conserva a tela atual. `public/js/layout.js` verifica o caminho no momento do submit.
- [x] Painel mobile de atalhos compacto: até 360 px de largura, links de 14 px com área de toque de 44 px, distribuição pela largura do texto e padding reduzido. Fecha por botão, Escape ou toque fora; não altera o desenho desktop.

Validação: Blade real com ator sintético e Chromium, três visões × 1366/390 px × claro/escuro, sem overflow horizontal; rede termina até 657 px no desktop e 630 px no celular. Painéis mobile de Relatórios/Rotina abaixo de 280 px, teclados e alternância de tema conferidos. Troca imobiliária → advogado → imobiliária exercitada com `layout.js` real, recarga real de documento e resposta de salvamento simulada em desktop/celular claro/escuro. A casca autenticada em produção não foi validada com sessão real. Evidências: `assets-privados/dashboard-visoes-20261011/`. Em telas menores ou com zoom, rolagem natural preserva o conteúdo.

## Regra vigente — grupos flyout no produto (2026-11-26)

**Pedido do Felipe:** acessibilidade, chegar em cada tela pela sidebar como no console, e tirar a
faixa de abas sob a topbar (achada feia). Abordagem escolhida entre três (botão dividido e sanfona
descartados): a mesma peça do console.

| Bloco | Destinos |
|---|---|
| Inicial, todas as visões | Início · Clara · **Consultas** (grupo) · Investigação · **Relatórios** (grupo) |
| Inicial, advogado e imobiliária | Bens |
| Jurídico, advogado | **Processos** (grupo: Processos, Acervo, Vigilância, Prazos, Radar) · OAB · Cálculos |
| Jurídico, imobiliária | **Processos** (grupo) |
| Fiscal, contador | **Notas fiscais** · **Importação** · **Clearance** · **Inteligência** (4 grupos) |
| Organização | Mensagens · Tarefas · Equipe · Clientes · Participantes · Arquivos |

- [x] `x-sidebar.grupo-produto` lê os filhos de `AbasConta::para($familia)`, com os mesmos gates de
  módulo. Mais de um filho: grupo flyout; um: link direto; nenhum: some.
- [x] `AbasConta::caminhosAtivos()` acende o filho certo nas telas de detalhe (lote, nota do
  clearance, `/app/bi/*`). O gatilho nasce aceso no servidor; o `setActiveLink` refaz no SPA.
- [x] Prazos, Vigilância e Radar existem só dentro de Processos (soltos, apareciam duas vezes).
- [x] Relatórios sem liberação segue link direto com selo "Em breve".
- [x] `x-abas-produto` apagado das 27 telas. `x-abas-pagina` (Minha conta, Assinatura e saldo) fica.
- [x] Tipografia e flyout de grupo (16 px, 44 px, flyout de até 320 px com título) saíram do
  escopo `.admin-console-shell` e valem para console e produto.
- [x] Celular: Esc fecha uma camada por vez (submenu, depois gaveta). Antes, o Esc do drawer
  fechava a gaveta e deixava o submenu solto na top layer, também no console.

Validação: Blade da worktree com ator sintético (transação desfeita), Chrome headless, 5 telas ×
1440/390 px × claro/escuro: sem faixa de abas, sem overflow, sem erro JS, grupo da tela aceso,
submenu abre por clique e fecha por Esc. Limite: o headless reporta `hover: none`, então rail
64 ↔ 256 e o flyout ao lado da sidebar (desktop) não foram medidos; é o mesmo código do console.

## Regra anterior — acessos visíveis, grupos discretos (2026-10-01; abas e itens soltos de Processos substituídos em 2026-11-26)

**Feedback do Felipe:** a redução rígida a 7/5/5 itens não ficou boa. A preferência passou a
ser **mais destinos visíveis, com grupos discretos**, seguida do pedido de aumentar a fonte.
Esta revisão substitui o brief minimalista; o número de itens não é objetivo por si só.

A navegação tem dois acessos iniciais (Início / Consultas), um bloco do vertical e Organização.
Os títulos são pequenos orientadores, sem caixa, chevron ou interação de expandir/recolher.

| Bloco | Destinos |
|---|---|
| Inicial, todas as visões | Início · Consultas · Investigação |
| Inicial, advogado e imobiliária | Bens (acervo patrimonial, gate `BuscaBens::acervoLiberadoPara`) |
| Jurídico, advogado | Processos · Prazos e audiências · Vigilância · OAB · Cálculos |
| Jurídico, imobiliária | Processos · Prazos e audiências · Vigilância |
| Fiscal, contador | Notas fiscais · Importação · Clearance · Inteligência |
| Organização, todas as visões | Clientes · Participantes · Arquivos |

- [x] Prazos, Vigilância e Participantes recuperam acesso direto. A ficha do cliente conserva
  o botão de Participantes filtrado por cliente.
- [x] Fiscal deixa de ser um item guarda-chuva: os quatro assuntos têm entrada própria.
- [x] As páginas fiscais têm **uma única faixa de abas**, apenas do assunto aberto:
  Listagem/Dashboard/Catálogo, EFD/XML/Histórico, etc. Removida a faixa superior duplicada.
- [x] Processos conserva Processos/Acervo/Vigilância/Prazos (a 1ª aba, `/app/processos`, chamava-se "Monitorados" até 16/10/2026; hoje é busca + monitorados) e Consultas conserva
  Nova consulta/Histórico/Monitoramento nas URLs existentes.
- [x] Rótulos **16px**, ícones **20px**, linhas **44px** em todo o nav, inclusive Admin/Marketing; títulos de grupo 13px, seletor 14px. Abas internas do Admin também usam 16px/44px.
- [x] Minha empresa, Status com badge, API e demais opções da conta ficam no rodapé.
- [x] Investigação tem item no topo comum (advogado, imobiliária e contador), sob o gate do
  canvas (`BuscaBens::liberadaPara` + módulo `consultas`). Visão filtra somente menu, sem gate
  novo nas rotas; permissões reais continuam via `AccountContext`/`ModuloRotas`.
- [x] **Bens** (`/app/bens`) logo abaixo de Investigação, só advogado e imobiliária
  (`data-sidebar-visoes`); contador acessa pelo Ctrl+K. Gate do ACERVO
  (`BuscaBens::acervoLiberadoPara`), sem selo Breve. `BUSCA_BENS_ACERVO_PUBLICO=true` desde 2026-10-02:
  todos os clientes dessas visões veem.
- [x] Troca de visão AJAX, rollback, cleanup SPA, faixa ativa e rail 64 ↔ 256px preservados.

- [x] Avatar do perfil mantém posição e círculo de 28px durante abertura/recolhimento do rail.

### Artefatos e invariantes

`autenticado.partials.sidebar` organiza os blocos. Os quatro assuntos fiscais vêm de
`AbasConta::para('fiscal')`, com fallback para uma rota permitida em contas restritas, e cada um
vira `x-sidebar.grupo-produto` (2026-11-26). O `PaletteRegistry` segue independente da visão.

`public/css/sidebar.css` define tipografia e espaçamento. Os títulos de bloco mantêm sua
altura e mudam apenas opacidade no rail: sem `display` na coreografia. `hidden` filtra visão.
Não cortar overflow para simular que o menu cabe; rolagem permanece para telas menores.

### Medição — após ampliar a fonte

Chromium desktop com hover real via CDP em **1366×768**, sidebar renderizada pelo Laravel
com usuário sintético e assets reais. Conteúdo inclui padding do nav.

| Visão | v2 rejeitada | Revisão atual | Disponível sem trial |
|---|---:|---:|---:|
| Advogado | 298,8px | 528px | 595px |
| Imobiliária | 216px | 440px | 595px |
| Contador | 216px | 484px | 595px |

São 10/8/9 destinos para uma conta com todos os módulos, consequência da organização,
não limite obrigatório. Posições verticais idênticas no rail e no painel aberto; itens de 44px.
Com trial ativo, há 538px disponíveis: as três visões também cabem sem rolagem.

### Verificação

- 70 testes PHP / 492 asserções verdes em `SidebarTest`, `CommandPaletteTest` e `TopbarTest`,
  no container de testes com banco temporário exclusivo.
- Chromium: troca AJAX nas três visões, rollback em falha, sem POST duplicado após
  reinicializar o layout, faixa ativa e geometria do rail. Testes de resposta SPA e faixa
  única de abas fiscais incluídos na suíte.
- Prévia dos três menus: `/var/www/html/storage/app/arquivo-assets-20261015/preservados/previas-antigas/sidebar-v3-preview.png`.

### Log de progresso

- 20/12/2026 — Conferidos perfil e saída nos dois temas por teclado, mouse e toque. A simulação em oito tamanhos abriu o perfil e registrou um único POST com token ao acionar **Sair**.

- 20/12/2026 — Com três cotas do Comercial, o resumo passou de 204 para 114 px de altura em 1440 × 900 e de 182 para 107 px em 390 × 844. Conferidos 14 cenários em seis tamanhos, nos temas claro e escuro. O título de 14 px mantém **Plano Investigação 50** em uma linha. Em 667 × 320, o rodapé acomoda o título, as três cotas, o aviso de limite do teste e os links de conta. Em alturas menores, as linhas mantêm seu tamanho e o rodapé permite rolagem.

- 20/12/2026 — O cabeçalho atualiza o plano ao iniciar uma consulta no painel ou na Clara. O Estúdio recarrega a cota da busca por nome sem perder a seleção.

- 2026-11-26 — Grupos flyout no produto (Consultas, Relatórios, Processos, 4 fiscais) e fim da faixa `x-abas-produto`; Esc no celular fecha uma camada por vez.

- 2026-10-12 — Dashboard com mais respiro entre grupos e atalhos. Blade real com ator sintético validado no Chromium nas três visões, 1366/900/390/320 px e ambos os temas: sem overflow horizontal ou erros JS, popovers, foco e alternância de tema aprovados. Revisão visual desktop/celular claro/escuro; sem sessão autenticada real de produção. A medição de altura de 11/10 acima é histórica, anterior a este espaçamento.

- 2026-10-12 — Toque fora dos atalhos mobile agora só fecha o painel: captura de pointerdown/click impede navegação nos links ao fundo, mesmo quando o light-dismiss nativo fecha antes do click. Segundo toque, links internos, Escape e cleanup cobertos por `tests/Frontend/dashboard-atalhos-toque.test.mjs`.

- 2026-10-11 — Corrigido clique perdido no seletor: `focusout` com `relatedTarget=null` não fecha as opções antes de `click/submit`; clique fora, Escape e foco externo continuam fechando. Regressão `tests/Frontend/sidebar-visao-foco.test.mjs` cobre perda de foco, reinicialização e envio único; sidebar real validada em desktop/celular claro/escuro.

- 2026-10-11 — Troca de visão no dashboard passou a recarregar o documento após confirmação do save; validação verifica que Processos/Calculadoras entram e saem na troca imobiliária ↔ advogado.

- 2026-10-11 — Rede filtrada por visão, fiscal integrado ao contador, atualização imediata ao trocar visão e painel mobile de atalhos compactado; 12 prévias e fluxo de troca validados.

- 2026-10-11 — Rede de atalhos com marca central, ramificações e links satélites; revisão após feedback do usuário sobre o seletor de categorias. Blade e SPA reais conferidos em desktop/celular, claro/escuro, com popovers e navegação por teclado.

- 2026-10-11 — Nomes das ferramentas clicáveis e atalhos dos cinco relatórios/histórico; navegação e retorno SPA verificados com Blade/bundle reais e transporte simulado em desktop/celular, claro/escuro, sem chamadas externas.

- 2026-10-05 — Por orientação do usuário, Tarefas e equipe e Equipe e acessos ficam no grupo Organização da sidebar; acessos do Início e da tela de membros preservados.

- 2026-10-05 — Acesso facilitado: Início → Escritório → Tarefas e equipe / Conversas; Equipe e acessos direto no menu e na colaboração para gestores.

- 2026-10-05 — Tarefas e equipe incluídas na sidebar e no Ctrl+K, com permissão `tarefas`; [contrato](../produtos/colaboracao.md).

- 2026-10-05 — Menu inicial adaptado ao celular: botões em linhas completas, resposta ao toque e menos espaço no cabeçalho.

- 2026-10-05 — Entrada com mapa de atalhos; painel secundário mantém indicadores, sem calculá-los na entrada.

- 2026-10-02 — Bens entra na sidebar para advogado e imobiliária, sob o gate do acervo; acervo aberto ao público no mesmo dia.

- 2026-10-02 — Investigação volta à sidebar no topo comum, visível nas três visões.

- 2026-10-01 — Avatar fixado sem troca de alinhamento durante a animação; posição e dimensões constantes nos 112 quadros amostrados no Chromium com markup renderizado da sidebar.

- 2026-10-01 — Tipografia ampliada estendida ao console Admin/Marketing e às abas internas do Admin.

- 2026-10-01 — Revisão após feedback: destinos diretos em grupos discretos, fonte de 16px,
  ícones de 20px, linhas de 44px e remoção da dupla faixa de abas fiscais.
- 2026-10-01 — Versão minimalista 7/5/5 entregue e rejeitada pelo usuário; substituída acima.

**Histórico abaixo:** descreve desenhos anteriores. A regra vigente acima tem precedência.

## Menu expansível da conta (2026-09-22)

O menu aberto mantém o rail expandido (`sidebar--conta`). Fecha ao escolher destino, clicar fora ou pressionar Escape. Avatar permanece no rail; três pontos substituem o chevron, e Sair fica dentro do menu, sem seta solta no rodapé.

Cartão flutuante com borda e sombra, linhas de 48 px, ícones alinhados, separador antes do Console e foco de teclado visível. Nome e plano têm pesos distintos; o gatilho destaca quando aberto. Altura limitada com rolagem em telas baixas, sem deslocar a navegação.

## Console canônico: admin e marketing (2026-09-22)

- [x] Menu expansível do usuário tem uma única entrada **Console**: admin abre `/app/admin`, marketing abre `/app/marketing`; permissão lida do ator.
- [x] Uma árvore em `AdminNav::grupos()` e um único bloco de sidebar para admin e marketing.
- `AdminNav::gruposPara($actor)` filtra destinos com as mesmas permissões dos middlewares.
- Admin vê os grupos administrativos, Clientes novos e Funil. Marketing vê Clientes novos e Funil.
- WhatsApp aparece somente quando `podeAcessarWhatsapp()` permite, respeitando revogação individual.
- As rotas e ações continuam protegidas por `EnsureAdmin`, `EnsureMarketing` e `EnsureWhatsappAcesso` (403), inclusive acesso direto.
- Filas administrativas só são consultadas para admin; badges de WhatsApp só para quem pode acessá-lo.
- Validação: `tests/Feature/Marketing/ChapeuNavegacaoTest.php`.

Log: 2026-09-22 — unificada navegação de admin e marketing; destinos filtrados pelo ator e regressões de acesso direto cobertas.

## Rodapé: 1 destino por assunto (2026-08-17)

### O que mudou

O `<details>` do rodapé abria **13 linhas** — 2 headings (`Conta`, `Financeiro`), 8 destinos,
um heading de Admin, um divisor e o item de admin — para escolher entre telas que são o mesmo
assunto. As 8 viraram **abas** de duas telas:

| Família | Endereço | Abas |
|---|---|---|
| Minha conta | `/app/perfil` | Perfil · Equipe e acessos · Privacidade · Notificações |
| Assinatura e saldo | `/app/saldo` | Saldo e recarga · Consumo e faixa · Planos |

O rodapé ficou com **Minha conta · Assinatura e saldo · Suporte · Admin** (os dois últimos
gateados) + `Sair`.

### Financeiro: saiu em 2026-08-17, voltou em 2026-08-18

Na primeira versão o menu tinha só `Minha conta`, com o argumento de que a porta do financeiro
era o **chip de saldo da topbar** (`[💳 Saldo R$ … + Recarregar]` → `/app/saldo`). O chip continua
lá e continua sendo o caminho rápido, mas ele anuncia **saldo e recarga**: quem procura
assinatura, extrato ou consumo procura junto de "Minha conta", e o rodapé é onde o assunto conta
mora. Um segundo caminho não é um segundo controle — o chip não guarda estado próprio, os dois
levam à MESMA rota (`/app/saldo`) e ao mesmo `AbasConta`. Foi por isso que a troca de visão
(2026-08-08) e o sino (topbar) não podiam ficar em dois lugares: ali havia estado duplicado.

O item é gateado por `$__ehDono` — cobrança é do dono
(`EnforceAccountAccess::isBillingRoute`), e item visível que devolve 403 é pior que item ausente
(mesma regra do resto do menu e do `PaletteRegistry`). O colaborador continua vendo o saldo no
chip da topbar: leitura não é cobrança.

⚠️ A família financeira mora em **três raízes** (`/app/saldo`, `/app/faixa-comercial`,
`/app/planos` — as abas do `AbasConta`), então o item leva
`data-active-paths="/app/faixa-comercial,/app/planos"`: casar só o prefixo do `href` acenderia o
menu numa aba de três. Para isso o `layout.js` passou a medir o link do rodapé com o mesmo
`sidebarMatchLength` dos itens do nav, em vez do `matchesSidebarPath` cru.

### Invariantes

- **Aba nova entra em `App\Support\AbasConta`, não no blade.** Ele é a fonte única dos rótulos,
  dos endereços e dos gates (equipe só para quem tem `canManageTeam()`); o `PaletteRegistry`
  lê os mesmos endereços, e o breadcrumb da topbar lê o `PaletteRegistry`. Três tabelas de
  "caminho → nome" seria garantir divergência.
- **Cada aba é rota de verdade, renderizada no servidor** (`<a data-link>`, não toggle de
  `display`): deep link, botão voltar e trilha continuam valendo, e a aba não carrega quatro
  controllers de uma vez.
- **`x-abas-pagina` põe `data-no-active` em toda aba.** O `setActiveLink` do `layout.js` carimba
  `text-gray-600` em qualquer `[data-link]` genérico — a aba ativa nasceria cinza. Mesmo motivo
  dos links da topbar.
- **O `<h1>` é a FAMÍLIA ("Minha conta"), não a tela.** Quem nomeia a tela é a aba ativa; sem
  isso o usuário lia "Perfil" numa página cujo menu diz "Minha conta".
- **A casca da tela é de largura total nas 4 abas de conta.** `/app/perfil/configuracoes` tinha
  `max-w-3xl mx-auto` no wrapper de fora e a faixa de abas nascia centrada — ela pulava na
  horizontal ao sair de Perfil. Quem é estreito é o formulário, num wrapper interno.
- **`ResolveAccountContext` decide "rota pessoal" por URI e `app/perfil*` está na lista.** Sem
  isso o colaborador seria trocado pelo DONO ao abrir `/app/perfil` — e editaria o perfil de
  outra pessoa. Foi o achado que precedeu a mudança.
- **URI antiga responde `301` só no GET** (`Route::get(... fn () => redirect(..., 301))`, nunca
  `Route::redirect`, que registra **ANY** e engoliria o `PATCH /app/perfil` de salvar o perfil).
  Os verbos de escrita **não se mudaram**: continuam em `/app/perfil`, `/app/equipe/*`,
  `/app/privacidade/*`, `/app/configuracoes/notificacoes`. Endereço de ação não é endereço de
  tela.
- **`/app/planos` e `/app/faixa-comercial` mantiveram a URI.** `/app/planos` é destino da landing
  e de links já enviados (até 2026-10-20 era também o `back_url` do preapproval do Mercado Pago). A
  unificação ali é de navegação, não de rota.
- **`border-bottom-width` da aba é inline.** `border-b-0` nunca tinha sido usada no projeto e não
  existe no CSS compilado — a aba nasceria com a borda de baixo cortando a faixa até alguém
  rodar `npm run build`.

### Acabamento das duas telas (2026-08-17)

- **`/app/perfil/privacidade`**: o cartão "Situação" era estreito, colado à direita, dividindo a
  linha com uma frase solta — meia tela vazia. Virou faixa de largura total em 3 colunas, e cada
  estado ganhou a frase que diz o que ele significa: "Sem registro" sozinho não informa nada a uma
  base leiga. O bloco **"Dados desta conta"** (clientes, participantes, importações, consultas)
  **saiu**: é volume ADMINISTRADO, não dado pessoal do titular, e ocupava a dobra inteira antes das
  ações que a tela existe para oferecer. Os números seguem no export — `titularidade()` continua
  alimentando o PDF da trilha, então **não remover do controller**.
- **`/app/perfil` (Perfil), revisão 12/10/2026:** Dados pessoais vêm logo após as abas,
  com pendências por campo calculadas por `PendenciasCadastro`, sem repetir o banner global.
  Nome/ID/data ficam em apoio lateral (abaixo no celular); consumo e saldo têm link para a
  área financeira, visível apenas ao titular. E-mail mantém bloco próprio; troca de senha
  fica em seção recolhível. Abas do perfil têm rolagem horizontal e alvos de 44 px.
  “Salvar alterações” informa “Salvando…”, impede envio duplicado, mostra sucesso/erro e
  preserva valores após falha. Erros de validação focam o campo; sucesso atualiza pendências,
  nome exibido e aviso global. Máscaras e contrato de ator/conta permanecem compartilhados.
- **`/app/perfil/configuracoes`**: era uma coluna de 768px presa à esquerda. Virou grid de 12 com as
  DECISÕES na principal (alertas + resumo) e, na lateral, "por onde chega" (canal, com ponteiro
  para trocar o e-mail no Perfil), "onde os alertas ficam" (a central — sem esse ponteiro, desligar
  um alerta parece apagá-lo) e "sempre enviados". O rodapé centrado sobre avisos não-desligáveis
  virou card: ele responde a uma pergunta real ("por que ainda recebo e-mail com tudo desligado?").

### Onde mexer

| Quero… | Arquivo |
|---|---|
| Rótulo, ordem ou gate de aba | `app/Support/AbasConta.php` |
| Forma da faixa (cor, densidade) | `resources/views/components/abas-pagina.blade.php` |
| Linha do rodapé | `resources/views/autenticado/partials/sidebar.blade.php` |
| Endereço no Ctrl+K e na trilha | `app/Support/PaletteRegistry.php` |

## Paleta navy (2026-08-17)

### Por que

A sidebar era branca ao lado de um conteúdo branco: a única fronteira entre menu e tela era uma
borda de 1px, que some em monitor claro. O navy resolve o contraste com a cor que a marca já usa
(`#14294a`, o bloco do lockup) — não é uma cor nova no produto, é a que estava na logo.

### Tokens

Todos em `.sidebar` (`resources/css/app.css`), consumidos por todo o bloco. Trocar o tom é editar
essas linhas, não caçar `bg-gray-50` espalhado.

| Token | Valor | Onde |
|---|---|---|
| `--sb-cor-superficie` | `#13294c` | painel |
| `--sb-cor-superficie-2` | `#0e2140` | faixa da marca, faixa de visão, rodapé |
| `--sb-cor-superficie-3` | `#1b3a68` | cartão da seção fechada (DIREITO/FISCAL) |
| `--sb-cor-borda` / `-forte` | `rgba(148,178,220,.18)` / `.34` | divisórias e bordas de item |
| `--sb-cor-texto` / `-2` / `-3` | `#f6f9ff` / `#e3ecfa` / `#b6c7de` | título · rótulo de item · ícone e rótulo de seção |
| `--sb-cor-ativo` | `#3a63c8` | **preenchimento** do item ativo |
| `--sb-cor-acento` | `#7fb0ff` | barra de identidade da seção, barra do trial |
| `--sb-cor-hover` | `rgba(255,255,255,.07)` | hover de qualquer linha |

⚠️ **`--sb-cor-*` (cor) não é `--sb-texto` (opacidade do rótulo no rail).** Os dois convivem no
mesmo bloco; o prefixo existe para não colidirem.

### Invariantes

- **Item ativo é PREENCHIDO, não tingido.** A faixa `inset 3px` foi removida: sobre fundo escuro
  um fundo translúcido a 16% não se distingue do hover, e a barra dentro de uma pílula cheia é um
  segundo sinal para o mesmo estado. Ícone e rótulo do ativo viram brancos.
- **O chip de visão ativo INVERTE** (placa branca, texto navy). O antigo `#1e4679` era mais escuro
  que a faixa e lia como botão desabilitado.
- **O bloco do lockup vira realce translúcido** (`rgba(255,255,255,.10)`): navy sobre navy sumia e
  sobrava a silhueta branca do símbolo solta.
- **Cores do widget de trial moram no CSS** (`.sidebar__trial*`), não no partial. Escritas no
  blade, ficaram de fora quando o painel mudou de fundo — a barra de progresso (cinza escuro sobre
  cinza claro) virou um traço invisível.
- **O cartão do trial leva `data-no-active`.** Ele não é `[data-sidebar-link]`, então o
  `setActiveLink` do `layout.js` pintava o cartão inteiro de `text-gray-600`.
- Hex explícito em tudo (nunca `bg-*` do Tailwind v4, que compila `oklch()`) — regra do design
  system.

Topbar, drawer mobile e conteúdo seguem claros: o contraste é o produto da mudança.

## Retrátil: rail de 64px + expansão por hover (2026-08-15)

### Objetivo

256px permanentes de menu são 19% de um notebook de 1366px gastos num controle que se lê de
relance. O rail devolve **192px ao conteúdo** e mantém o menu a um movimento de mouse: passou o
ponteiro na faixa, ela expande **por cima** da tela; saiu, ela retrai.

### Forma

```text
<aside class="sidebar">            ← PEGADA no fluxo: 64px fixos
  <div class="sidebar__panel">     ← quem cresce: absolute, 64px → 256px, com sombra
```

Estado no `<html>`: `sidebar-rail`, escrito por um script inline no `<head>` do layout **antes da
primeira pintura** (sem ele a página nasce com 256px e encolhe). Desde 2026-08-16 é
incondicional: o botão de fixar saiu e o rail virou o ÚNICO modo do desktop. A leitura de
`localStorage['fiscaldock.sidebar.modo']` saiu junto — sem interruptor a preferência não teria
como ser desfeita, e quem tivesse `'fixa'` gravado ficaria preso na sidebar fixa para sempre. A
chave sobrevive órfã no navegador de quem já a tinha, sem efeito nenhum.

### Três invariantes (nessa ordem)

1. **Expandir não reflui a página.** A `<aside>` nunca muda de largura; o painel cresce em
   `position: absolute` sobre o conteúdo. Animar a largura no fluxo relayoutaria a tela a cada
   passada de mouse — foi o primeiro defeito medido nesta implementação, achado no print.
2. **A altura é idêntica nos dois estados.** Rótulo some por `opacity`, nunca `display`. Medido
   com chromium: 40 elementos do menu, `deltaMax = 0px` entre retraída e expandida. Antes do
   `white-space: nowrap` o desvio era **340px** — invisível não impede o texto de ser
   diagramado, e em 64px cada rótulo quebrava em 2-3 linhas.
3. **Teclado expande igual ao mouse** — `.sidebar--teclado` acompanha `:hover`. Sem isso o Tab
   navegaria por um menu invisível.
   ⚠️ **`:focus-within` não serve** e foi o que travava o rail aberto (relato do Felipe: *"ao
   afastar o mouse para fora da sidebar ele deve colapsar"*): clicar num item deixa o foco nele,
   e o foco não se perde quando o mouse vai embora — depois do PRIMEIRO clique no menu, a
   sidebar só retraía se o usuário clicasse em outro lugar da página. O critério certo é
   `:focus-visible` (foco vindo do teclado), mas `:focus-visible-within` não existe;
   `:has(:focus-visible)` na mesma regra do `:hover` faria o navegador sem suporte descartar a
   regra inteira — e aí nem o mouse abriria o menu. Então quem põe e tira a classe é o
   `layout.js` (`focusin`/`focusout`, com `relatedTarget` para o Tab que só anda de item).
   Sem JS sobra o `:hover`, que é o caminho principal.

### Detalhes que não são acidente

- **Gate `@media (hover: hover)`**: em tela de toque não existe "passar o mouse". Lá a sidebar
  segue drawer (mobile) ou fixa (tablet grande). Chromium headless também reporta `hover: none` —
  para screenshotar é preciso reinjetar o bloco sem a feature e provocar `:focus-within`.
- **Atraso assimétrico**: 80ms para abrir (não abre em travessia acidental), 120ms para fechar
  (tolerância para o mouse que sai e volta).
- **Texto e largura se sobrepõem ~40%** (retiming de 2026-08-15 — ver "Passe de fluidez" abaixo).
  Abrindo: a largura roda 80→250ms e o texto entra em 145→295ms, quando o painel já passou de
  180px. Fechando: o texto sai em 120→210ms e a largura encolhe em 170→330ms.
  Timing em três variáveis no `<aside>` (`--sb-trans`, `--sb-atraso-forma`, `--sb-desloc`), um
  valor por estado: quem lê é cada elemento, ninguém repete número.
- **O que troca de forma (posição do sino, chips da visão, seta da seção) é
  agendado com `0s` de duração e `transition-behavior: allow-discrete`** — o instante muda, não
  o valor. Assim nada além da largura se mexe durante a expansão. Onde não houver suporte, a
  troca volta a ser imediata, sem quebra.
- ⚠️ **Chromium headless não serve de oráculo para `:hover`/`:focus-within` ao longo do tempo**
  (reporta `hover: none` e, sob `--virtual-time-budget`, não reverte o estado). Serve para medir
  a ABERTURA (foi assim que o atraso do texto foi conferido: opacidade 0 até a largura chegar em
  255px) e para provar estabilidade vertical. O fechamento é contrato de CSS declarado, não
  observável ali.
- **O que carrega ESTADO continua visível no rail**: a contagem do item fica no canto do ícone.
  Um número que só existe no hover é um número que ninguém lê.
  ⚠️ **A contagem do item é a MESMA PEÇA do contador da topbar** (2026-08-16): pílula de 16px,
  9px bold, `#b45309`, ancorada 5px para fora do ícone em cima e à direita — idêntica nos dois
  estados, sem transição nenhuma. Ver "O badge que não parava de viajar" abaixo.
  🔴 **O sino de alertas NÃO mora mais aqui** (2026-08-17): virou ação da topbar, ao lado do
  atalho do perfil, e com ele saíram as regras de rail que o encolhiam para o canto da logo.
  Dois sinos para o mesmo contador é a armadilha da troca de visão. [`topbar.md`](topbar.md)
- **Seção no rail NÃO é representada.** Houve sigla de 3 letras (`PNL/CNS/DIR/FIS/CAD`, prop
  `short`) e depois ícone sólido de 15px; as duas saíram em 2026-08-16. Ambas precisavam entrar e
  sair de cena durante a mudança de largura, e isso lia como um segundo movimento disputando
  atenção com o painel. Quem orienta no rail é a coluna de ícones dos ITENS; título de seção é
  orientação, não destino. **Aberta, o chevron some** — sem rótulo ao lado, chevron sozinho é
  glifo perdido. Fechada ele fica, como única promessa de que há conteúdo atrás.
- **O cartão da seção fechada não existe no rail** (2026-08-16): fundo branco, borda, sombra e
  barra de 3px prometem conteúdo escondido, e a promessa precisa de um TÍTULO ao lado para dizer
  conteúdo de quê. Sem título e sem sigla sobrava uma caixa vazia de 40px com um chevron dentro,
  que lê como campo desabilitado.
- **Faixa de visão**: os 3 chips não cabem em 40px úteis, então fica só o ativo, trazido para a
  frente por `order` e mostrando o **ícone** da visão — calculadora (contador), balança
  (advogado), prédio (imobiliária). A primeira versão estampava a inicial (C/A/I) e foi
  rejeitada: letra solta não diz nada a quem abriu o produto hoje. Mapa `slug → path` no
  `x-visao-chips`, com fallback — visão nova aparece sem ícone em vez de quebrar — e o
  `title`/`aria-label` seguem nomeando a visão por extenso. Esconder a faixa inteira mudaria a
  altura e violaria o invariante 2. **O ícone sai antes de o painel andar e o rótulo entra depois
  de ele parar** — vãos `--sb-atraso-icone` / `--sb-atraso-conteudo`, ver "O chip de visão trocava de
  conteúdo no meio do movimento".
  ⚠️ **O piso de 42px é da FAIXA, não do chip.** Com `items-stretch`, a altura do botão vira
  `42 − 16 = 26px` independente do conteúdo; o chip do rail ainda precisa de `padding-block: 0`,
  senão o ícone de 14px soma 28px contra os 26px do texto e o menu sobe 3px a cada expansão
  (medido).
- **Ícone centralizado sem regra nova**: `nav.px-3` + `item.px-3` colocam o ícone em 24–40px,
  exatamente o centro de 64px. O rail foi dimensionado a partir disso.

### Passe de fluidez (2026-08-15, segunda rodada)

Relato do Felipe: *"essa animação da sidebar expandindo e colapsando não está fluida e polida"* e
*"aquele wrapper expansível não está bonito quando ela está retraída"*. O que foi achado ao medir
(chromium headless, com `--blink-settings=primaryHoverType=2,availableHoverTypes=2` para forjar
`hover: hover`, e `:focus-within` no lugar do `:hover`):

| Sintoma | Causa | Correção |
|---|---|---|
| Parecia lenta e em dois tempos | 400ms nos dois sentidos, com texto e largura em janelas disjuntas | 295ms abrindo / 330ms fechando, com ~40% de sobreposição; `cubic-bezier(0.2,0,0,1)` na abertura e `(0.4,0,1,1)` no fechamento, no lugar de `ease` nos dois |
| Rótulo "piscava" no lugar de entrar | fade puro, sem deslocamento | `--sb-desloc` (4px) em `transform` — só nos textos, não nos acessórios da borda direita |
| Seta da seção pulava **duas vezes** por expansão | `.sidebar__section-toggle-copy { width: 0 }` sem transição nenhuma: saltava no instante 0, ainda com o título opaco, e o `justify-content` virava 250ms depois | largura da cópia agendada com o resto da forma (`0s var(--sb-atraso-forma)`) |
| Botão de fixar, rótulo do "Sair" e ícone da visão **pipocavam** no começo da animação | `display` agendado **não é simétrico**: indo para `none` o atraso vale, vindo de `none` a troca é no instante 0 | quem existe em um estado só usa `width: 0` + `overflow: hidden` + opacidade: some em 80ms (antes de a largura se mexer), volta em `--sb-atraso-forma` |
| Chip de visão mostrava ícone **e** rótulo por 210ms ao fechar | mesmo defeito do `display` | idem |
| Seção aberta virava um chevron solto no rail | nada substituía o título invisível | chevron escondido quando a seção está aberta (a sigla que entrou junto foi removida em 2026-08-16) |
| **Não retraía ao afastar o mouse** | `:focus-within`: o clique no item deixa foco na sidebar, e foco não vai embora com o mouse | classe `.sidebar--teclado` posta pelo `layout.js` só em `:focus-visible` (invariante 3) |

Dois esmagamentos de flex vieram de brinde com o `overflow: hidden` (que zera o tamanho mínimo
automático do item flex) e **só apareceram na medição**, não no print:

- `.sidebar__logout-btn` com `px-4` + `gap-2` não cabe em 40px: o ícone do "Sair" foi medido com
  **largura 0** — o rodapé do rail ficava sem glifo nenhum. Sem padding e sem gap no rail.
- a sigla dentro do `<summary>` (`px-2` + dois gaps) foi medida com **3px** ("DIR" virou um
  risco). Padding zerado no rail + `flex-shrink: 0` na sigla e no ícone do sair. (A sigla saiu em
  2026-08-16; o padding zerado e o `flex-shrink` do ícone do sair continuam valendo.)

E uma regressão de invariante achada pela régua, invisível no print: dar `display: block`
permanente ao `.sidebar__visao-icone` fez o ícone de 14px somar altura no estado **expandido** —
a faixa de visão foi de 42px para 56px e, como ela fica acima do nav, **o menu inteiro descia
14px a cada expansão**. Correção: a altura vai a zero junto com a largura. Reconferido depois:
os 12 `.sidebar__item` medem `142|176|210|293|327|361|469|503|537|725|759|793` nos **dois**
estados — `deltaMax = 0px`, invariante 2 de pé.

`prefers-reduced-motion` passou a zerar também `--sb-trans`/`--sb-atraso-forma`/`--sb-desloc`:
antes só o painel parava, e o resto continuava animando (agora deslizando) sobre uma largura que
trocava de imediato — pior que o movimento inteiro.

### O chip de visão trocava de conteúdo no meio do movimento (2026-09-05)

Duas queixas do Felipe, no mesmo controle: *"o texto dos botões Advogado / Contador / Imóvel só
deve aparecer após expandir totalmente a sidebar"* e, depois, *"o ícone aparece no começo da
transição de ícone pra frase e depois some — deveria só sumir, sem aparecer depois de começar a
animação"*.

#### A causa não era o relógio — era a CAMADA

Medido com hover REAL (CDP `Input.dispatchMouseEvent` + amostras de `getComputedStyle` a cada
35ms) na página `/app/dashboard` renderizada de verdade, não num repro: no rail fechado o chip já
estava com **`font-size: 14px`** e `transition-property: transform`. As regras do rail não estavam
sendo aplicadas — e não por especificidade.

`motion.js::ligarPressao()` carimba `.motion-pressiona` em **todo `<button>`** da página, e
`.motion-pressiona` declara a SHORTHAND `transition: transform var(--motion-rapida) …`, que zera
`transition-property` para `transform`. Ela mora em **`@layer utilities`**; as regras do rail
moram em **`@layer components`**. Camada vence especificidade: um seletor de 1 classe apagou
`html.sidebar-rail .sidebar:hover .sidebar__visao-btn`. Resultado: os atrasos de `font-size` e
`order` deixavam de existir e o rótulo aparecia no INSTANTE do hover, recortado dentro de um chip
de 18px — exatamente a "frase quebrando" do relato.

🔴 **Regra que fica:** a sidebar tem coreografia própria e `ligarPressao` não entra nela
(`if (el.closest('.sidebar')) return;`, ao lado do `td, th` que já existia). Qualquer efeito
global escrito como shorthand de `transition` em `@layer utilities` apaga a coreografia de quem
estiver em `components` — a suspeita, quando um atraso do rail "não funciona", é a camada, não o
tempo.

#### O relógio, depois de a cascata voltar a valer

O conteúdo do chip ganhou dois vãos próprios, porque texto e ícone são inversos um do outro:

| Vão | Abrindo | Fechando | Rege |
|---|---|---|---|
| `--sb-atraso-forma` | 250ms | 210ms | rótulos, títulos, siglas, forma dos itens |
| `--sb-atraso-conteudo` | **310ms** | 210ms | `font-size`/`order` do chip **e** o card do usuário (nome, plano · saldo, avatar, chevron) |
| `--sb-atraso-icone` | **60ms** | **340ms** | `width`/`height`/`opacity` do `.sidebar__visao-icone` |

A largura do painel roda **80→250ms** abrindo e **170→330ms** fechando. Daí os números: o rótulo
entra 60ms DEPOIS de a expansão acabar (empatar com o fim não bastava — a largura anda no
compositor e perde quadros, o `font-size` é cronômetro e chega na hora), e o ícone sai 20ms ANTES
de a largura começar. Fechando é o espelho: rótulo sai antes de encolher, ícone volta só com o
painel já parado.

**Por que o ícone não pode ficar em cena durante a expansão** (foi a primeira tentativa, e o
Felipe pegou): no rail os chips inativos estão esmagados a 0px pelo flex, então os ícones deles
**vão aparecendo** conforme o chip ganha largura — três ícones nascendo no meio do movimento para
sumirem 200ms depois. O chip atravessa a expansão **vazio**, de propósito.

Medido na página real depois do conserto (hover em `x=30`, `hover: hover` forjado):

```
ABRE   31ms painel  64px · texto 0 · ícone 14px      (rail parado)
ABRE  111ms painel  65px · texto 0 · ícone  0px      (ícone saiu antes do movimento)
ABRE  242ms painel 316px · texto 0 · ícone  0px      (chip vazio durante a expansão)
ABRE  362ms painel 320px · texto 14px                (rótulo com o painel parado)
FECHA 217ms painel 317px · texto 14px
FECHA 253ms painel 287px · texto 0                   (rótulo sai, chip vazio)
FECHA 379ms painel  64px · ícone 14px                (ícone volta com o painel parado)
```

`prefers-reduced-motion` zera `--sb-atraso-conteudo` e `--sb-atraso-icone` junto com os outros vãos.

#### O card do usuário segue a mesma regra (mesmo dia)

*"deve aplicar a mesma coisa naquele card no final da sidebar, com o nome e perfil"*. O rodapé
lia opacidade em `--sb-trans` (145→295ms abrindo, com deslize de 4px), isto é: o nome entrava
**durante** a expansão, recortado pelo `overflow: hidden` do painel — o mesmo defeito do chip, com
outra técnica. `.sidebar__user-name`, `.sidebar__user-role`, o avatar e o chevron do `<summary>`
saíram das listas de `--sb-trans` e passaram a usar `--sb-atraso-conteudo`: somem em 80ms (antes
de a largura se mexer) e voltam com o painel parado.

A técnica é a da marca — `width: 0` + `overflow: hidden` + **`white-space: nowrap`**. O `nowrap`
não é enfeite: com largura zero e quebra permitida, o nome viraria uma linha por letra e o rodapé
(`flex-shrink-0`) roubaria altura do `.sidebar__nav` (`flex-1`), descendo a lista inteira.
Conferido nos dois estados: `.sidebar__user` mede **143px** e o primeiro item do nav fica em
**y=161** o tempo todo — invariante 2 intacto.

🔴 **O chevron do card exigiu tirar `transition-transform duration-200` do markup.** É utility
(`@layer utilities`) e apagava a `transition` declarada em `components` pela mesma razão do
`.motion-pressiona`: a seta voltava a aparecer no INSTANTE do hover, dentro do rail de 64px,
enquanto o nome ao lado dela esperava. O giro de 200ms passou para o CSS do rail, junto de
`opacity` e `width`.

Medido depois (página real, hover CDP):

```
ABRE  103ms painel  64px · nome/avatar/seta opacidade 0
ABRE  312ms painel 320px · nome/avatar/seta opacidade 0   (painel já parado)
ABRE  464ms painel 320px · nome/avatar/seta opacidade 1
FECHA 106ms painel 320px · nome/avatar/seta opacidade 0   (palco limpo antes do movimento)
FECHA 222ms painel 317px · largura começa a encolher
```

### O badge que não parava de viajar (2026-08-16)

Relato do Felipe: *"o ícone laranja deveria sumir ao começar a colapsar e reaparecer no lugar
certo, não ser transportado durante a animação"*. Três tentativas erraram o alvo antes de a
quarta acertar, e a diferença entre elas vale mais que a correção:

1. animar a geometria da pílula até virar dot;
2. trocar a geometria de uma vez, agendada em `--sb-atraso-forma`;
3. dois elementos irmãos (pílula + `.sidebar__item-badge-dot`) com opacidades opostas e uma
   variável própria (`--sb-atraso-badge`) para o instante da volta.

As três mexiam em **quando** o badge muda. O defeito era ele **mudar**: preso na ponta direita da
linha, que viaja 192px, qualquer agenda deixa alguma coisa em cena durante o percurso.

A resposta veio de outro relato — *"deve ser idêntico ao de alertas ao lado da logo, exatamente
idênticos no efeito e na morfologia"* — e do fato de que **o contador de alertas nunca teve esse
problema porque nunca se transformou**: é a mesma pílula de 16px no canto do próprio botão nos
dois estados, sem transição nenhuma. O do item passou a ser a mesma peça, ancorada no **ícone**,
que é a única parte da linha que não se mexe quando o painel muda de largura (mora a 12px da
borda esquerda nos dois estados, por `nav.px-3` + `item.px-3`).

`left` e não `right`: `right` seria medido a partir da borda que se move. O preço é a pílula
crescer para a direita com 2+ dígitos, enquanto a de alertas cresce para a esquerda — em cima de
um ícone de 16px é o lado certo para sobrar.

`.sidebar__item` ganhou `position: relative` nos **dois** estados. Âncora que aparece e some troca
o referencial do filho no instante 0 — foi exatamente assim que o badge voou pela tela da primeira
vez, e o mesmo defeito já tinha mordido o sino de alertas (regra escrita como `:not(:hover)`, que
volta ao valor herdado sem respeitar atraso nenhum).

**Regra que sobrou:** no rail, elemento que muda de LUGAR não se conserta com agendamento. Ou ele
está preso a algo que não se move, ou ele não existe durante o movimento.

### A marca cortada (2026-08-16)

*"está escrito OficialDat, não OficialData"*. Não era truncagem de string nem `.env`: medido, o
nome pede **96,14px** e a faixa oferecia **87** — o `overflow: hidden` comia o último caractere.
Quem devolveu o espaço foi a saída do botão de fixar (36px + gap), não um aperto de tipografia.
Hoje o nome ocupa 60→156 com o vizinho começando em 207.

⚠️ O `pl-4` da faixa é **intocável**: 16 de padding + 32 de logo em 64px é o que centra a marca no
rail. O `pr-3` pode encolher, porque no rail os botões saem do fluxo e a borda direita não centra
nada.

### Marca no header mobile (2026-08-16)

O lockup compartilhado usa um PNG de origem 512×512. No header autenticado mobile, depender apenas
do bundle para reduzi-lo permitia uma pintura transitória gigante quando o CSS ainda não estava
disponível. `x-brand-lockup size="xs"` agora emite `width="26" height="26"` no próprio `<img>` e
recebe `mobile-auth-topbar__brand-logo`, cuja caixa possui limite explícito de 2rem.

O nome **OficialData** em todos os lockups usa `var(--font-mono)`, a mesma família aplicada por
`font-mono` aos preços dos kits em `/app/consultas`; símbolo, nome e preço passam a falar a mesma
linguagem tipográfica sem alterar títulos ou corpo da aplicação.

### Por que a tentativa anterior foi removida e esta não é a mesma

`b6c2c157` (2026-07-22) removeu um recolhimento por clique: ele encolhia a própria `<aside>`
(`--sidebar-w`), refluindo a página, e escondia rótulos com `display: none`, mudando a altura de
cada linha. Sem hover, o rail era um estado em que o usuário **ficava preso** até clicar de novo.
Aqui o rail é transitório por construção e o layout é estável nos dois estados. A peça
reaproveitada na época foi o badge virando dot — que acabou removida em 2026-08-16, quando ficou
claro que a transformação ERA o defeito.

### Testes históricos (substituídos pela verificação acima)

`tests/Feature/SidebarTest.php` — 38 testes verdes (2026-08-16). Cravam, entre outros:
`<aside>` renderiza `.sidebar__panel` como filho único; `#sidebar-pin-btn` **não** existe e o
script de pré-pintura **não** lê `fiscaldock.sidebar.modo`; nenhum resquício de
`sidebar-collapsed`; nenhuma `sidebar__section-sigla` nem `sidebar__item-badge-dot`; a marca traz
`Marca::nome()` sem subtítulo; e a faixa da sidebar traz 3 `sidebar__visao-icone` — nenhum no
seletor do header, que é o mesmo componente.

## Refatoração 2026-08-04 — navegação transversal + Fiscal/Direito

### Objetivo

A seção `CONSULTAS` voltou a crescer por mistura de domínios: consulta avulsa, monitoramento
cadastral, Score Fiscal, um wrapper `Processos` com cinco destinos e cálculos jurídicos conviviam
no mesmo nível. Isso tornava “Monitoramento” ambíguo — podia significar consulta recorrente de
CNPJ ou acompanhamento de movimentações processuais — e fazia a sidebar parecer desenhada só
para um perfil por vez.

### Arquitetura decidida

```text
PAINEL       Dashboard · Meus Arquivos · Status
CONSULTAS    Consulta avulsa · Monitoramento de CNPJ
DIREITO      Monitoramento processual · Acervo · Vigilância de partes · Prazos · Cálculos judiciais
FISCAL       Notas · Importação · Clearance · Inteligência Fiscal
CADASTROS    Empresa · Clientes · Participantes
API          APIs (última seção, sozinha)
```

- `CONSULTAS` é transversal às três visões. A consulta avulsa já aceita CPF/PJ conforme a fonte.
- 🔴 **Desde 2026-09-30 o item `Monitoramento` NÃO está mais na sidebar** (virada da consulta pelo
  alvo): o painel é alcançado pelo atalho do topo da consulta, pelo Ctrl+K e pelo "Monitorar esta
  seleção"; `/app/monitoramento*` acende o item `Consulta`, que passou a apontar para
  `ConsultaPorAlvo::entrada()`. O histórico abaixo fica como registro.
- **`Monitoramento` aponta para `/app/monitoramento`, que desde a F1 (2026-08-17) é o PAINEL.** O
  endereço no menu não muda desde a virada da manhã; quem mudou foi o dono dele. A vitrine de
  contratação que ocupou o endereço por algumas horas desceu para `/contratar` e **saiu do menu e do
  Ctrl+K**: contratar recorrência vira um toggle na etapa 3 de `/app/consultas` (F2), e anunciar uma
  porta que está sendo fechada é dívida de navegação. O item segue acendendo em `/historico` e
  `/contratar` — `setActiveLink` casa por prefixo e o mais longo vence. O `PaletteRegistry` voltou a
  ter **uma** entrada, com as keywords das duas (monitorar, assinar, pausar, cancelar, freio).
- O monitoramento recorrente continua rotulado **“de CNPJ”**. O backend possui peças genéricas,
  mas a experiência executável ainda formata, limita, precifica e comunica CNPJ; PF não deve ser
  prometida pela navegação antes de essa vertical ficar completa.
- `DIREITO` é seção irmã de `FISCAL`. O wrapper genérico `Processos` deixa de existir. Monitoramento,
  acervo e prazos ficam diretos; Vigilância, Cálculos e Tribunais dividem o grupo compacto
  `Ferramentas jurídicas`, reduzindo a seção aberta de seis para quatro linhas visíveis.
- **`Vigilância de partes` saiu de `Ferramentas jurídicas` e virou item de 1º nível (2026-09-01).**
  Pedido do usuário. Era o único item do menu que **vende assinatura mensal** e estava atrás de dois
  cliques, dentro de um `<details>` fechado por padrão, sob um rótulo que a chama de "ferramenta".
  DIREITO passou de 3 para 4 itens rasos.
- **Ela desceu para DEPOIS de `Acervo de processos` (2026-09-16), também a pedido do usuário.**
  Entre 2026-09-01 e essa data ficava colada ao `Monitoramento processual`, pelo argumento de que
  os dois se leem em par — um acompanha processo que o usuário já conhece, o outro descobre o que
  ele não conhece. O argumento continua verdadeiro e deixou de decidir a ordem: a seção segue o
  percurso de trabalho, e monitorar + abrir o acervo é diário, enquanto a vigilância é a assinatura
  que se liga uma vez e roda sozinha. O que a enterrava era o `<details>`, extinto em 2026-09-01 —
  não a posição na lista; ela segue rasa, visível e no mesmo `href` (`/app/vigilancia`).
  ⚠️ O `hint` da seção (lido no rail fechado e na seção colapsada) acompanha a ordem:
  `Processos · Acervo · Vigilância · Prazos`. O `PaletteRegistry` já listava acervo antes de
  vigilância — nada a mudar ali.
- **`Ferramentas jurídicas` deixou de existir (2026-09-01).** `Cálculos judiciais` subiu para o 1º
  nível e `Tribunais atendidos` deixou de ser tela: virou modal em `/app/processos` (via
  `_modais.blade.php`, que o painel e o acervo já incluem) e em `/app/vigilancia`. Com um item só,
  o `<details>` seria um clique cobrado para nada. **DIREITO tem 5 itens rasos e nenhum submenu.**
  ⚠️ Os dois modais usam o MESMO componente (`<x-modal-cobertura>`) e listas DIFERENTES:
  `coberturaDetalhada()` no monitoramento (onde o endereço é o número do processo, então entra
  tribunal que não aceita busca por documento — a unificada da JT) e `coberturaPorDocumento()` na
  vigilância. Trocar as duas venderia assinatura mensal para um acervo onde a varredura nunca
  encontraria nada. Por isso o componente **não tem default para `tribunais`**.
  ⚠️ A rota saiu do `:open` do grupo junto com o item: mantida ali, `Ferramentas jurídicas` abriria
  sozinho numa tela que não mora mais dentro dele. Travado em `SidebarTest`
  (`DIREITO elimina o wrapper Processos…`), que conta os `data-sidebar-link` da seção.
- `Score Fiscal` sai de `CONSULTAS` e entra em `Inteligência Fiscal`.
- A visão é subtrativa nas duas direções: `DIREITO` e `FISCAL` são sempre `<details>`; advogado
  nasce com `DIREITO` aberto, contador com `FISCAL`, imobiliária com os dois recolhidos.
  Rota interna autoabre sua seção, sem esconder ou bloquear nenhum destino.
- **A troca de visão é uma faixa segmentada fixa entre a logo e o nav** (`x-sidebar.visao`),
  não um item do menu do usuário. Ver "Seletor de visão" abaixo.
- O subtítulo da marca deixa de ser `Painel Fiscal` e vira `Gestão integrada`, porque a moldura da
  aplicação atende mais de uma vertical.

### Progresso

- [x] Mapear destinos, rotas e limitações atuais do monitoramento recorrente.
- [x] Definir a taxonomia transversal + Fiscal/Direito.
- [x] Implementar seções, rótulos, ordem e estados por visão/rota.
- [x] Atualizar testes estruturais da sidebar (28 testes / 230 assertions).
- [x] Validar render, scroll e drawer nas três visões em 1440×800 e 390×844.

## Refatoração de 2026-07-28 (histórico)

> O conteúdo abaixo registra a arquitetura anterior e as medições que motivaram a primeira
> redução da sidebar. Para a estrutura vigente, prevalece a decisão de 2026-08-04 acima.

### Contexto

A sidebar cresceu por acreção (cada produto novo virou uma seção) e passou a não caber na
tela. Medição em chromium headless, viewport 1440×800, usuário real na visão advogado:

```
nav scrollHeight = 1037px   clientHeight = 533px   → 504px escondido (49%)
SEC PAINEL        top=73
SEC DOCUMENTOS    top=227
SEC INTELIGÊNCIA  top=406
SEC CONTENCIOSO   top=657   ← corte visível em ~606
SEC CONSULTAS     top=790
SEC CADASTROS     top=923
```

Brand + rodapé consomem **267px fixos**, então `clientHeight = viewport − 267`. Num 1366×768
real (com barra do browser, ~650 úteis) sobram 383px = **8 linhas**. Na visão contador a conta
é quase igual (~942px de nav, CONSULTAS em ~657): **as duas visões escondiam CONSULTAS**, que é
o produto do pivô (à la carte, 62 fontes, PF+PJ).

Três causas:

1. **Ordem por domínio, não por frequência.** CONSULTAS em 4º de 5; Importação EFD (fluxo
   mensal) no topo; BI/Cruzamentos/Catálogo (exploratórios) gastando 5 linhas de área nobre.
2. **Cabeçalho + gap de seção custavam 248px (24% do menu)** — 5 seções × (24px de título +
   32px de `mt-4 pt-4`).
3. **CONTENCIOSO × CONSULTAS era duplicação de rótulo, não de destino.** Os dois itens
   "Consulta" apontavam pro MESMO `/app/consultas` (com ícones diferentes), tanto que a
   blade tinha `@if(! veContencioso())` só pra não duplicar. O painel serve os dois verticais na
   mesma tela — `config('advocacia.grupos')` tem `fiscal` (10 fontes) ao lado de
   `judicial`/`processual`/`passivo`.

## Decisão: a visão vira SUBTRATIVA

O toggle contador/advogado (`User::visaoNavegacao()`, `POST /app/visao`) era **aditivo** — o
próprio comentário admitia "advogado é SUPERCONJUNTO do contador, não esconde nada". Custo:
método no model + rota + form no rodapé + branch na blade. Benefício: 1 linha de menu.

Invertido: **advogado não usa 8 das 18 linhas** (EFD, XML, Histórico de importação, Clearance
×3, BI, Catálogo de Itens, Resumo Fiscal) e contador não usa Cálculo Judicial. O valor está em
subtrair.

Forma escolhida — **a seção FISCAL inteira vira `<details>` fechado na visão advogado**, em vez
de existirem duas árvores de markup:

- O blade lista os itens **uma vez só**. A visão controla apenas `collapsible` + `open` da
  seção. Zero duplicação, zero divergência entre as visões ao adicionar item novo.
- Nada some: um clique no título da seção abre; o Ctrl+K (`PaletteRegistry`) é agnóstico de
  visão; as rotas nunca foram gate de compra e continuam acessíveis por URL.
- Se o usuário navega pra uma rota fiscal (palette, link externo, deep link), a seção
  **auto-abre** — ver "Auto-open/auto-close" abaixo.

## Estrutura entregue em 2026-07-28 (substituída em 2026-08-04)

```
┌ FISCALDOCK · Painel Fiscal                       [🔔 27]   ← ação fixa do topo
├ PAINEL      Dashboard · Meus Arquivos · Status dos serviços          3
├ CONSULTAS   Consulta · Monitoramento · Score Fiscal · Cálculo Jud.   4
├ FISCAL ▾    Notas Fiscais ▸ · Importação ▸ · Clearance NF-e ▸ ·
│             BI Fiscal ▸                                             4   (colapsada no advogado)
└ CADASTROS   Empresa · Clientes · Participantes                       3
```

- `DOCUMENTOS` + `INTELIGÊNCIA` fundem em **FISCAL** (−1 título −1 gap = −56px).
- `BI Fiscal`, `Catálogo de Itens`, `Cruzamentos` e `Resumo Fiscal` viram um grupo
  `BI Fiscal ▸` (4 linhas → 1).
- `CONTENCIOSO` deixa de existir; `Cálculo Judicial` entra em CONSULTAS.
- CONSULTAS sobe pro 2º lugar — primeira tela em qualquer viewport.
- **Alertas sai da lista e vira ação fixa ao lado da logo** (`x-sidebar.layout`). É a única
  entrada do menu que carrega estado (o contador de ativos vindo do `SidebarComposer`), então
  sumir com o scroll do nav era o pior lugar possível pra ela. Devolve 1 linha ao nav.
- `Meus Arquivos` sobe pro PAINEL, acima de `Status dos serviços`.

### Descoberta da seção colapsada (usuário leigo)

Título de seção é 10px, cinza, maiúsculo — tem cara de rótulo morto, e ninguém adivinha que
clica. **Fechada**, a seção FISCAL vira uma linha com a mesma cara clicável dos grupos que o
usuário já usa (fundo `gray-50`, borda, hover, chevron de 16px) e mostra um `hint` com o que
tem atrás: `Notas · EFD/XML · Clearance · BI`. **Aberta**, o hint some e ela volta a ser só um
cabeçalho — não custa altura no estado expandido. Prop `hint` do `x-sidebar.section`.

### Densidade

`resources/css/app.css`: linha `py-2` → `py-1.5` (38px → 34px), gap de seção `mt-4 pt-4` →
`mt-3 pt-3` (32px → 24px) e padding do nav `py-4` → `py-3`. Alvo de toque de 34px segue acima
do mínimo de 24px do WCAG 2.2 AA. Exige `npm run build`.

### Resultado medido (chromium headless, 1440×800)

| | antes | depois |
|---|---|---|
| nav advogado | 1037px (504 escondidos) | **560px** (27 de padding; menu inteiro visível) |
| nav contador | ~942px | **687px** (só Clientes/Participantes pedem scroll) |
| topo de CONSULTAS | y=790 (fora da tela) | **y=211** |

## Bugs de navegação corrigidos junto

Todos pioram com mais grupos, por isso entraram no mesmo passo:

1. **Grupo auto-aberto nunca fechava** (`layout.js` `setActiveLink`): só abria o grupo do item
   ativo, nunca fechava os outros — os grupos acumulavam abertos durante a sessão e o menu
   voltava a crescer. Correção: quem abre por rota carrega `data-auto-open` (o blade marca no
   load, o JS marca na navegação SPA) e é fechado quando deixa de conter o item ativo. Clicar
   no `<summary>` remove o atributo — a partir daí o grupo é do usuário e o JS não mexe.
2. **Sem `scrollIntoView` do item ativo.** Chegando por Ctrl+K num destino da metade de baixo,
   o destaque ficava fora da área visível. Correção: `garantirItemVisivel()` ajusta
   `scrollTop` do `.sidebar__nav` diretamente (não usa `Element.scrollIntoView`, que rolaria
   também os ancestrais/página).
3. **`PaletteRegistry` desatualizado** — faltavam Cálculo Judicial, Histórico de consultas,
   Equipe e acessos e os admin novos (planos, kits, preços por fonte, quarentena de certidões).
   O palette é a saída de emergência do menu curto; tem que ser completo.

### Auto-open/auto-close

`setActiveLink` abre **todos** os `<details>` ancestrais do item ativo (seção + grupo, em
qualquer profundidade) via `abrirAncestrais()`. Isso é o que mantém a seção FISCAL utilizável
na visão advogado.

## Seletor de visão (2026-08-08)

O seletor morava dentro do `<details>` do menu do usuário, no rodapé: trocar de visão custava
**lembrar que existia + expandir + clicar**, para a preferência que reorganiza o menu inteiro.
Mesma lógica que tirou Alertas da lista — o que carrega **estado** fica à vista e fora do scroll
do nav.

Forma: **faixa segmentada fixa entre o brand e o `.sidebar__nav-wrap`**, 3 chips de largura igual
(`x-sidebar.visao`, renderizado por `x-sidebar.layout` via prop `visao`).

- **Não é uma cópia do sino.** Alertas é 1 destino; visão são 3 estados exclusivos. Ícone com
  popover devolveria o clique de expandir que era justamente o problema — os 3 valores ficam
  visíveis de uma vez e a troca é 1 clique.
- **Custo:** ~40px fixos de altura. Aceito: o controle é de identidade do produto e a alternativa
  era mantê-lo invisível.
- **Rótulo curto** (`User::VISOES_LABEL_CURTA`, hoje só `imobiliaria → Imóvel`): 256px ÷ 3 dá
  ~64px de texto por chip e "Imobiliária" estoura. O blade lê
  `VISOES_LABEL_CURTA[$v] ?? VISOES_LABEL[$v]`, então visão nova aparece sem tocar no mapa.
- **`FISCAL` passou a ser `<details>` nas três visões.** Antes virava `<div>` fixo na visão
  contador, o que obrigaria o JS a trocar o **tipo** do elemento a cada clique. Agora a visão
  mexe só no `open` — que é o que ela sempre significou. Efeito colateral bem-vindo: o contador
  também pode recolher FISCAL.
- **Troca sem reload.** O `<form>` é real (sem JS ele posta e recarrega, comportamento antigo);
  `layout.js` intercepta o submit, posta via `fetch` e chama `aplicarVisao()`. Preferência de
  empacotamento não pode custar a tela aberta (filtros, scroll, resultado de consulta).
- **`secoes` vem do servidor.** Fonte única: `User::secoesAbertasPara($visao)` →
  `{fiscal: bool, direito: bool}` = quais seções ficam abertas. É o único lugar que nega
  `VISOES_SEM_FISCAL`/`VISOES_SEM_DIREITO`; consumido pelos `*Colapsado()`, pela resposta de
  `DashboardController::salvarVisao` e pelo `data-secoes` dos chips. O JS não guarda cópia da
  regra — cópia divergiria na primeira visão acrescentada.
- **A troca pinta no CLIQUE, não na resposta (2026-08-11).** Antes o chip ativo e as seções só
  mudavam quando o `fetch` voltava: cada clique custava boot do Laravel + `$user->save()` + rede,
  e a faixa parecia travada ("demora pra carregar, não tá fluido", reportado em prod). Agora
  `aplicarVisao()` roda otimista lendo `data-secoes` do próprio chip (estampado pelo blade a
  partir de `secoesAbertasPara`), e a resposta só **reconcilia** se discordar do que já foi
  pintado — ou se o chip vier de um blade antigo sem o atributo. Reaplicar sempre fecharia uma
  seção que o usuário abriu à mão durante o voo.
- **O submitter tem 3 fontes** (`e.submitter` → `button:focus` → último clique registrado).
  Safari não foca `<button>` no clique e `submitter` só existe a partir do 15.4; sem o registro
  de clique o handler desistia e caía no POST nativo — a troca virava reload de página inteira,
  exatamente o que a interceptação existe pra evitar.
- **A visão pedida é aplicada LITERALMENTE — inclusive na seção onde o usuário está.**
  Até 2026-08-11 valia o contrário ("a rota vence a visão": a seção com o item ativo não fechava,
  ganhava `data-auto-open` e sumia ao sair dali). A intenção era não esconder de onde a pessoa veio;
  o efeito foi o oposto, porque **quem troca de visão está quase sempre NA tela do produto que está
  deixando**: trocar para Imobiliária estando em `/app/processos` não fechava DIREITO, e a troca
  parecia não funcionar (reportado em prod). Ação explícita sobre o menu ganha de heurística — o
  cabeçalho da página já diz onde o usuário está, a seção fechada mostra o `hint` do que tem dentro,
  e um clique reabre. A proteção continua viva onde nasceu: `fecharDetailsAutoAbertos()`, no
  fechamento **automático** por navegação SPA.
- **Falha de rede/419/sessão expirada** cai no `form.submit()` nativo (reload). Falhar em silêncio
  deixaria o chip mentindo sobre o estado salvo.
- **Um controle só.** O bloco "Visão" do menu do usuário foi removido; dois controles pro mesmo
  estado voltam a divergir.
- Bônus achado no render: o `hint` da seção aparecia **também com a seção aberta** (o CSS nunca
  implementou o que o componente documentava). Agora `details[open]` esconde o hint.

## Testes históricos (substituídos pela verificação acima)

`tests/Feature/SidebarTest.php` — 32 verdes / 281 assertions. Casos novos:
- Faixa de visão fica entre o brand e o nav, com as 3 opções fora de qualquer `<details>`, 1 só
  `aria-pressed="true"`, rótulo curto `Imóvel` e `<form method="POST">` com `_token` (fallback
  sem JS).
- O bloco "Visão" **não existe mais** no menu do usuário.
- `POST /app/visao` por AJAX devolve `secoes` coerente com a visão nas 3 opções.
- Cada chip carrega `data-secoes` igual ao `User::secoesAbertasPara` da sua visão, e o POST
  confirma o mesmo valor — se o atributo cair do blade, a troca volta a esperar o roundtrip em
  silêncio, e se os dois divergirem a seção errada pisca antes de corrigir.
- CONTENCIOSO não existe mais e `/app/consultas` aparece uma única vez no `<aside>`.
- `Cálculo Judicial` vive em CONSULTAS nas duas visões.
- Ordem PAINEL → CONSULTAS → FISCAL → CADASTROS; `DOCUMENTOS`/`INTELIGÊNCIA` sumiram.
- Visão advogado renderiza FISCAL como `<details>` sem `open`; contador renderiza com `open` e
  sem `data-auto-open` (quem abriu foi a visão, não a rota).
- FISCAL fechada traz `sidebar__section-hint` + `title="Abrir FISCAL"`.
- FISCAL abre sozinha (com `data-auto-open`) quando o advogado está em rota fiscal.
- Alertas vive no brand e NÃO no nav; contador só aparece com alerta ativo.
- `Meus Arquivos` entre PAINEL e `Status dos serviços`.
- `BI Fiscal` como grupo com os 4 destinos como `data-sidebar-group-item`.
- `group-item` com `lock` mostra cadeado e engole o pill.

Os helpers `sidebarHtml()`/`sidebarDe()` recortam só o `<aside>`: o HTML da página repete os
mesmos destinos nos atalhos do dashboard e no JSON do command palette, então contar ocorrência
no documento inteiro não prova nada sobre o menu.

Validação manual: chromium headless mede `nav.scrollHeight` nas duas visões (números na tabela
acima).

## Decisões já tomadas

- **2026-07-28 — visão subtrativa, não aditiva.** Ver acima.
- **2026-07-28 — sem `localStorage` pro estado da seção.** O padrão `sidebar:collapsed` foi
  removido antes (há teste cravando a ausência); a preferência durável já é o `visao` em
  `dashboard_prefs`. Abrir FISCAL na visão advogado é por sessão/navegação, não persistente.
  **Continua valendo para SEÇÃO.** O `localStorage['fiscaldock.sidebar.modo']` de 2026-08-15 era
  outro eixo (rail × fixa como preferência de **viewport**), mas **morreu em 2026-08-16** junto
  com o botão de fixar: não existe mais escolha a persistir.
- **2026-07-28 — nada de gate duro.** Colapsar ≠ esconder: rota, palette e URL seguem abertos.

## Decisões em aberto

- ~~O sino de Alertas vive no brand, que no mobile fica DENTRO do drawer~~ ✅ **RESOLVIDO em
  2026-08-17**: o sino saiu da sidebar e virou ação da topbar, que no mobile é exatamente a
  `mobile-auth-topbar` que esta entrada pedia. [`topbar.md`](topbar.md)
- Contador ainda rola ~154px (Clientes + Participantes). Colapsar CADASTROS zeraria, mas
  `Clientes` é alta frequência — não vale.

## Log de progresso

- 2026-10-05 — Mensagens adicionadas a Organização e à paleta, com gate de `tarefas`.

- 2026-09-30 — chip com engrenagem, visibilidade por vertical, participantes pela ficha do cliente e submenus laterais; altura medida nas três visões, rail 64/256 e invariantes de navegação verificados.

- 2026-09-30 — `Monitoramento` (CONSULTAS) saiu do menu; `Consulta` leva ao fluxo por alvo quando a flag está ligada e acende em `/app/consultas` e `/app/monitoramento*`. No topo da consulta pelo alvo, no celular, Saldo · Histórico · Monitoramento cabem na linha da trilha (selo + ícones de 40 px).

- 2026-09-22 — Morfologia do rail: itens e grupos mantêm ícones ancorados em x=22px durante toda a expansão/retração. A seleção usa uma única superfície arredondada que acompanha a largura, substituindo a troca discreta entre faixa e sombra do ícone. Supera o tratamento de geometria de 2026-09-21. Removido seletor pendurado que sobrescrevia o fade do título de seção; movimento reduzido cobre também marca, seções e rodapé.


- 2026-09-09 — **`Histórico` deixou de ser linha e virou ATALHO no fim da linha da `Consulta`.**
  Pedido do usuário, dois dias depois de ele virar item. As duas telas são metades do mesmo
  produto (fazer a consulta · reler o que já foi consultado) e uma linha inteira de menu para a
  segunda é cara: são 34 itens, e cada linha vira rolagem para todas as outras. CONSULTAS voltou
  a 4 itens rasos.
  **Como é feito:** `<x-sidebar.item>` ganhou o slot `atalho`. Quando ele existe, a linha nasce
  dentro de `.sidebar__item-linha` (relative) e o atalho fica **fora** do `<a>` do item — link
  dentro de link é HTML inválido, e o clique cairia no destino de fora. O botão é `absolute` na
  ponta direita da LINHA, não da faixa: a faixa de ativo cresce por margem negativa até as bordas
  do painel e passa por baixo dele, então o botão não anda de lugar entre repouso e selecionado
  (medido no headless: mesma coordenada nos dois estados).
  **Quem acende o quê:** o ITEM leva `data-active-paths="/app/consulta"` e a linha acende em
  qualquer tela do produto — painel, histórico e detalhe do lote. Não casa com `/app/consultas`
  por acidente, porque `matchesSidebarPath` exige igualdade ou prefixo COM barra. Qual das duas
  metades está aberta é o atalho que diz: `[data-sidebar-atalho]` ganha
  `sidebar__item-atalho--ativo` (chip preenchido) no mesmo passo do `setActiveLink`, por
  `data-active-paths="/app/consulta/historico,/app/consulta/lote"`. Sem esse segundo marcador,
  `/app/consultas` e `/app/consulta/historico` pintariam idêntico.
  🔴 `data-no-active` no atalho é obrigatório: sem ele o `setActiveLink` o trata como link
  genérico de conteúdo e escreve `text-gray-600` por cima da cor dele — a mesma razão pela qual
  todo link da topbar leva o atributo.
  ⚠️ **O atalho não existe no rail fechado.** `right: 5px` dentro de 64px o põe em cima do ícone
  do item, e 40px úteis não comportam dois alvos: ele some por opacidade (`--sb-texto`, como o
  rótulo — `display` agendado pipoca no meio da animação) e leva `pointer-events: none` enquanto
  invisível, para não roubar o clique da linha. Quem precisa do histórico com o menu retraído tem
  o Ctrl+K, o link do cabeçalho de `/app/consultas` e o próprio painel. É o preço da troca, e é
  também por isso que o botão leva `title` + `aria-label`: ícone de 15px sem rótulo não se explica
  sozinho. Em toque ele cresce para 34px.
  Mexe em `app.css` → **exige `npm run build`**, e em `layout.js` (cache-bust por `filemtime`).

- 2026-09-07 — **`Histórico` virou item de CONSULTAS.** Pedido do usuário. Até aqui o histórico de
  consultas só existia em dois lugares: o cabeçalho de `/app/consultas` e o Ctrl+K. De qualquer
  outra tela, abrir um lote antigo custava uma parada no painel de consulta — e o painel é a tela
  de *fazer* consulta, não a de *reler*. A decisão de 2026-07-22 ("histórico e saldo moram no
  cabeçalho da tela") fica revogada só para o histórico; o link do cabeçalho permanece, porque ali
  ele é atalho de contexto, não navegação.
  ⚠️ O `href` é `/app/consulta/historico`, no **singular**. `/app/consultas/historico` existe como
  redirect legado e é justamente o que não pode entrar aqui: `matchesSidebarPath` casa por prefixo,
  então ele acenderia o item `Consulta` (`/app/consultas`) junto com este.
  O item leva `data-active-paths="/app/consulta/lote"` — `/app/consulta/lote/{id}` era a única tela
  de consulta que não acendia item nenhum, porque `/app/consultas` não é prefixo dela.
  CONSULTAS passou de 4 para 5 itens rasos. Só blade — não exige `npm run build`.
  ⚠️ **Superado em 2026-09-09** (entrada acima): o destino é o mesmo, mas a peça deixou de ser uma
  linha e virou atalho no fim da linha da `Consulta`. O que continua valendo daqui é o endereço
  canônico no singular e o motivo de o histórico estar na sidebar.

- 2026-09-05 — **O card do usuário (nome · plano · saldo) entra junto com o chip.** Ele lia
  opacidade em `--sb-trans`, então o nome aparecia durante a expansão, recortado pela borda do
  rail. Nome, plano/saldo, avatar e chevron passaram para `--sb-atraso-conteudo` (o vão foi
  renomeado de `--sb-atraso-chip`, porque agora rege os dois): somem em 80ms, voltam com o painel
  parado. Técnica da marca (`width: 0` + `nowrap`), então o rodapé continua medindo 143px nos dois
  estados. O chevron precisou perder `transition-transform duration-200` do markup — utility
  apagando a coreografia de novo, mesma armadilha do `.motion-pressiona`; o giro foi para o CSS.

- 2026-09-05 — **O chip de visão parou de trocar de conteúdo no meio da expansão.** A causa não
  era tempo: `motion.js::ligarPressao()` carimbava `.motion-pressiona` em todo `<button>`, e a
  shorthand `transition: transform …` dessa classe — que mora em `@layer utilities`, camada que
  vence `components` — zerava `transition-property` do chip e matava os atrasos de `font-size` e
  `order`. O rótulo aparecia no instante do hover, recortado dentro de um chip de 18px.
  `ligarPressao` deixou de entrar na `.sidebar`. Com a cascata de pé, o conteúdo do chip ganhou
  vãos próprios: `--sb-atraso-conteudo` (rótulo entra em 310ms, 60ms depois de a largura parar) e
  `--sb-atraso-icone` (ícone sai em 60ms abrindo, volta em 340ms fechando — com o painel parado
  nos dois casos). O chip atravessa o movimento vazio: segurar o ícone punha os três em cena no
  meio da expansão, porque os inativos estão esmagados a 0px pelo flex e vão aparecendo conforme
  o chip cresce. Medido com hover real (CDP) na página renderizada, não em repro. Só CSS/JS —
  exige `npm run build`.

- 2026-09-05 — **O rótulo dos chips de visão só entra com a sidebar já aberta.** `font-size: 0` no
  rail fechado valia só para o chip ATIVO; os dois inativos mantinham texto de 14px e apareciam
  recortados pelo `overflow: hidden` ("Contad", "Imó") a partir de 145ms, com o painel ainda
  crescendo — meia palavra antes de haver largura para a palavra inteira. A regra passou a valer
  para os três (`.sidebar__visao-btn`, sem o `--ativa`), então os rótulos voltam de uma vez em
  `--sb-atraso-forma` (250ms = fim exato da largura do painel). Nada muda no fechamento: a
  opacidade dos inativos zera em 210ms, antes do `font-size` cair. Só CSS — exige `npm run build`.

- 2026-09-05 — **Patrimônio não mostra mais `Breve` para quem já acessa o acervo real.** O pill
  passou a ler `BuscaBens::acervoLiberado()`: admin na janela fechada e qualquer usuário quando a
  janela pública estiver aberta veem apenas `Patrimônio`; quem ainda cai na vitrine continua vendo
  `Breve`. Menu e destino deixam de se contradizer durante uso e demonstração.

- 2026-08-31 — **Advogado passou a vir antes de Contador no seletor de visão.** A ordem canônica
  de `User::VISOES`/`VISOES_LABEL` agora é Advogado · Contador · Imóvel. O cadastro acompanha a
  mesma prioridade; escolher uma profissão já grava `dashboard_prefs.visao` com a visão
  correspondente, portanto a primeira entrada continua abrindo DIREITO para advogado e FISCAL
  para contador. A mudança é de sequência e empacotamento, não de permissão.

- 2026-08-25 — **`APIs` saiu de CONSULTAS e virou a ÚLTIMA seção da sidebar, sozinha.** O item era o
  5º de CONSULTAS, entre produtos de uso diário (consulta avulsa, monitoramento, investigação,
  patrimônio) — e é a única entrada que não serve para navegar: quem integra por token não abre a
  tela, e quem abre a tela não integra. Agora é `<x-sidebar.section title="API">` depois de
  CADASTROS, com o gate inalterado (`consultas`, porque o escopo emissível DERIVA do catálogo de
  fontes — `App\Support\Api\EscoposApi`). A divisória é a regra que já existia,
  `.sidebar__section + .sidebar__section` (borda + `mt-3 pt-3`): seção nova = separador próprio, sem
  CSS novo e sem `npm run build`. O selo `Breve` continua, pelo mesmo motivo do Patrimônio — não há
  endpoint de consulta publicado, e a sidebar anuncia o estado do PRODUTO, não o privilégio de quem
  olha. Ordem renderizada conferida em `/app/dashboard`: PAINEL · CONSULTAS · DIREITO · FISCAL ·
  CADASTROS · API.

- 2026-08-18 — **o menu do usuário virou popover: abrir o perfil não mexe mais no menu de
  navegação.** O `<details>` do rodapé era fluxo: cada abertura crescia o `.sidebar__user`
  (`flex-shrink-0`) e roubava a altura do `.sidebar__nav-wrap` (`flex-1`), então a lista INTEIRA de
  telas subia junto com o menu — e voltava ao fechar. Agora `.sidebar__user-menu` é `absolute`
  ancorado no `.sidebar__user-panel` (`relative`), `bottom: calc(100% - 0.5rem)`, `z-30` (as faixas
  de esmaecimento do nav são `z-10`), fundo `--sb-cor-superficie-2` opaco + borda + sombra. Medido
  com o menu aberto: altura do `.sidebar__nav` **674,7px antes e depois**. Junto saiu o
  auto-abrir do `layout.js` (dois pontos: `setActiveLink` e o marcador de rota do menu do
  usuário) — como popover, abrir por causa da rota deixaria o cartão cobrindo o rodapé do nav em
  toda tela de conta. Quem sinaliza "você está aqui" é o `sidebar__user-trigger--active`.

- 2026-08-18 — **Busca de bens ganhou selo `BREVE` na sidebar de todo mundo, admin incluído.** O item CONTINUA no
  menu (esconder um produto que existe e vai abrir é mentir por omissão) e o selo anuncia o estado
  do PRODUTO, não o privilégio de quem olha — some quando a tela abrir para a base, não quando um
  admin passa por ela. Quem entra é que muda: admin vê o dossiê real, o resto recebe a vitrine
  `autenticado.bens.em-breve`. Gate único em `App\Support\BuscaBens::liberada()`
  (`config('busca_bens.publica')` ou `is_admin`), lido pelo controller e pela sidebar — e lendo o
  **ator**, não `auth()->user()`, que em rota de conta é o DONO (`Auth::setUser($owner)` do
  `ResolveAccountContext`). O selo é
  `pill-tom="breve"` (cinza) no `x-sidebar.item`, e a palavra é `Breve`, não `Em breve`: nos 256px
  do painel a frase inteira quebrava `Busca de bens` em duas linhas — mesma razão do selo da
  topbar.

- 2026-08-18 — **`Assinatura e saldo` entra no menu do usuário e o avatar sai do rail.** O rodapé
  volta a ter o assunto financeiro (gateado por `isOwner()`, com `data-active-paths` para as três
  abas do `AbasConta`); o chip da topbar segue como caminho rápido, e nenhum dos dois guarda
  estado — por isso não repete o erro da troca de visão. No rail fechado o avatar do rodapé passa a
  ter **largura 0** (padrão "quem existe em um estado só não usa `display`"): ele era o único
  conteúdo visível do `<summary>` de 64px e repetia, a meio palmo, o avatar que a topbar já mostra.
  A ALTURA do trigger fica de pé (`.sidebar__user` é `flex-shrink-0` e o nav é `flex-1`: rodapé
  mais baixo devolveria altura ao nav e a lista inteira desceria ao retrair) e o `<summary>` ganha
  `pointer-events: none` enquanto fechado, senão sobra um retângulo de hover vazio acima do `Sair`.
  Medido no headless com o bloco do rail desembrulhado da media query: painel `64 → 256`, avatar
  `0 → 24px`, `triggerH` e topo do rodapé **idênticos** nos dois estados.

- 2026-08-18 — **a faixa da página ativa corre de BORDA A BORDA do painel**, no rail e expandida,
  e o **avatar do rodapé virou as iniciais do ator**. A pílula selecionada parava 12px antes de
  cada borda (o `px-3` do `.sidebar__nav`) e o respiro virava canaleta navy dos dois lados dela —
  lia como cartão solto, não como "esta é a página aberta"; no rail de 64px os 12px da esquerda
  eram 30% dos 40px úteis e a faixa nascia torta. Agora o item ativo come as duas margens
  (`--sb-nav-px`, devolvidas como padding, então ícone e rótulo não andam) e perde o arredondamento;
  o item de dentro de grupo come também o recuo do `.sidebar__group-menu` (`--sb-item-recuo` =
  `ml-5 + 1px de borda + pl-4`), passando por cima da guia vertical — vale para o item raso, o
  `<summary>` do grupo e o item de grupo, não para o rodapé (ali a pílula é botão).
  ⚠️ **Duas armadilhas medidas no headless**, as duas fazendo a regra pintar menos do que dizia:
  (1) sem `width: auto` a caixa fica sobre-restrita (`w-full` na base) e o navegador **descarta a
  margem da direita** — a versão só-da-direita, escrita no mesmo dia, nunca chegou a encostar na
  borda (medido: faixa 0→230 num painel de 255); (2) o seletor precisa ser qualificado por
  `.sidebar__nav`, porque `.sidebar__group-menu-item` é declarado mais abaixo no `app.css` e, com a
  mesma especificidade, reaplicava `w-full` só no item de dentro do grupo.
  O boneco de linha cinza do usuário deu lugar a `x-avatar-usuario`
  (`App\Support\AvatarUsuario`), a MESMA peça do hero de `/app/perfil` e do avatar da topbar —
  iniciais do ATOR, nunca do dono da conta.

- 2026-08-18 — **`/app/conta` virou `/app/perfil`** (as 4 abas junto: `/app/perfil/equipe`,
  `/app/perfil/privacidade`, `/app/perfil/configuracoes`). A tela é do PERFIL do ator, não da
  conta/tenant, e a família de escrita (senha, troca de e-mail) já vivia em `/app/perfil/*` — eram
  dois prefixos para o mesmo assunto. `GET /app/conta*` responde 301 para a aba nova, e as
  pré-abas (`/app/equipe`, `/app/privacidade`, `/app/configuracoes`) passaram a apontar direto ao
  destino final, sem 301 encadeado. `ResolveAccountContext` já listava `app/perfil*` como rota
  pessoal — `app/conta*` fica na lista enquanto o 301 existir. Endereços atualizados em
  `AbasConta`, `PaletteRegistry` (Ctrl+K e, por tabela, a trilha da topbar), `spa.js`, rodapé do
  e-mail transacional e nos redirects de pós-ação (perfil salvo, senha alterada, verificação de
  e-mail).

- 2026-08-18 — **a barra de rolagem do menu sumiu, em qualquer largura**. O `.sidebar__nav`
  continua rolável (`overflow-y: auto`), só não desenha barra: `scrollbar-width: none` +
  `::-webkit-scrollbar { width: 0; display: none }`. A barra fina de 6px aparecia/sumia conforme a
  viewport e conforme a seção `<details>` abria, e no rail de 64px comia 6px dos ~40px úteis,
  deslocando a coluna de ícones a cada passada de mouse. Quem sinaliza "tem mais conteúdo" são as
  faixas de esmaecimento `.sidebar__nav-fade--top/--bottom`, já ligadas pelo scroll no
  `layout.js` — não é regressão de affordance. Não reintroduzir barra "só no desktop": era esse o
  caso que voltava em proporção intermediária.

- 2026-08-17 (noite) — **a sidebar deixa de ser branca**: paleta navy por tokens `--sb-cor-*`
  (seção acima), item ativo preenchido em `#3a63c8` no lugar da faixa `inset 3px`, chip de visão
  ativo invertido, cores do widget de trial migradas do partial para `.sidebar__trial*`. Rótulos e
  ícones calibrados para o claro pedido pelo Felipe (referência: menu escuro do direct.data).
  Conferido em headless (dashboard, `/app/notas/dashboard` e probe isolado dos estados ativo /
  hover / seção fechada).
- 2026-08-17 (noite) — **o sino de alertas saiu da sidebar** e virou ação da topbar nova
  ([`topbar.md`](topbar.md)), junto com o contador (`TopbarComposer`) e as regras de rail que o
  encolhiam para o canto da logo. `x-sidebar.layout` perde a prop `alertas`; `SidebarTest`
  atualizado; a pendência do sino no mobile fecha por consequência.
- 2026-08-17 (tarde) — F1 do monitoramento: `/app/monitoramento` passa a ser o PAINEL, a vitrine
  desce para `/contratar` e sai do menu e do Ctrl+K. O href da sidebar não muda; o
  `PaletteRegistry` volta a **uma** entrada, com as keywords das duas. `SidebarTest` atualizado.
- 2026-08-17 (manhã) — `Monitoramento` passa a linkar `/app/monitoramento` (catálogo) no lugar de
  `/painel`; `PaletteRegistry` ganha a entrada separada do painel. `SidebarTest` atualizado.
- 2026-08-16 — Header autenticado mobile limita o símbolo por classe e dimensões intrínsecas
  26×26, eliminando a pintura gigante do PNG; o wordmark OficialData passa a usar a mesma família
  monoespaçada dos preços dos kits de consultas. Cobertura adicionada em `SidebarTest`.
- 2026-08-16 — três relatos de tela do Felipe, e o saldo do dia é **negativo em CSS**. A contagem
  do item vira a mesma peça do contador de alertas (some `.sidebar__item-badge-dot`,
  `--sb-atraso-badge` e o bloco de rail inteiro do badge); a marca de seção no rail é removida de
  vez (sigla → ícone → nada) junto com o cartão da seção fechada; o botão de fixar sai e leva a
  leitura do `localStorage` junto, tornando o rail o único modo do desktop; "OficialData" para de
  ser cortado porque a saída do botão devolveu os 9px que faltavam. O rótulo "Monitoramento de
  CNPJ" encurta para "Monitoramento". Conferido em headless nos dois estados; 37 testes verdes.
- 2026-08-15 — passe de fluidez: 400ms em dois tempos viram 295/330ms com sobreposição e curvas
  assimétricas; `display` agendado (que pipoca na volta) sai de cena para largura+opacidade; a
  seção no rail ganha sigla (`PNL/CNS/DIR/FIS/CAD`) e perde o chevron solto quando está aberta.
  E o defeito que mais incomodava: **`:focus-within` prendia a sidebar aberta depois do primeiro
  clique no menu** — trocado por `.sidebar--teclado` (layout.js, só em `:focus-visible`).
  Achados só pela régua: ícone do "Sair" com largura 0, sigla esmagada a 3px e a faixa de visão
  engordando 14px na expandida (menu inteiro descia). `deltaMax = 0px` reconferido.
- 2026-08-17 — Perfil redesenhado: hero vira faixa de identidade + 3 fatos, grid de 12 com
  Segurança e Conta na lateral, `Marketing` e a `<dl>` duplicada saem, e os controles adotam
  `.auth-control` com ação em `#1e4679`.
- 2026-08-17 — acabamento das abas: Situação da privacidade vira faixa larga de 3 colunas com
  frase de apoio por estado, "Dados desta conta" sai da tela (segue no export), e Notificações
  passa a usar a largura toda em 2 colunas (decisões × canal/central/sempre enviados).
- 2026-08-17 — rodapé de 13 linhas vira 3 destinos: as 8 telas de Conta e Financeiro passam a
  ser abas de `/app/perfil` e `/app/saldo` (`AbasConta` + `x-abas-pagina`), Financeiro sai do menu
  (a porta é o chip da topbar) e as URIs antigas respondem 301 no GET. Dois achados antes da
  entrega: `Route::redirect` registra ANY e engoliria o `PATCH /app/perfil`, e o
  `ResolveAccountContext` decide "rota pessoal" por URI — sem `app/perfil*` o colaborador editaria
  o perfil do dono.
- 2026-08-15 — acabamento do rail: texto passa a esperar a largura terminar (nada de letra
  nascendo recortada durante a expansão) e a inicial C/A/I do chip de visão vira ícone
  (calculadora/balança/prédio). O ícone reabriu o desvio de 3px até o `padding-block: 0`.
- 2026-08-15 — sidebar retrátil: rail de 64px que expande no hover por cima do conteúdo, com
  botão de fixar (`localStorage`) e estado escrito antes da pintura. Dois defeitos achados no
  render antes da entrega: a `<aside>` lia a variável de largura do painel (a página inteira
  refluía ao expandir) e os rótulos invisíveis quebravam linha em 64px (340px de desvio
  vertical). Depois do fix, `deltaMax = 0px` em 40 elementos.
- 2026-08-08 — seletor de visão sai do `<details>` do rodapé e vira faixa segmentada fixa abaixo
  da logo, com troca sem reload (`secoes` vindo do servidor). FISCAL passa a ser `<details>` nas
  três visões; `hint` deixa de aparecer com a seção aberta. Teste stale de
  `ConsultaAvulsaFontesTest` (afirmava ausência de `sidebar__section--collapsible` na visão
  contador — falso desde 2026-07-28) reescrito pra checar o `open` da seção FISCAL.
- 2026-07-28 — medição inicial (1037px de nav, 504px escondidos) e decisão da visão subtrativa.
- 2026-07-28 — entrega: reordenação + fusão FISCAL + BI como grupo + densidade + Alertas no
  topo + `Meus Arquivos` no PAINEL + hint da seção colapsada. Nav 1037→560 (advogado) e
  →687 (contador). 3 bugs de navegação corrigidos (auto-close de `<details>`, scroll do item
  ativo, `PaletteRegistry`). `updateActiveLink()` era uma cópia divergente de `setActiveLink()`
  (sem `aria-current`, sem expansão de grupo) — virou delegação, −140 linhas.

## Decisões visuais consolidadas

> Vieram de 4 `.md` satélites em `design-system/` que ninguém indexava. Cada um tinha ~35 linhas,
> das quais só a decisão sobrevivia — o resto era log de tarefa e contagem de teste. **Os 4 foram
> conferidos contra o código em 2026-08-15 e continuam valendo**, apesar de anteriores à
> refatoração de 2026-07-28.

| Decisão | Onde vive | Conferido |
|---|---|---|
| ~~**Wordmark em navy `#1e4679`**~~ — **superada em 2026-08-17**: com o painel navy o wordmark é branco (`.sidebar .brand-lockup__name`). O `#1e4679` segue valendo fora da sidebar (`tone="brand"` do lockup) | `resources/css/app.css` | ✅ |
| **Rodapé do usuário mostra `Plano · Saldo`** — plano de `EntitlementService::planFor()`; trial exibe o rótulo `Trial`; `.sidebar__user-role` trunca para não estourar a largura | `sidebar.blade.php` | linha ~345 ✅ |
| **O bloco Admin da sidebar tem só um item, `Admin`.** Os atalhos `Usuários`, `Comercial` e `Planos` foram removidos de propósito, para cortar ruído da navegação global — as rotas e a navegação interna do console seguem intactas. O heading `Admin` virou um divisor em 2026-08-17: com 3 linhas no rodapé, um título para uma linha só era cerimônia | `sidebar.blade.php` | ✅ |
| ~~**Sidebar sempre expandida no desktop**~~ — **superada em 2026-08-15** pelo rail retrátil (seção no topo deste doc): o desktop nasce em 64px e expande no hover, com o estado escrito no `<html>` antes da pintura. O drawer mobile continua preservado | `sidebar.blade.php` · `public/js/layout.js` | ✅ |

⚠️ **Atualização 2026-09-30:** DIREITO/FISCAL não recolhem mais. A visão controla `hidden`; o rail inteiro continua retrátil.

- [x] 2026-10-06 — Atalho “Simular regime tributário” no grupo Calculadoras da home, filtrado pelos destinos autorizados da palette.
- Log: 2026-10-06 — Acesso direto ao simulador no dashboard; revisão visual claro/escuro desktop/mobile.

## Revisão do perfil — 12/10/2026

- [x] Dados pessoais priorizados, pendências junto dos campos, senha recolhível e metadados secundários.
- [x] Aviso global, botão Completar dados, foco na primeira pendência e atualização parcial/completa preservados.
- [x] Chromium em 1440/390/320 px, claro/escuro, com HTML atual do Laravel e usuários fictícios titular/leitor; SPA, máscaras, salvando, 422, falha de rede e sucesso parcial/completo.
- [x] 64 testes Pest de perfil, pendências, topbar, equipe e tema; 2 arquivos de testes frontend, Pint e build aprovados.

A revisão no navegador usa respostas de salvamento simuladas; persistência e isolamento do
colaborador de leitura são verificados no banco de testes pelo Pest. Capturas e roteiro em
`storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/perfil-revisao/`. Nenhuma conta real foi alterada para validar a interface.

- 2026-10-12 — Perfil reorganizado para edição pessoal, com estados de salvamento e revisão visual dos dois temas em desktop/celular; contrato de pendências e isolamento do ator preservados.
