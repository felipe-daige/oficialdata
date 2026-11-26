---
status: em-andamento
atualizado: 2026-11-26
owner: Felipe
tags: [produtos, processos, eproc, tjsp, distribuicao, radar, captacao, admin]
---

# Radar de distribuição — processo novo por tema e região

> **Retomar daqui (19/10/2026):** no ar em produção **só para admin**, commit `09c36a31`; tela
> refeita em duas colunas no mesmo dia ([seção abaixo](#tela-em-duas-colunas--19102026)). Falta o
> teste real (criar um radar, esperar uma coleta, conferir o e-mail) e decidir preço/liberação. O
> pedido do cliente e a análise do que dá e do que não dá para entregar estão em
> [viabilidade.md](viabilidade.md).

## Documentos neste diretório

| arquivo | o que é |
|---|---|
| `README.md` | contrato, arquitetura, decisões, pendências e log (este) |
| [`viabilidade.md`](viabilidade.md) | pedido do cliente, medições no índice, inicial/anexos, e-SAJ, outros estados, ética OAB |

## Contexto

Em 19/10/2026 um cliente pediu para "captar novos processos distribuídos por tema e em uma região" —
o exemplo foi recuperação judicial em SP, com a inicial e os anexos. O Felipe esclareceu que RJ era
só exemplo: **o produto é tema + região, genérico**. Decisão: montar o alerta e testar primeiro
liberando **só para admin**.

Diferente da [vigilância da parte](../../verticais/advocacia/feats/vigilancia-da-parte.md), aqui não
há parte conhecida: o alvo é a **classe/assunto** (tema) e a **localidade/órgão** (região). A
matéria-prima já existia: o índice diário da Lista de Distribuição pública do eproc do TJSP
([eproc-distribuicao-tjsp](../monitoramento-processos/eproc-distribuicao-tjsp.md)), que traz número,
classe, assunto, localidade, órgão, data e partes por nome. Medido em 19/10/2026: **2.871.030**
processos no 1º grau e **315.018** no 2º desde 2025; 112 classes, 775 assuntos e 343 localidades no
1º grau (159/728/344 nos últimos 90 dias, os dois graus).

## Estado atual / Arquitetura

| peça | onde |
|---|---|
| tabelas | `radares_distribuicao`, `radar_distribuicao_achados` — método `prepararRadarDistribuicao()` da migration `2026_07_31_000003_create_processos_tables.php`; aplicado em prod à mão em 19/10/2026 (tinker chamando o método, guardado por `hasTable`) |
| models | `App\Models\RadarDistribuicao` (`filtros()`), `App\Models\RadarDistribuicaoAchado`; `EprocDistribuicao::numeroFormatado()` |
| serviço | `App\Services\Monitoramento\RadarDistribuicaoService` — `liberadoPara()`, `consulta()`, `consultaPrevia()`, `previa()`, `aplicarBusca()`, `varrer()`, `opcoes()`, `linha()`; constantes `COBERTURAS` (só `SP` → `8.26`), `ROTULO_COBERTURA`, `EXPLICACAO_COBERTURA`, `SEM_LOCALIDADE` |
| gatilho | fim de `eproc:distribuicao-coletar` (`EprocDistribuicaoColetarCommand`), depois de `VigilanciaPartes::varrerIndiceDistribuicao()`, em `try/catch` — falha do radar não derruba a coleta |
| e-mail | `App\Notifications\RadarDistribuicaoNotification` (fila, só `mail`) |
| alerta | tipo `radar_distribuicao` no `CatalogoAlertas` (classe `processos`, vertical `advogado`) |
| tela | `RadarDistribuicaoController`; uma view para índice/ficha/cadastro/edição, `autenticado/processos/radar.blade.php`, com `_radar-lista`, `_radar-painel`, `_radar-form`, `_radar-tabela`, `_radar-checklist` e `_radar-cobertura` (modal); JS `public/js/radar-distribuicao.js` (`initRadarDistribuicao`); CSS `public/css/radar-distribuicao.css` (prefixo `rd-`, só tokens `--ui-*`, sem Tailwind novo) |
| sidebar | `AbasConta::produto('processos')` acrescenta **Radar** ao grupo **Processos** da sidebar (`x-sidebar.grupo-produto`, último item) só quando `liberadoPara(auth()->user())`, o mesmo gate do controller. Desde 26/11/2026 não há item solto nem faixa de abas; Ctrl+K com gate `radar` no `PaletteRegistry` |
| testes | `tests/Feature/Monitoramento/RadarDistribuicaoTest.php` (22 testes) |

### Rotas (`routes/web.php`, prefixo `app/processos/radar`, nome `app.processos.radar.*`)

| método | caminho | ação |
|---|---|---|
| GET | `/app/processos/radar` | `index` — lista; no desktop o painel já abre o radar mais recente (no celular, etapa da lista) |
| GET | `/app/processos/radar/novo` | `create` — formulário no painel |
| POST | `/app/processos/radar` | `store` |
| GET | `/app/processos/radar/{id}` | `show` — `?aba=novos` (padrão) ou `previa`, `?q=` busca, `?page=`; 50 por página |
| GET | `/app/processos/radar/{id}/editar` | `edit` — formulário no painel |
| PUT | `/app/processos/radar/{id}` | `update` — mesma validação do `store` |
| PATCH | `/app/processos/radar/{id}/cobertura` | `cobertura` — modal do painel; só UF de `COBERTURAS` |
| GET | `/app/processos/radar/mapa-cobertura` | `mapa` — SVG do modal de cobertura sob demanda (fragmento; `Cache-Control: private, max-age=86400`) |
| POST | `/app/processos/radar/contagens` | `contagens` — JSON com total da UF, total com os filtros e uma contagem por opção (classe, assunto, localidade, grau); `throttle:120,1` |
| GET | `/app/processos/radar/{id}/csv` | `csv` — o que a aba mostra (`?aba=previa` = 30 dias inteiros), com a busca `?q=`; `;`, UTF-8 com BOM |
| POST | `/app/processos/radar/{id}/alternar` | pausar/reativar |
| DELETE | `/app/processos/radar/{id}` | excluir (apaga os achados em cascata) |

Rota nova exigiu `php artisan route:cache` em `app-1` (feito em 19/10/2026, duas vezes: criação e tela nova).

### Tabelas

- `radares_distribuicao`: `user_id`, `nome`, `tribunal` (`8.26`), `classes` jsonb (obrigatório),
  `assuntos` jsonb, `localidades` jsonb (nulo = todas as localidades do índice eproc/TJSP),
  `orgao_contem`, `graus` jsonb, `ativo`, `desde` (início da vigência dos filtros atuais: nasce na
  criação e é movido por edição de filtro/cobertura; só avisa o distribuído depois),
  `ultima_varredura_em`. A criação fica em `created_at`.
- `radar_distribuicao_achados`: `radar_id`, `eproc_distribuicao_id`, `achado_em`, `notificado_em`;
  unique `(radar_id, eproc_distribuicao_id)`.

## Fluxos

1. **Cadastro** (`store`): nome, cobertura (`uf`) e classes obrigatórios; assuntos, localidades,
   "órgão contém" e grau opcionais (grau padrão 1º). UF fora de `COBERTURAS` é recusada mesmo em
   requisição montada à mão. Valor fora das opções do índice é recusado — nunca casaria e o radar
   ficaria mudo. `desde = now()`. Redireciona para a ficha.
1a. **Edição** (`update`): mesma validação. Se cobertura ou filtro mudou, `desde = now()`: entram só
   os processos distribuídos a partir da alteração. Os achados antigos ficam e o aviso já enviado
   não se repete (`notificado_em` preenchido). Trocar só o nome não move `desde`.
2. **Prévia** (`consultaPrevia()`): mesmo filtro sobre `dia_lista >= hoje − 30` (SP), paginada de 50
   em 50 na aba "Prévia de 30 dias". Inclui processos anteriores ao radar; serve para calibrar e
   **não gera aviso**. Cada linha diz "No radar" (também é achado) ou "Só na prévia". ~190 ms medido.
2a. **Busca** (`aplicarBusca()`): número (≥ 4 dígitos), classe, assunto, localidade, órgão e nome de
   parte, sem acento (`unaccent`), no banco — sobre todos os achados do radar ou os 30 dias inteiros
   da prévia, nunca só a página carregada. A tela diz o alcance.
3. **Varredura** (`varrer()`): radares ativos de quem passa em `liberadoPara()`. Relê
   `dia_lista >= max(desde, ultima_varredura − 3 dias)` (a coleta refaz ontem e anteontem) e grava
   achado com `distribuido_em >= desde` (sem data: `dia_lista > dia de desde`). `insertOrIgnore` em
   lotes de 1000 — achado nunca duplica.
4. **Aviso** (`notificar()`): por radar, por varredura com novidade: um e-mail com até 50 linhas
   (número, classe, data, localidade, grau, partes ativo × passivo, link do radar) e um alerta na
   central (`dedup_extra = radar:{id}`, o mesmo alerta é atualizado a cada aviso). Marca
   `notificado_em` em todos os pendentes.
5. **Opções dos filtros** (`opcoes()`): distintos dos últimos 120 dias do índice (~5 s em 3 mi de
   linhas), cache de 1 dia, renovado no fim de cada coleta.

Horário das coletas (herdado do índice): **06:30** todo dia + **11h, 15h e 19h** em dia útil.
Atraso máximo de um processo distribuído em dia útil: ~4 h.

## Tela em duas colunas — 19/10/2026

Refeita a partir de duas referências aprovadas (tela e modal de cobertura). Sem KPIs nem título: o
conteúdo começa abaixo das abas de Processos.

- **Barra:** busca de radar (no cliente; a lista vem inteira) + **Novo radar**.
- **Esquerda (~28%) "Meus radares":** nome, resumo dos filtros, UF e Ativo/Pausado; ordenar por
  mais recentes, nome ou mais achados. **Direita (~72%):** nome, estado, Pausar/Reativar, menu ⋮
  (editar, CSV de todos os novos, excluir com confirmação), **Selecionar cobertura**, chip da UF,
  **Editar filtros**, resumo recolhível, abas **Novos processos** / **Prévia de 30 dias**, busca e CSV.
- **Navegação local:** trocar de radar, aba, página ou buscar troca só o painel pelo
  `spa:navegacao-local`; URL direta, Voltar/Avançar e retorno pelo SPA (`data-spa-init`) preservados.
  Resposta atrasada é descartada (versão + `AbortController` + `isCurrent`). Falha mostra aviso com
  "Tentar de novo" sem trocar a URL; sessão vencida cai para carregamento inteiro.
- **Tabela:** Processo, Classe, Comarca, Distribuição; grau, assunto, órgão, partes e o aviso por
  e-mail ficam no detalhe expansível. Painel estreito (container query) vira blocos com rótulo.
- **Modal de cobertura** (`<dialog>`): mapa (contornos de `relatorios/_mapa-ufs`, renderizados e
  reclassificados no próprio partial, sem tocar nos relatórios) e lista pesquisável sincronizados;
  só SP marcável, demais "Indisponível" sem promessa de data. Seleção temporária: Cancelar/Escape
  descartam, Aplicar grava no campo do formulário ou envia o `PATCH`. Foco contido, retorno ao
  botão que abriu; no celular vira folha de uma coluna com rolagem interna.
- **Texto de alcance:** "SP · TJSP · eproc — cobertura parcial"; sem comarca = "Todas as
  localidades do índice eproc/TJSP"; explicação: inclui só a lista pública de distribuição do
  eproc/TJSP nos graus escolhidos, sem e-SAJ, Justiça Federal ou do Trabalho (bate com a
  [ficha do TJSP](../../provedores/tjsp/README.md): o índice diário não é todo o acervo).
- **Celular:** lista e painel em etapas (`data-etapa`), com "Meus radares" para voltar.
- **Criar/editar no desktop:** o formulário ocupa a largura toda (a coluna de radares recolhe via
  `:has(.rd-col-painel[data-modo=formulario])`) e os três filtros ficam lado a lado — numa coluna de
  72% as listas mostravam ~6 opções cada.

**Validação (19/10/2026):** 238 checagens automáticas em Chrome headless da imagem RPA, desktop
1440 e celular 390, claro e escuro: sem rolagem horizontal, nenhum texto < 14 px, Inter, sem
título/KPI, modal (só SP, mapa ↔ lista, Aplicar sem UF bloqueado, busca de UF, foco contido,
Escape devolve foco, Cancelar descarta), menu por teclado, confirmação de exclusão, troca de radar
sem recarregar, Voltar/Avançar, etapas do celular, falha de rede e estados vazios (sem radares, sem
achados, busca sem resultado). Render interno como admin dentro de transação desfeita, sobre linhas
reais do índice; nada gravado, nenhuma chamada paga, nenhum e-mail. Capturas fora do repositório.

## Quantidades no formulário — 19/10/2026

Pedido do Felipe: ver quantos processos há na UF e quantos sobram conforme os filtros são marcados,
com o número entre parênteses ao lado de cada opção.

- **Recorte:** os mesmos 30 dias da prévia (`dia_lista`), para o total do formulário bater com o
  que a prévia mostra depois de salvar. A tela diz isso e mostra a média por dia.
- **Faceta:** cada filtro conta com os OUTROS filtros aplicados e ignora o próprio (dá para comparar
  classes entre si depois de marcar uma). Lista vazia = sem restrição; sem classe, o total aparece
  como "no recorte" e a tela lembra que a classe é obrigatória para salvar.
- **Onde aparece:** total da UF ao lado de "Selecionar cobertura" e na linha de SP do modal; caixa de
  resumo com o total e a média por dia; "(n)" em cada classe, assunto, localidade e grau; total no
  rodapé fixo do formulário. Opções com zero ficam esmaecidas; cada lista se reordena por quantidade
  (marcadas primeiro), menos a lista em que a pessoa acabou de clicar.
- **Carregamento:** esqueleto pulsante nos números e indicador no resumo até a primeira resposta;
  depois, números antigos esmaecidos até chegar o novo. Espera de 300 ms (500 ms no "órgão contém")
  e resposta atrasada descartada. Falha mostra aviso com "Tentar de novo".
- **Custo:** `RadarDistribuicaoService::contagens()` — 6 consultas no nosso banco, ~0,6 s sem cache
  (medido sobre ~249 mil linhas em 30 dias), cache de 10 min por combinação de filtros. R$ 0.

**Validação:** 18 checagens em Chrome headless (desktop 1440 e celular 390, claro e escuro) com
render real como admin e respostas reais do endpoint: carregamento, preenchido (SP 248.662 em 30
dias), marcar "Recuperação Judicial" atualiza total/graus/assuntos/localidades (28), total no modal,
falha. Testes: semântica de faceta e janela, acesso/UF inválida, placeholders na tela.

## Transições e carregamento sob demanda — 19/10/2026

Pedido do Felipe ("transição suave e bonita", "com lazy loading").

- **Transições** (View Transitions do navegador, só durante a troca via `html[data-rd-vt]`): trocar
  de radar = painel apaga e o novo sobe de leve; aba/página = só os resultados deslizam no sentido
  (Novos → Prévia e próxima página pela direita, volta pela esquerda); abrir/fechar o formulário no
  desktop = lista sai pela esquerda e o painel se estica sem distorcer o texto; celular = lista →
  radar entra pela direita, "Meus radares" volta pela esquerda. Modal entra/sai com fade e escala
  (folha que sobe no celular), menu/detalhe/resumo com microanimação. Sem suporte ou com "reduzir
  movimento": troca direta.
- **Pré-carga:** hover/foco num link do radar já busca o painel (`X-SPA-Prefetch`, 20 s, uso único);
  o clique não busca de novo. O evento para na raiz para o núcleo do SPA não buscar em dobro.
- **Esqueleto:** depois de 120 ms sem resposta, esqueleto no painel (outro radar/formulário) ou só nos
  resultados (aba, página, busca); no celular, spinner no item tocado.
- **Mapa sob demanda:** o SVG (~70 KB) saiu da página; vem na 1ª abertura do modal (rota `mapa`,
  cache do navegador, uma busca por documento), com esqueleto. Falhou: a lista do modal é completa.
- **Listas de opções:** 40 por vez, "Carregando mais…" ao rolar até o fim, marcadas sempre à vista;
  a busca da lista procura em todas. `content-visibility: auto` nas opções.
- **Contagem em andamento:** as listas cujos números vão mudar (não a clicada) mostram spinner no
  cabeçalho e números pulsando. A caixa grande do total saiu (pedido do Felipe); o total ficou no
  rodapé fixo, com spinner e "Tentar de novo".

**Validação:** 35 checagens em Chrome headless, claro e escuro, desktop e celular: pré-carga 1×
sem busca repetida no clique, tipo de transição certo em cada troca e atributo removido no fim,
esqueleto só nos resultados com rede lenta, mapa com esqueleto e buscado 1× em duas aberturas,
listas 40 → 80 ao rolar, busca em todas as opções, spinners só nas listas certas, celular avança e
volta, "reduzir movimento" sem transição. 26 testes Pest.

## Gaps / Plano de fases

- [x] Fase 1 — radar por tema e região, só admin, com prévia, e-mail, alerta, CSV, pausar/excluir (19/10/2026).
- [x] Fase 1b — tela em duas colunas, modal de cobertura, edição de filtros e busca no histórico (19/10/2026).
- [ ] Fase 2 — teste real com admin: criar radar, acompanhar uma coleta, conferir e-mail e alerta, medir ruído.
- [ ] Fase 3 — filtro para separar **ação originária de incidente** (ex.: "sem polo passivo"): em
  "Recuperação Judicial" ~1/3 são habilitações e classificações de crédito.
- [ ] Fase 4 — decidir preço/plano e liberar para cliente (`liberadoPara()` é o único gate).
- [ ] WhatsApp como canal do aviso (padrão `WhatsappChannel` das outras notificações).
- [x] Base EF do eproc (Fazenda Pública, Jefaz, RPV, precatório, acidente do trabalho): entra no índice desde 20/10/2026, retroativo desde 01/07 — ver [índice](../monitoramento-processos/eproc-distribuicao-tjsp.md#base-ef--fazenda-pública-e-execução-fiscal-20102026).
- [ ] Ampliar cobertura: e-SAJ do TJSP e outros tribunais — ver [viabilidade.md](viabilidade.md).
- [ ] Inicial e anexos — depende de acesso documental ao eproc; ver [viabilidade.md](viabilidade.md).

## Testes

- 2026-10-20 — Índice passou a coletar a base EF (Fazenda Pública/execução fiscal) do eproc; o radar enxerga as varas da Fazenda e Jefaz sem mudança própria.
`docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Monitoramento/RadarDistribuicaoTest.php'`
— 26 testes. Desde a tela nova (19/10/2026), além dos abaixo: cobertura obrigatória e UF indisponível
recusada (inclusive manual); edição vale para a próxima varredura, sem achado retroativo e sem
reavisar; trocar só o nome não move `desde`; editar/cobertura só do dono e só de admin; busca acha
item da página 2 por parte e por número; prévia marca "No radar"/"Só na prévia" sem avisar; CSV da
prévia com busca; fragmento AJAX com etapa e seleção. Rodaram verdes junto (84 no total)
`IndiceDistribuicaoTjspTest`, `ConferenciaParteDistribuicaoTest`, `AlertasVerticaisTest`,
`ProcessosTelaTest` e `VerticalDoEmailTest`. Os 13 originais: tema/região/antes da criação; sem duplicar nem reavisar; um aviso com N processos + alerta
`baixa`; assunto/órgão/grau; não-admin não varre; pausado não varre; prévia de 30 dias; tela 404
para não-admin; cadastro com classe obrigatória; ficha só do dono; CSV; pausar/excluir; e-mail
renderiza com partes e link. Junto rodaram verdes `IndiceDistribuicaoTjspTest`,
`ConferenciaParteDistribuicaoTest`, `AlertasVerticaisTest`, `VerticalDoEmailTest`,
`SidebarSaldoTest` e `ProcessosTelaTest`. `SidebarTest` tinha 6 falhas **anteriores** (item Tarefas
na sidebar sem o teste atualizado), sem relação com o radar.

**Validação visual (19/10/2026):** índice, ficha e e-mail em claro/escuro, desktop 1366 e celular
390, sem rolagem horizontal da página. Receita: render interno como admin dentro de transação
desfeita (nada gravado em prod) + Chrome headless da imagem RPA. No celular a tabela vira blocos
com rótulo (`data-rotulo`).

**Roteiro manual (Fase 2):** entrar como admin → Processos → Radar → criar radar (ex.: classe
"Recuperação Judicial", região vazia) → conferir a prévia → depois da próxima coleta, ver
"Processos novos", o e-mail e o sino → exportar CSV → pausar e reativar.

## Decisões já tomadas

- **2026-10-19 — Só admin no teste.** Gate único `RadarDistribuicaoService::liberadoPara()` (`is_admin`
  do ator) na tela (404 para os demais), na aba e na varredura. Sem config/env: abrir é mudar o método.
- **2026-10-19 — Só o novo vira aviso.** `distribuido_em >= desde`; o passado aparece só na prévia
  (mesma lógica da vigilância de não transformar histórico em "processo novo").
- **2026-10-19 — R$ 0.** Leitura no nosso banco, sem chamada à origem; preço fica para a liberação.
- **2026-10-19 — Alerta com severidade `baixa`.** O e-mail próprio já leva a lista; com média/alta a
  central mandaria um segundo e-mail genérico do mesmo achado.
- **2026-10-19 — Um aviso por radar por coleta**, não um por processo: radar amplo acha centenas por dia.
- **2026-10-19 — Diretório próprio em `produtos/`** (pedido do Felipe): é produto vendável, não
  sub-tema do monitoramento.
- **2026-10-19 — Editar vale para a frente.** Filtro ou cobertura alterados movem `desde` para o
  momento da gravação; sem varredura retroativa (seria "processo novo" que já era velho) e sem
  reenvio de aviso. Nome não conta como filtro.
- **2026-10-19 — Cobertura é uma constante, não um modelo.** Com uma UF só, `COBERTURAS` no serviço
  basta; o radar continua guardando `tribunal`. UF nova entra lá quando houver índice coletado.

## Decisões em aberto

- Preço e em qual plano entra (cota? add-on?).
- Quando e para quem liberar (o cliente do pedido primeiro?).
- Se o filtro de incidente vira padrão para classes de procedimento especial.
- Se vale perseguir inicial/anexos (credencial de advogado do cliente) — ver [viabilidade.md](viabilidade.md).

## Log de progresso

- 2026-11-26 — Radar passa a morar só dentro do grupo Processos da sidebar (sem item solto nem aba).
- 2026-10-19 — Transições de tela, pré-carga no hover, esqueletos, mapa e opções das listas sob demanda, spinner nas listas em atualização; caixa do total removida (total no rodapé); 26 testes.
- 2026-10-19 — Formulário em largura total no desktop (lista de radares recolhe, "Meus radares" volta) e Classe · Assunto · Localidade lado a lado, alinhadas por subgrid, listas de até 380 px; 2 colunas em 1024, empilhado no celular.
- 2026-10-19 — Quantidades no formulário: total da UF, total com os filtros e "(n)" por opção no recorte de 30 dias, com carregamento e reordenação por quantidade; 25 testes.
- 2026-10-19 — Item Radar na sidebar (Jurídico, depois de Vigilância) e no Ctrl+K, com o mesmo gate da tela.
- 2026-10-19 — Tela refeita em duas colunas (lista + painel), modal de cobertura só SP, edição de filtros (`PUT`) e cobertura (`PATCH`) por dono, busca no histórico inteiro, CSV da aba; 22 testes; validação claro/escuro desktop/celular.
- 2026-10-19 — Doc promovido a diretório próprio `produtos/radar-distribuicao/` com `viabilidade.md`.
- 2026-10-19 — Radar no ar só para admin (commit `09c36a31`): tabelas em prod, aba Radar, varredura após cada coleta, e-mail + alerta, prévia de 30 dias e CSV; 13 testes; tela conferida em claro/escuro, desktop/celular.
