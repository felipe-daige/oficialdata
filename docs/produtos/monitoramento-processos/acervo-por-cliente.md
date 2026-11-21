---
status: concluido
atualizado: 2026-10-27
owner: OficialData
tags: [produtos, monitoramento-processos, acervo-por-cliente]
---

# Acervo por cliente

## Linha clicável e atalhos canônicos Pasta/Cliente — 27/10/2026

- [x] **A linha inteira abre o processo** em toda tabela de processos (acervo, grupo por cliente, painel, busca). Clique em área livre segue o link da classe (o SPA navega); controles, texto selecionado e o próprio link fazem o de sempre; Ctrl/Cmd/Shift ou botão do meio abrem em nova aba; teclado segue no link. A coluna do checkbox ocupa a altura da linha e marca o checkbox em vez de abrir. Feito em JS (`processos.js`), não com link esticado por CSS, para não perder as dicas (`title`) dos textos cortados nem a seleção do número.
- [x] **Atalhos canônicos** em `_tabela-processos`, iguais em toda tela: **Pasta** em toda linha (inclusive quem já está numa pasta; o seletor marca "Já está aqui" pelas `pastas` carregadas em `listagemFiltrada`) e **Cliente** visível quando o processo não tem cliente (abre o mesmo vínculo de `data-vincular-parte`; substitui o "Vincular" que só aparecia no hover e sumia no celular). Tabela estreita (container ≤1100 px) deixa os dois só com ícone; empilhada (≤620 px) volta o nome.
- [x] Seletor vira componente `<x-processos.seletor-pasta>` (dados das pastas + CSS próprio + script, delegação no documento), incluído no acervo (todas as visões), no painel e na busca. Nas listas do acervo (Sem pasta, pasta aberta, Por processo) a seleção inclui monitorados e a barra oferece "Adicionar à pasta"; a faixa "Adicionar os N" continua só no Sem pasta.
- [x] Testes: `AdicionarAPastaTest` 9/9 (inclui atalhos canônicos em lista, pasta aberta e painel); `acervo-sem-pasta.test.mjs` 8/8 com lista Por processo, "Já está aqui", linha clicável e coluna do checkbox; `acervo-visoes` 8/8.

Log 27/10/2026 — Linha clicável abre o processo; Pasta e Cliente viram atalhos canônicos da tabela.

Log 27/10/2026 — Corrigida a dependência do seletor no CSS exclusivo do acervo; painel e busca incluem também o modal Cliente. X/Esc, sugestão e termos de vínculo corrigidos; 28 testes, regressão Sem pasta 8/8 e revisão Chromium nos dois temas em desktop/celular aprovados.

## Sem pasta: guardar na pasta em três caminhos — 27/10/2026

Desenho aprovado no canvas "Sem pasta — organizar processos" (ícone tracejado escolhido pelo Felipe).

- [x] Ícone do "Sem pasta" é a **pasta tracejada** em cinza (`--ui-text-soft`), na lista de pastas, no chip da fileira e na faixa. O calendário antigo saiu.
- [x] Na tela Sem pasta em tabela (`?pasta=sem-pasta`, por pasta ou por processo): faixa **"N processos ainda sem pasta · Adicionar os N a uma pasta"** (manda o recorte da tela, com busca e filtros), botão **Pasta** em cada linha, e checkbox em **todas** as linhas, inclusive monitoradas ("Selecionar todos" / "Selecionar os desta página"). A barra ganha **Adicionar à pasta** como ação principal; o Monitorar vira secundário e conta só os não monitorados marcados (`data-monitorado`). Por cliente segue sem os atalhos.
- [x] Seletor único (`public/js/processos-pasta-seletor.js`): busca sem acento/caixa, pastas mais cheias primeiro, nome que não existe vira "Criar pasta “X”"; Enter escolhe, setas navegam, Esc fecha e devolve o foco. Até 640 px vira folha no rodapé com Cancelar. Depois de adicionar, a lista recarrega e um aviso no topo (abaixo da topbar, para não cobrir a barra fixa) oferece **Desfazer** e **Abrir pasta**.
- [x] Backend em `ProcessosController`: `POST /app/processos/pastas/adicionar` (`ids` ou `recorte` pela mesma `listagemFiltrada`; `pasta_id` ou `pasta_nome`, que reaproveita a de mesmo nome; teto 5.000; pasta nova só nasce com processo) devolve os ids que entraram; `POST /app/processos/pastas/{id}/remover` é o Desfazer (tira só esses ids; `apagar_se_vazia` apaga a pasta criada no ato). Escopo pelo dono; pasta alheia é 404.
- [x] Testes: `AdicionarAPastaTest` (9 testes/56 asserções); `acervo-sem-pasta.test.mjs` no Chromium em 1440/1024/390/320 × claro/escuro (8 cenários: faixa, ícone, botão da linha, seletor dentro da tela e folha no celular, criar, Esc, Enter, aviso, Desfazer, seleção com monitorado, preço só dos não monitorados, recorte inteiro), revisão visual das capturas. Fixture ganhou um processo monitorado sem pasta.

Log 27/10/2026 — Sem pasta com atalhos para guardar na pasta (linha, seleção, recorte) e ícone tracejado.

## Por pasta como padrão e ações na lista de pastas — 27/10/2026

- [x] Sem `modo` na URL, o acervo abre **Por pasta** quando a conta tem ao menos uma pasta. Sem pasta nenhuma, ou chegando com `?alvo=` (busca por documento, vigilância), abre **Por cliente**. `ProcessosController::acervo` calcula `modoPadrao` e aceita `?modo=clientes`; só o modo que difere do padrão viaja nas URLs internas (`queryFiltros`, campo oculto do Filtrar).
- [x] Os links do seletor de visões levam `modo` **sempre explícito**: o `acervo-hibrido.js` acrescenta `alvo` neles ao abrir uma parte, e com `alvo` o padrão vira por cliente — "Por pasta" sem `modo` cairia na visão errada.
- [x] Cada linha da lista de pastas tem **Renomear** e **Excluir** à vista (`_pastas.blade.php`, `processos-pastas.js` → `iniciarListaPastas`). Renomear troca o nome por campo + Salvar/Cancelar na própria linha (Enter salva, Esc cancela, erro 422 fica na linha); Excluir pede confirmação na linha, lembrando que processos e monitoramento permanecem. A linha inteira continua abrindo a pasta (link esticado). No celular os botões ficam só com ícone e nome acessível.
- [x] Testes: 3 novos em `PastaAcervoTest` (padrão por pasta, fallback por cliente, ações na lista); `acervo-visoes.test.mjs` cobre renomear/excluir na lista em 1440/1024/390/320 × claro/escuro (8 cenários aprovados, revisão visual das capturas). Fixture `acervo-hibrido.php` passa a pedir `?modo=clientes` para a visão por cliente.

Limite: `acervo-canonico.test.mjs` e `acervo-hibrido.test.mjs` já falhavam antes desta entrega (clicam o "Monitorar parte" do topo, removido em `11723c76`).

Log 27/10/2026 — Acervo abre por pasta por padrão (conta com pasta); renomear/excluir direto na lista de pastas.

## Seletor canônico e retorno SPA — 25/10/2026

- [x] `resources/views/components/processos/acervo-visoes.blade.php` reúne título, três opções e total; `public/css/processos-acervo-visoes.css` define a apresentação única, sem depender do modo. Links usam `data-link` e `data-no-active`: o estado pertence ao componente. Cores vêm dos tokens claro/escuro, com texto branco sobre `--ui-action-solido`, foco visível e alvos de pelo menos 44 px. O CSS base do acervo é carregado na entrada, inclusive por pasta e por processo.
- [x] Trocar visão preserva pasta, parte e filtros, reiniciando paginação. Quando a carteira escolhe uma parte localmente, os links recebem o mesmo `alvo`; retornar a todas as partes remove esse recorte. Reproduzida antes da correção a perda da parte na troca de visão.
- [x] A raiz declara `data-spa-init="initAcervoHibrido"`; o módulo também ouve `spa:navegou`, com guarda por nó. Snapshots atualizados sem scripts religam carteira/cadastro; respostas de uma visita abandonada não gravam rascunho nem alteram URL/histórico da tela seguinte.
- [x] Regressões PHP de pastas: **20 testes/106 asserções aprovados** no banco exclusivo `oficialdata_test_acervo_canonico_20261025`. A primeira rodada no banco compartilhado sofreu colisão com recriação de schema por outra sessão; foi substituída pela rodada isolada. Suíte Node de ciclo SPA das pastas aprovada.
- [x] Chromium com HTML Blade e assets reais, rede interceptada e fixture sintético em transação revertida: `tests/Frontend/acervo-canonico.test.mjs` e `acervo-visoes.test.mjs`, em 1440/1024/390/320 px × claro/escuro. Troca de visões, parte/pasta, Back/Forward, snapshot sem scripts, cadastro, respostas abandonadas, entrada direta, vazio, ações da pasta, foco/hover, tema e ausência de erros JS. Evidências e revisão visual em `assets-privados/acervo-canonico-20261025/` e `regressao/`.

Limites: navegador headless, sem consulta ou contratação real. Em 320 px, o fixture do shell apresenta transbordamento de 24 px no perfil da topbar, fora do Acervo; a verificação de largura desta entrega cobre o conteúdo do Acervo. Nenhuma alteração na topbar compartilhada integra esta tarefa.

Log 25/10/2026 — Componente canônico aplicado às três visões; estilos comuns, preservação da parte e ciclo SPA corrigidos e validados.

Log 27/10/2026 — Topo com caixa única e pasta aberta como chip da fileira de pastas (⋯ com Ver última busca/Renomear/Excluir, × para sair); a faixa “Pasta aberta” e o botão “Sair da pasta” em destaque saíram. Filtro global renomeado para “Filtrar o acervo”. Testes em `PastaAcervoTest` e `BuscaUnicaTest`.

Log 26/10/2026 — Mais recente primeiro nas três visões. Ordem padrão ("Utilidade") de processos, na lista, na pasta aberta e no cliente aberto: com novidade no topo, numa faixa só (ato não visto OU alteração cadastral nova, pelo sim/não, não pela contagem) e, dentro de cada faixa, o último andamento mais recente primeiro (`RecenciaMovimentacao`), no lugar da última verificação. Pastas pelo andamento mais recente entre os processos visíveis, nome no empate. Clientes já eram assim. Testes em `AcervoPorClienteTest` e `PastaAcervoTest`.

## Pastas e visões — 25/10/2026

- [x] Ações transferidas dos atalhos para a faixa da pasta aberta: **Ver última busca** leva à colagem mais recente, **Renomear** edita o nome visível, **Mais ações** abriga **Excluir pasta** e explica que processos/monitoramento permanecem. Menu nativo com Esc/clique externo, foco devolvido e controles de pelo menos 44 px; edição bloqueia reenvio durante o salvamento e permite corrigir erro 422. Chromium em 1440/1024/390/320 px, claro/escuro, com revisão visual desktop/celular, tema e SPA; 20 testes PHP/106 asserções, suíte Node e Pint aprovados. Evidências em `assets-privados/acervo-acoes-20261025/`; dados sintéticos/rede interceptada, sem consulta ou exclusão real; limite: headless.
- [x] **Sair da pasta** é um botão em destaque na faixa “Pasta aberta”, antes dos atalhos das outras pastas, nas três visões e em “Sem pasta”. No celular fica na largura inteira; remove `pasta` e mantém visão/parte/demais filtros, reiniciando a paginação. Revisão Chromium em 1440/1024/390/320 × claro/escuro: toque, hover/foco, saída por SPA e desaparecimento da faixa após sair; 15 testes/87 asserções aprovados. Evidências no mesmo diretório privado abaixo.
- [x] Seletor com **Por pasta**, **Por cliente** e **Por processo**. O padrão era por cliente até 27/10/2026 (hoje é por pasta quando a conta tem pasta, ver acima); `?modo=pastas` lista pastas paginadas pelo andamento mais recente (nome no empate) e `?modo=lista` lista processos. `?modo=pastas&pasta=ID` abre os processos da pasta; `pasta=sem-pasta` reúne apenas processos sem pasta. Pastas vazias continuam acessíveis.
- [x] Contagem das pastas respeita busca, situação, área, grau, tribunal, parte e recência, sem alcançar outra conta. Troca de visão e paginação preservam os filtros. A exclusão da pasta só solta os vínculos; processos e monitoramento permanecem.
- [x] Rótulos, atributos DOM, JS, contratos e estrutura física usam pasta. O cliente cadastral da linha é identificado como “Cliente”/“Participante”, separado da pasta de organização. `ProcessoPasta` e relações `pastas()`/`pasta()` são canônicos.
- [x] `processos:migrar-pastas` mostra a prévia; `--aplicar` executa `migrarNomesPastasProcessos()` na migration existente `2026_07_31_000003`. PostgreSQL renomeia tabelas/colunas, índices, constraints e sequência em transação, com timeout de lock de 5s; colisão de nomes aborta. Reexecução é idempotente. Aplicado em produção, preservando 1 pasta, 41 itens e 1 colagem.
- [x] Compatibilidade: `?gaveta=` redireciona com o mesmo recorte, rotas PATCH/DELETE antigas delegam ao controller novo, payloads/rascunhos e polling anteriores continuam aceitos. Classes antigas são aliases para referências anteriores. Nenhuma tela nova publica esses nomes.
- [x] Testes verificam preservação da migração, reexecução, colisão de nomes, paginação e compatibilidade: rodada final **98 testes/459 asserções aprovados**, Pint e build aprovados. Regressão ampliada anterior: 68 aprovados/3 falhas já registradas antes desta tarefa em `AcervoPorClienteTest` (textos do painel e preço de expansão). Três suítes Node aprovadas.
- [x] Chromium com Blade real e dados sintéticos em transação revertida no banco exclusivo `oficialdata_test_pastas_20261025`, rede interceptada: 1440/1024/390/320 × claro/escuro, três visões, pasta aberta/vazia/sem pasta, foco/hover, cancelar renomeação, SPA/histórico e alternância de tema. Revisão das capturas desktop/celular nos dois temas; evidências em `assets-privados/acervo-pastas-20261025/`. Limite: headless, sem consultas judiciais nem contratação reais.

Log 25/10/2026 — Migração de nomenclatura e navegação por pasta, cliente ou processo; compatibilidade antiga mantida e estrutura física preservada.

Log 25/10/2026 — Acesso de saída da pasta destacado no topo, com identificação do contexto e alvo de toque de pelo menos 44 px.

Log 25/10/2026 — Ações contextualizadas junto ao nome; rótulo da busca encurtado e exclusão recolhida com explicação do efeito.

O acervo (`/app/processos/acervo`) reúne processos conhecidos, monitorados ou não.
O painel (`/app/processos`) continua sendo a visão da carteira monitorada.

## Layout vigente — 16/10/2026

- [x] [Híbrido A](acervo-hibrido-a.md#entrega-e-validação--16102026): carteira lateral de clientes/partes e resumo paginado em “Todas as partes”; seletor acima do conteúdo no celular/tablet. Não abre nem consulta o primeiro grupo automaticamente.
- [x] `?alvo=tipo:ID` mantém a carteira e seleciona a parte pedida; somente `?modo=lista` força a lista plana. Busca/filtros locais, paginação, seleção, vínculo, relatórios, prévia de movimentos e expansão paga preservados. Selecionar parte não marca atos como lidos.
- [x] “Monitorar parte” abre três etapas na área principal. A revisão é do domínio de vigilância, com confirmação explícita e token revalidado no servidor. Não ativa o acompanhamento das movimentações dos CNJs encontrados.
- [x] 35 testes/319 asserções da rodada principal; Chromium desktop/celular claro/escuro. Contratos, evidências e expectativas legadas de texto/preço estão na spec. As seções datadas abaixo descrevem o histórico do layout substituído.

Log 20/10/2026 — Grupo próprio por OAB para processos sem cliente, busca no teor do DJEN e vínculo em lote (seleção ou recorte inteiro). Ver [balde de conserto](#sem-vínculo-virou-balde-de-conserto-2026-09-16).

Log 20/10/2026 — Processo novo da carteira da OAB herda a pasta do principal (nunca a empresa própria); grupo renomeado para "Sem cliente vinculado". Ver [balde de conserto](#sem-vínculo-virou-balde-de-conserto-2026-09-16).

Log 16/10/2026 — Carteira persistente e cadastro inline entregues; leia a seção vigente acima para a navegação atual.

## Por cliente em tabela — 25/10/2026

Segunda etapa aprovada pelo Felipe sobre os mockups "Por cliente ideal" (mesmo canvas da lista).

- [x] **Carteira em tabela** (`_grupos-clientes`, sem cliente aberto): uma linha por cliente com
  processos e tribunais, quantos mexeram em 30 dias e a última movimentação (etiqueta, quando,
  texto e de qual processo). Ordem: quem mexeu por último; "Sem cliente vinculado" e carteiras de
  OAB no fim, com "Vincular em lote" logo abaixo. A lista lateral some nesse estado (repetia a
  mesma lista); parado há mais de 6 meses fica um tom abaixo, sem transparência.
- [x] `AcervoAgrupado::paginar` traz `ultima_data`, `recentes`, `tribunais` e `ultima` (uma query
  DISTINCT ON + uma de movimentações para a página, nunca uma por grupo). Medido: 65–370 ms nas
  duas maiores contas.
- [x] **Cliente aberto:** lateral curta (nome, processos, "mexeu há…"/"parado há…", novidades);
  cabeçalho com processos, monitoramento e tribunais; filtros numa linha; faixas de recência do
  cliente (links `data-grupo-pagina`, contadas sem a própria faixa); processos na mesma tabela.
  A coluna Partes vira **Contra** (`PolosProcesso::ladoDoCliente`: casa o nome do cliente com os
  polos e devolve a outra parte e "o cliente é executado"/"está no polo ativo"); sem casamento
  seguro mostra as duas partes, e sem polos não repete o próprio cliente.
- [x] A tabela responde à própria largura (container query): no cliente aberto ela divide a linha
  com a lateral. Copiar virou ícone (o rótulo para leitor de tela muda para "Copiado").
- [x] Texto: nomes de parte sem caixa alta (`TextoProcessual::nome`, "S A" → "S/A"), siglas sem
  vogal e conhecidas preservadas (STF, CTN, INSS, ICMS), assunto sem " -" final.
- Log: 2026-10-25 — Por cliente em tabela. 50 testes da tabela/texto e AcervoPorClienteTest
  (39 verdes, 3 falhas anteriores do painel/expansão); teste de navegador do híbrido em
  1440/1024/390/320 claro/escuro (overflow só da topbar a 320, anterior). Incidente: ~1 min de
  500 em "Por cliente" (05:19–05:20) por `monitoramento@endif` colado; corrigido na hora.

## Lista em tabela — 25/10/2026

Pedido do Felipe sobre `?modo=lista` (pasta de 41): "tem muito texto e muita coisa da mesma cor".
O cartão media ~440 px (dois por tela, ~12 mil px para 41) e repetia "Sem cliente vinculado",
"Monitorado" e a varredura em todo processo. Das três propostas em mockup, ele escolheu a tabela.

- [x] **Uma linha por processo** (`_tabela-processos.blade.php` + `public/css/acervo-tabela.css`),
  ~70 px no desktop: Processo (classe · folha do assunto, CNJ + Copiar), Partes (polos e pasta),
  Tribunal (sigla · grau, comarca curta), Última movimentação (etiqueta do tipo, "há N dias" e
  data, texto numa linha com o teor no `title`), ações. Em tela média a coluna Partes sai; no
  celular a linha empilha (tipo e quando, classe, texto, número, partes, Monitorar).
- [x] **Cor só onde muda a decisão:** etiqueta do tipo da movimentação
  (`App\Support\Monitoramento\TipoMovimentacao`, palavra que vem primeiro e casa no começo da
  palavra, calibrada com os textos mais frequentes da base) e data em negrito até 7 dias. Texto em
  três tons; azul só em ação. Selos de novidade, trava, prazo e pausa continuam.
- [x] **Texto limpo só na tela** (`TextoProcessual`): classe sem código CNJ, sem `[CÍVEL]` e sem caixa
  alta; assunto vira a folha da árvore nos dois formatos (tronco → folha com " - ", folha → tronco
  com ", "), sigla por extenso vira sigla ("ICMS"); comarca curta. Original no `title`.
- [x] **Ditos uma vez, no topo:** faixas de recência clicáveis (`?recencia=recente|meses|parado|sem`,
  `RecenciaMovimentacao`, data da movimentação que a linha mostra, cortes no dia de SP), contadas
  sem a própria faixa; linha "Todos monitorados · última varredura"; "N sem cliente vinculado ·
  Vincular em lote" com o recorte da tela (`grupo=sem-cliente`, todos os sem cliente com ou sem OAB).
  "Vincular" por linha aparece ao passar o mouse, sem ocupar coluna.
- [x] Filtros numa barra (rótulos só para leitor de tela, "Tribunal: todos"), pastas numa linha,
  densidade Detalhado/Compacto removida da lista (a preferência da sessão segue no grupo por cliente).
  Painel, busca e grupo por cliente continuam no cartão.
- Log: 2026-10-25 — Tabela no lugar dos cartões na lista plana. Validação: 46 testes novos
  (`AcervoTabelaTest`, `TextoDaListaDoAcervoTest`) e 357 da bateria de processos em banco próprio;
  9 falhas, todas anteriores à mudança (painel e grupo por cliente, abatimento e filtro por alvo
  da busca, texto do botão de monitorar na ficha, `data-lote` do modal de vínculo, painel "Precisa
  de você"). Chrome headless com a página real renderizada como admin em
  transação revertida, 1440/1024/390/320, claro/escuro, hover com ponteiro emulado; sem overflow
  da tabela (o de 1024/320 é da topbar). Mockups: https://claude.ai/artifact/PMiSJEC3LrqnSAGxim3ndZ

## Card do processo — 2026-09-25

> Desde 25/10/2026 a lista plana do acervo usa a [tabela](#lista-em-tabela--25102026); o cartão
> segue no painel, na busca e no grupo por cliente.

- [x] Vínculo cadastral explícito no topo, inclusive dentro da pasta: cliente com nome de exibição em texto, sem link ao cadastro; na ausência de cliente, participante identificado como tal. Links do card levam apenas ao processo. As partes publicadas pelo tribunal continuam no título. Sem cadastro, mostra “Sem cliente vinculado” e Vincular.
- [x] CNJ com Copiar; última movimentação antes dos dados cadastrais; foro e vara em linhas separadas; Abrir processo no rodapé. Teor original e datas preservados, sem inferir prazo da publicação.
- Log: 2026-09-25 — Prévia compartilhada reorganizada, preservando travas e ações de monitoramento. Validação: ProcessosTelaTest + AcervoPorClienteTest, 64 testes/341 asserções; compilação Blade e sintaxe JavaScript aprovadas. Sem inspeção visual em navegador nesta sessão.

## Redesign de 2026-09-07

- [x] Entrada com clientes e partes em lista na largura inteira, com nome, documento,
  quantidade de processos, monitorados e novidades. Nenhum grupo é aberto ou carregado
  automaticamente, mesmo quando há navegação salva. Ao selecionar, a lista inicial vira a lista
  lateral e o painel de processos aparece. “Todos os clientes e partes” retorna à lista inicial.
- [x] Processos em painel com rolagem própria no desktop. A lista de clientes permanece
  disponível enquanto o usuário percorre os processos; no celular os clientes ficam em
  uma faixa horizontal e os processos seguem o fluxo da página.
- [x] Busca dentro do cliente, filtro de instância e situação e ordenação. A busca global
  fica em “Filtrar o acervo” (antes “Buscar em todo o acervo”), aberta quando há filtros globais aplicados.
- [x] Paginação de 15 processos por cliente, controles no início e fim, intervalo/total
  e campo para ir direto à página. Substitui o teto de 200 sem navegação da implementação
  anterior. Página fora do intervalo é limitada à primeira/última página válida.
- [x] Busca por número CNJ ou antigo, classe, assunto, foro/vara, partes processuais e
  nome/documento do cliente ou participante. A consulta mantém o escopo do usuário.
- [x] Filtros locais e página lembrados em `sessionStorage`, por recorte da tela:
  selecionar novamente um cliente retoma a navegação. A entrada sempre mostra a lista inicial. O estado não autoriza acesso; o endpoint valida
  novamente o dono e o grupo, e o navegador só reaproveita a mesma rota e parte.
- [x] Cards com partes envolvidas sem os advogados concatenados, classe/assunto, CNJ
  clicável, tribunal e instância, foro/vara, valor e distribuição quando informados.
  Última movimentação tem data, prévia e expansão do texto longo.
- [x] Ausência de movimentação explícita; alertas de prazo, lacuna e pausa preservados.
  Monitoramento pausado não mostra simultaneamente o selo verde de cobertura.
- [x] Tema claro/escuro, foco de teclado, carregamento anunciado e botão de nova tentativa.

## Lista de clientes — 2026-09-08

- [x] Identificação em cabeçalho próprio, nome completo com quebra de linha e documento rotulado como CPF/CNPJ.
- [x] Totais de processos e monitorados em duas colunas, com separador de milhar em pt-BR.
- [x] Novidades em azul contam apenas atos não históricos ainda não vistos. O badge âmbar “N processos sem monitoramento” mostra `total - monitorados`; movimentações travadas têm filtro próprio.
- [x] Clientes em linhas separadas por divisórias, com identificação à esquerda, métricas alinhadas e ação “Ver processos” à direita. Avisos ficam sob o documento apenas quando presentes; a linha inteira continua sendo um botão com foco de teclado.
- [x] Lista inicial reorganiza identificação, métricas e ação no celular; a lista lateral e a faixa de clientes continuam disponíveis após a seleção; cores seguem os temas claro/escuro.

## Histórico e novidades

`processo_movimentacoes.historica` distingue a primeira captura de movimentações e os atos
anteriores à janela já conhecida dos atos que surgem nas capturas seguintes. A primeira captura
é histórica mesmo quando chega depois do cadastro do processo. O histórico continua visível e
não entra em badges, filtros de novidade, notificações ou trava comercial. `visto_em` permanece
como leitura humana; não é alterado para esconder histórico.

Movimentações posteriores não históricas continuam novas até a leitura, mesmo com data do ato
antiga ou igual à data de um ato já conhecido. Não há corte arbitrário por “data de hoje”.
A classificação é usada no agrupamento, lista, painel, notificador e linha do tempo.

Para bancos novos, a coluna está na migration existente `2026_07_31_000003_create_processos_tables.php`.
No banco já migrado, a aplicação de 2026-09-08 acrescenta `historica boolean NOT NULL DEFAULT false`
e classifica o legado em transação: primeiro conjunto detectado em até cinco minutos da primeira
**captura de movimentações**, ou ato anterior à menor data conhecida em capturas anteriores
(separadas por pelo menos cinco minutos). Essa tolerância serve à reconstrução legada; as próximas
capturas gravam a classificação explicitamente no momento da persistência.

A aplicação em produção classificou 7.267 de 7.287 registros como históricos (356 de ampliação de histórico),
preservando os outros 20 como não históricos. Nenhum texto, teor, hash, data ou marca de leitura
foi modificado. INSS: 1.246 processos, zero monitorados, zero novidades e zero processos com
movimentações travadas; o badge âmbar informa “1.246 processos sem monitoramento”.

## Rotas e comportamento

| Rota | Função |
|---|---|
| `GET /app/processos` | Painel e carteira monitorada |
| `GET /app/processos/acervo` | Por pasta quando a conta tem pasta; senão por cliente (27/10/2026) |
| `GET /app/processos/acervo?modo=clientes` | Navegação por cliente, explícita |
| `GET /app/processos/acervo?modo=lista` | Lista plana, 25 processos por página |
| `GET /app/processos/acervo?alvo=cliente:5` | Carteira com parte selecionada e grupo carregado sob demanda; `modo=lista` conserva o recorte plano |
| `GET /app/processos/grupo` | Leitura paginada dos processos de uma parte, HTML |
| `GET /app/processos/{id}/vincular-parte` | Pastas possíveis + sugestão, para o órfão legado |
| `POST /app/processos/{id}/vincular-parte` | Aplica a pasta escolhida. 409 se já houver uma |
| `GET /app/processos/grupo?grupo=oab:3` | Processos sem cliente da carteira de uma OAB; OAB de outra conta é 404 |
| `GET /app/processos/vincular-parte` | Clientes da conta para o vínculo em lote |
| `POST /app/processos/vincular-parte` | Vínculo em lote: `ids` (seleção) ou `recorte` (grupo sem cliente + busca/filtros), até 1.000. Só órfão muda; quem tem pasta é contado em `ignorados` |

A paginação externa conta **partes** no modo agrupado e **processos** no modo lista.
Os filtros de área, instância, tribunal e ordenação sobrevivem aos links de navegação.
O grupo herda o recorte global e permite refinar busca, instância, situação e ordem localmente.

A identidade continua com precedência participante > cliente. Sem vínculo tem sentinela
`grupo=sem-vinculo`; alvo ausente/alheio devolve 404. Nome PF usa a identidade canônica
`Cliente::nomeExibicao()`, e os polos usam `PolosProcesso`.

### "Sem vínculo" virou balde de conserto (2026-09-16)

Processo **novo** não nasce mais sem pasta: `App\Services\Monitoramento\ParteDoProcesso` decide
por escada — parte escolhida (recusa id de outra conta com **422**, em vez de zerar em silêncio) →
pasta do processo **principal**, quando é apenso → **empresa própria** → recusa com `sem_parte`.
Passam por ele `MonitorarProcessoService::ativar/ativarVarios` e, só para processo novo,
`PersistenciaProcessos::gravarUm`.

O grupo continua existindo porque o legado existe e porque vínculo apontando para cadastro apagado
cai nele. O que mudou é o papel: ele agora **oferece a saída**. Cada linha órfã tem
`data-vincular-parte`, e o modal `_modal-vincular-parte.blade.php` abre com a **sugestão pronta**
(a pasta do processo principal) antes da lista de clientes.

**Carteira da OAB (2026-10-20).** DJEN (`RegistrarComunicacoesDjen`) e relação do tribunal
(`CarteiraTribunalOab`) criavam o processo por `firstOrCreate` direto, sem passar pelo resolver: na
conta 1 eram 760 processos no balde, 702 da OAB MS 9117 e 58 de OAB já removida. Agora o processo
NOVO da carteira roda `ParteDoProcesso::herdarNaCarteiraOab()` — só o degrau da herança do
principal, **nunca a empresa própria** (processo da OAB é de cliente do advogado). Medido no mesmo
dia: a herança resolve 0 dos 760, e nem DJEN nem relação do tribunal trazem CPF/CNPJ das partes,
então casar por documento não é possível com esses dados. O grupo passou a se chamar
**"Sem cliente vinculado"** (frase do card do processo); a sentinela `grupo=sem-vinculo` não mudou.

**Grupo por OAB e vínculo em lote (2026-10-20).** Processo sem cliente que veio de uma OAB
monitorada agora aparece num grupo da própria OAB ("OAB MS 9.117", chave `oab:{id}`, sentinela
`grupo=oab:{id}`); "Sem cliente vinculado" fica só com o que não veio de OAB. Processo em duas OABs
da conta vai para a de menor id — `AcervoAgrupado::chaveOabSql()` é a expressão única que o
agrupamento conta e a listagem do grupo filtra. O grupo não oferece "Monitorar parte".
Para classificar, a busca do grupo agora também lê o **teor das publicações do DJEN**
(`djen_comunicacoes.texto`): é onde estão os nomes das partes, porque processo do DJEN não tem
polos. Medido na conta 1: "Sicredi" acha 7 dos 702. O botão "Vincular os N processos deste recorte"
leva a busca/filtros para o `POST` em lote; a barra de seleção ganhou "Vincular a cliente", visível
só quando todos os marcados estão sem cliente. Testes: `AcervoOrfaosOabTest` (10). Validação
visual: Chrome headless com dados reais da conta 1, desktop e celular, claro e escuro.

🔴 **Não existe backfill automático, e é de propósito.** Um script que adotasse órfão pela empresa
própria arquivaria processo de terceiro na pasta do escritório. Por isso `vincularParte()` recusa
o POST sem id — ali o resolver entra só como juiz de posse, sem a escada.

Motivo medido (produção, 2026-09-10): 3 dos 5 processos monitorados de uma conta estavam sem pasta.
Eram apensos do mesmo processo pai, que já estava na pasta de um participante — e sem pasta cada um
virava uma chamada paga própria (`Processo::chaveDeVarredura()` → `avulso{id}`) em vez de entrar na
chamada da parte.

Selecionar em lote se refere aos não monitorados **desta página**. Trocar página, filtro ou
cliente limpa a seleção e atualiza a barra de preço; o usuário confirma o monitoramento
no fluxo existente. Pedidos de leitura não consultam nem cobram provedores.

## Cobertura e compra de páginas

Movimentações travadas continuam ocultas, inclusive em texto expandido e no prazo da prévia.
Abrir, buscar e paginar o acervo somente lê o banco. A oferta de buscar **novos resultados
no tribunal** fica em um bloco expansível do cliente e usa o mesmo partial, preço e modal
de confirmação da consulta avulsa. Paginar processos já conhecidos não é essa compra.

## Arquivos

| Arquivo | Papel |
|---|---|
| `app/Services/Monitoramento/AcervoAgrupado.php` | Contagem e agrupamento por parte |
| `app/Http/Controllers/Dashboard/ProcessosController.php` | Acervo, filtros e paginação dos grupos |
| `resources/views/autenticado/processos/acervo.blade.php` | Tela, filtros globais e ações em lote |
| `resources/views/autenticado/processos/_grupos-clientes.blade.php` | Clientes e painel do cliente ativo |
| `resources/views/autenticado/processos/_grupo-resultados.blade.php` | Resultado e seleção da página |
| `resources/views/autenticado/processos/_grupo-paginacao.blade.php` | Navegação reutilizada no topo e rodapé |
| `resources/views/autenticado/processos/_lista-processos.blade.php` | Coleção compartilhada de cards |
| `resources/views/autenticado/processos/_linha-processo.blade.php` | Prévia do processo |
| `public/css/processos-acervo.css` | Layout responsivo e tokens de tema |
| `public/js/processos.js` | Navegação, estado, filtros e seleção |

## Validação

Correção dos badges em 2026-09-08: **209 testes / 810 asserções** passaram em banco exclusivo
(`oficialdata_test_acervo_badges`): acervo, persistência, tela, linha do tempo, notificador,
varredura, painel, cancelamento e relatório. Regressões incluem captura inicial imediata ou
atrasada 39 minutos, ampliação do histórico, ato novo de mesma data, leitura e cobertura.
Lint passou nos nove arquivos PHP alterados.

Conferência após aplicação: página completa renderizada como `www-data`, com sessão e cache
temporários em memória e transação somente leitura. INSS confirmou 1.246 processos, zero
monitorados, zero novidades e zero travados. As quatro trilhas antes bloqueadas exibem suas
15, 13, 90 e 108 movimentações, sem cartões de bloqueio. Integridade dos 7.287 registros
conferida por digest do conteúdo, excluindo apenas a nova classificação. Backup dos arquivos
e dos IDs classificados em `/root/acervo-backup-20260908/`; workers receberam `queue:restart`.

A mudança para lista em 2026-09-08 foi renderizada em Blade com dados de exemplo e conferida no navegador em 1440, 768, 390 e 320 px e tema escuro: sem transbordamento horizontal, abertura e retorno à lista, foco e retomada de página preservados, sem erros JavaScript.

Em 2026-09-08, os cards foram conferidos com os quatro exemplos informados em 1440, 768, 390 e 320 px e tema escuro, sem transbordamento horizontal. Abertura, retorno à grade, foco de teclado e retomada de página passaram na prévia sintética, sem erros JavaScript. A suíte abaixo foi repetida: **60 testes / 240 asserções**. Template aplicado renderizado como `www-data`; CSS servido pelo domínio conferido byte a byte. Um cache Blade antigo pertencente a root foi corrigido somente no container de testes.

**60 testes passando (240 asserções)** em `AcervoPorClienteTest` e `ProcessosTelaTest`: isolamento por dono,
partes e PF, busca, instâncias, carteiras acima de 200 processos, paginação e filtros,
travas de conteúdo, prazos, lacunas, pausa e compra de páginas.

Prévia de navegador com dados sintéticos: 1.246 processos declarados, 15 por página,
primeira/segunda/última página, filtros, escolha explícita e retorno à grade, retomada da página, seleção, expansão
textual e nova tentativa após erro. Layout verificado em 1440, 390 e 320 px e tema escuro.
A prévia não representa homologação com a sessão real do usuário.

## Log

- 2026-09-08 — Corrigida a classificação de histórico versus novidade, inclusive primeira captura atrasada; badge de ausência de monitoramento agora conta o total real.

- 2026-09-08 — Grade substituída por lista de clientes com divisórias, métricas alinhadas, avisos junto à identificação e ação à direita; layout se reorganiza em telas estreitas.

- 2026-09-08 — Removido o esticamento dos cards na grade e a margem automática do CTA, eliminando o vazio interno nos clientes sem avisos.

- 2026-09-08 — Melhorada a hierarquia dos cards de clientes: cabeçalho, métricas, avisos e ação separados, números formatados e novidades explicitadas como movimentações.

- 2026-09-07 — Redesenhada a navegação para carteiras grandes e a prévia compartilhada;
  removido o corte silencioso de 200 processos por cliente.

- 2026-09-07 — Entrada do acervo em grade de clientes na largura inteira; processos aparecem
  somente após seleção, com retorno à grade e sem consulta automática de grupo.

- [x] 2026-09-21 — Filtro de tribunal visível no acervo geral e por cliente, com opções da conta e seleção preservada na paginação e navegação local.
