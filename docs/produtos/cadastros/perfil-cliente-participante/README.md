---
status: em-andamento
atualizado: 2026-10-19
owner: OficialData
tags: [produtos, cadastros, perfil-cliente-participante]
---

# Enriquecimento dos perfis Cliente / Participante — sessão 2026-06-25→29

## Retorno às fichas pelo SPA — 19/10/2026

- [x] Listas de clientes/participantes e fichas declaram seus inicializadores no DOM. Guardas ficam em propriedades dos nós, sem viajar no HTML do histórico; seleção e modais são religados mesmo em snapshots sem scripts.
- [x] Assinatura lê o ID da ficha restaurada, evitando capturar outro participante visitado. Respostas de assinatura/exclusão e recargas agendadas deixam de agir quando a ficha já saiu do DOM.

Log: 2026-10-19 — Corrigidos controles após lista → ficha → Voltar/Avançar e troca de abas; regressão `tests/Frontend/perfis-spa.test.mjs` com Blade/bundle reais, dados sintéticos e rede interceptada em 1440/390 px, claro/escuro. Cobre seleção persistida, modais, snapshots atualizados por `spa:conteudo-atualizado`, submissão única, ID após visitar outro participante e recarga agendada após sair da ficha; nenhuma escrita em produção. Contraprova temporária com marca serializada e sem os inicializadores declarados reproduz seleção quebrada após Voltar. Revisão visual em Chromium headless, sem aparelho físico.

## Perfil canônico do participante — 19/10/2026

- [x] Cabeçalho identifica explicitamente **Perfil do participante** ou **Perfil do cliente** acima do nome, com tipografia destacada e persistência em todas as abas. A distinção não depende apenas do badge ou de cor.

Log: 2026-10-19 — Tipo explícito confirmado em 25 páginas renderizadas e 16 cenários Chromium PF/PJ em 1440/390 px claro/escuro, incluindo troca de abas, tema, foco, relatório e ausência de overflow. Evidências em `assets-privados/perfil-tipo-explicito-20261019/`; dados sintéticos, rede interceptada, sem aparelho físico.

- [x] Cliente e participante compartilham cabeçalho, abas, conteúdo executivo e agora os componentes `perfil.editar` e `perfil.origem`. Editar cadastro é a primeira ação, com o mesmo destaque para PF/PJ; Nova consulta e controles de assinatura conservam as condições anteriores. Origem passa ao mesmo detalhe antes das ações, sem duplicação nos indicadores operacionais; arquivo, vínculo e informação de reatribuição preservados. Origem Investigação usa texto próprio.
- [x] Cards mantêm tamanho conforme conteúdo após o desfazer solicitado. Colaboração continua restrita às origens aceitas por `ColaboracaoService::ORIGENS`; participante ainda não é uma delas, portanto não recebe atalhos inválidos.

Log: 2026-10-19 — Perfil do participante alinhado aos componentes canônicos do cliente; regressão `PerfilExecutivoTest` em banco exclusivo: 14 testes/71 asserções. Chromium: 36 cenários aprovados em 1440/390/320 px claro/escuro, clientes/participantes PF/PJ, edição primária, origem, condições de assinatura, relatório/Escape, alternância de tema, foco, contraste e ida/volta SPA. Evidências em `assets-privados/perfil-participante-canonico-20261019/`, fixtures renderizadas e rede interceptada, sem consultas externas; navegador headless, sem aparelho físico.

Log: 2026-10-19 — Ajuste de dimensões fixas de Fontes e Dados cadastrais desfeito por solicitação do usuário; restaurados os tamanhos conforme o conteúdo. Identificação constante nas abas preservada.

## Identificação constante nas abas — 19/10/2026

- [x] Visão geral, Cadastro, Consultas, Fiscal e Histórico mantêm o mesmo cabeçalho: avatar, nome, PF/PJ, Cliente/Participante, estado ativo do cliente e CPF/CNPJ formatado. Consultas deixa de substituir a identificação por um título; “Todas as consultas” identifica apenas o conteúdo abaixo das abas. Ações e navegação permanecem iguais entre as seções.

Log: 2026-10-19 — Cabeçalho compartilhado corrigido; 25 fichas renderizadas confirmam identidade igual nas cinco seções; 24 cenários Chromium de clientes/participantes PF/PJ em 1440/390/320 px claro/escuro aprovados, incluindo ida/volta SPA, relatório, tema, foco e contraste mínimo 4,79:1. Evidências em `assets-privados/perfil-identidade-20261019/`, com dados sintéticos e sem consultas externas; navegador headless, sem aparelho físico.

## Quantidade de participantes no botão — 19/10/2026

- [x] Ações do cliente exibem **Participantes (N)** com contagem dos vínculos da própria conta. Com zero, o botão permanece visível, nativamente desabilitado, com aparência atenuada, borda tracejada e sem link.
- [x] Acesso direto a `/app/participantes?cliente={id}` e `/app/cliente/{id}/participantes` retorna 404 quando não há vínculos ou o cliente não pertence ao usuário. Filtros adicionais sem resultados continuam permitidos quando o cliente possui participantes.

Log: 2026-10-19 — Contagem e bloqueio solicitados pelo usuário; 15 testes/79 asserções aprovados, Pint e Blade válidos; oito cenários Chromium em desktop/celular claro/escuro. Evidências: `assets-privados/perfil-executivo-20261018/participantes-contagem/`.

## Perfil executivo e todas as consultas — 18/10/2026

Estado vigente das fichas de **cliente e participante**, após aprovação das duas imagens:

- [x] Visão geral: identidade, navegação por seções, pontos de atenção e score, tabela compacta **Fontes**, cadastro resumido, últimas consultas e gráfico de movimentação. Inter, ações existentes e relatório no cabeçalho; no celular, ação fixa com espaço para foco e conteúdo.
- [x] Tela separada **Todas as consultas**, acessada por `?secao=consultas` na própria rota do perfil: abas superiores **Visão geral, Cadastro, Consultas, Fiscal e Histórico**, cards compactos em três colunas, busca, situação, período e paginação de 12 execuções por fonte. A navegação permanece no topo em todas as seções, com rolagem horizontal no celular; Fiscal conserva sua condição de disponibilidade de dados. Execuções repetidas continuam no histórico; nenhuma consulta paga é disparada ao abrir ou filtrar a ficha.
- [x] `?secao=cadastro`, `?secao=fiscal` e `?secao=historico` conservam cadastro completo/QSA/CNAEs, composição de score, notas, consolidado e histórico CNPJ + Clearance. `Minha empresa` conserva o fluxo anterior; não estender este redesign implicitamente a ela.
- [x] Leitura por documento e dono do lote em `PerfilExecutivoService`; classificação, marca e comprovante vêm de `ResultadoDetalhePresenter`. Resumo seleciona o último retorno por fonte **e parâmetros**; cada execução conserva sua própria data. Projeção/registro sem data de consulta não herda a data de outro lote. Erro sem resposta e fonte de dados sem avaliação não afirmam ausência de pendências.
- [x] Gráfico usa os 12 meses encerrados no último mês **do acervo**, com período explícito e tabela acessível; cliente reutiliza a união EFD/XML deduplicada, participante reutiliza o predicado de dedup do BI. Sem números ou retornos ilustrativos em produção.
- [x] Origem de importação, colaboração, manutenção e assinatura do participante conservadas após o conteúdo principal. Corrigida a contagem de participantes no JSON de cliente, que referenciava variável não definida.

Artefatos: `resources/views/components/perfil/`, `resources/views/autenticado/perfis/_executivo*.blade.php`, `public/css/perfil-executivo.css` e `app/Services/Perfis/PerfilExecutivoService.php`. Controllers de cliente/participante fornecem o mesmo contrato; relatório continua no modal e nas rotas anteriores.

Validação: **36 testes / 241 asserções**, incluindo CPF, espelho, propriedade, histórico, origem, fonte por UF, cadastro reaproveitado e fuso de São Paulo sem alterar UTC persistido. **56 cenários Chromium**: 48 em 1440/390/320 px e oito em 1024/768 px, nos dois temas, com contraste amostrado ≥4,79:1, fonte ≥14 px, relatório/Escape, tabela acessível do gráfico, navegação e retorno por SPA; mais oito capturas do conteúdo real do cliente 520 em leitura. Em 320 px e tablet, controles do cabeçalho fazem reflow com CSS restrito à presença do perfil, preservando as áreas de toque. Build, Pint e compilação Blade aprovados.

Fixtures e testes em `tests/Frontend/fixtures/perfil-executivo.php`, `tests/Browser/perfil-executivo.mjs` e `tests/Feature/Perfis/PerfilExecutivoTest.php`; banco exclusivo `oficialdata_test_perfil_exec_20261018`, com rede bloqueada e transação de fixture revertida. A execução usa XML temporário derivado do `phpunit.xml`, forçando esse banco e `VIEW_COMPILED_PATH=/tmp/perfil-exec-views`; fixtures e RefreshDatabase não devem executar simultaneamente no mesmo banco. Evidências em `assets-privados/perfil-executivo-20261018/`. Limite: navegador headless, sem aparelho físico.

**Divergências históricas verificadas:** o antigo contrato de composição exclusivamente vertical foi substituído para estas duas fichas pela aprovação de 18/10; a origem de importação do cliente, descrita abaixo como entregue mas ausente da view anterior, foi restaurada em um detalhe próprio. As seções antigas abaixo são histórico, não o contrato visual atual.

Log: 2026-10-18 — Visão geral e tela de consultas implementadas conforme imagens aprovadas; leitura por fonte, navegação, filtros e ações preservados, com validação visual nos dois temas e regressões em banco isolado.

Log: 2026-10-18 — Por preferência do usuário, navegação das seções unificada no topo; removido o índice lateral local da tela de consultas. Validados 30 cenários Chromium (1440/1024/768/390/320 px, claro/escuro): abas visíveis, seleção ativa, navegação SPA, contraste, foco, relatório e ausência de overflow. Blade compilado; evidências em `assets-privados/perfil-executivo-20261018/navegacao-superior/`.

## Leitura dos PDFs — 14/10/2026

- [x] Dossiê segue a visão ativa: advogado/imobiliária sem EFD; contador só mostra movimentações/infográficos/impostos quando há notas. Certidões e detalhamento preservados; botão compartilhado “Gerar relatório”.

Log: 14/10/2026 — Condição validada no bloco compartilhado e nos PDFs de cliente/participante; botão/modal revistos em desktop/celular claro/escuro. [Evidências e limites](../../consulta-cnpj/resultado-mesa-editorial.md#prévia-do-documento-e-perfil-automático--14102026).

- [x] Dossiês e listas PDF: classificação/volume primeiro, fonte/data próximas do retorno e índices com CPF/CNPJ sem quebra. [Inventário, evidências e limites](../../relatorios-pdf/pdf-executivo-redesign.md#revisão-integral-de-leitura--14102026).

Log: 14/10/2026 — Revisão PDF validada com exemplos renderizados locais; sem chamadas pagas ou substituição de documentos arquivados.


> Histórico do cockpit anterior: [`cockpit-vertical-consistente.md`](cockpit-vertical-consistente.md). Para cliente/participante, prevalece a seção de 18/10/2026 acima.

> **Doc local, fora do git.** Registro completo da sessão para retomar após `/clear`.
> **TUDO no working tree, NÃO commitado** (decisão "opção A": push/commit é do usuário).
> Branch: `feat/pdf-padrao-danfe`. Host = PRODUÇÃO (edições refletem ao vivo).

## Documentos neste diretório

> Índice gerado em 2026-08-15 — estes arquivos existiam sem estar linkados de lugar nenhum.
> Título e status vêm do próprio arquivo.

| Status | Doc | Assunto |
|---|---|---|
| ✅ `concluido` | [`identidade-exclusiva.md`](identidade-exclusiva.md) | Identidade exclusiva entre Cliente e Participante |
| ✅ `concluido` | [`origem-e-risco-cpf.md`](origem-e-risco-cpf.md) | Origem derivada e risco de crédito para CPF |
| ✅ `concluido` | [`manchete-e-gavetas.md`](manchete-e-gavetas.md) | Perfil responde no topo e os blocos de prova abrem sob demanda (9.698px → 2.131px) |

## ⚠️ Antes de commitar (importante)

`participante.blade.php` e `ClienteFiscalResumoService.php` têm **WIP de outra sessão**
misturado no working tree (região "Histórico de Consultas" do participante; `top_cfops`/
`cfopsContra` no service). **Não varrer com `git add <arquivo>` cego** — usar staging
seletivo, ou commitar só os arquivos 100% desta sessão. `git add -p` é interativo
(bloqueado no harness) — o push/commit é manual do usuário.

## Navegação de participantes (2026-09-30)

- [x] Botão **Participantes** nas ações da ficha do cliente abre a rota existente `/app/participantes?cliente={id}`. A lista geral saiu da sidebar, mas continua por URL e Ctrl+K.
- Log: 2026-09-30 — entrada contextual para participantes preservando o filtro por cliente.

## Estado — reconferido em 2026-08-15: **entregue pela metade**

> 🔴 O "ENTREGUE (working tree)" desta seção não sobreviveu ao tempo. O trabalho estava **só no
> working tree, sem commit** (decisão registrada acima), e a maior parte **não chegou ao código
> atual**. Nada disto é dedução — cada linha foi procurada no repositório em 2026-08-15:
>
> | Entrega da sessão | Hoje |
> |---|---|
> | §2 painel "Principais Negociantes" (service, partial, 5 testes) | ❌ **não existe** — nem o service, nem a view, nem os testes. Único vestígio: um comentário no `MinhaEmpresaController` |
> | `ResumoFiscalService::aRecolherAgregado` (§ apuração) | ❌ **não existe** |
> | `ClienteFiscalResumoService` com `$todosRelacionamentos` | ✅ **existe** (`:28`) |
> | §4 atalho "Ver resultado da importação" nos dois perfis | ✅ **existe** em `clientes/show.blade.php` e `monitoramento/participante.blade.php`; rotas `app.importacao.{efd,xml}.detalhes` registradas |
>
> Os 8 arquivos de teste citados no fim do doc **não existem** — a "suíte verde de ~24 casos" não é
> reproduzível. Ler as seções 1–3 como **desenho**; a 4 como entrega.

## 4. Atalho para a importação de origem

- A célula **Origem** dos perfis de Cliente e Participante exibe o arquivo que introduziu o
  cadastro e um link rápido **"Ver resultado da importação"**.
- EFD aponta para `app.importacao.efd.detalhes`; XML aponta para
  `app.importacao.xml.detalhes`. Ambos usam `data-link` e permanecem dentro da SPA.
- Participante prioriza as FKs explícitas `importacao_efd_id`/`importacao_xml_id` e mantém o
  fallback por nota EFD para acervos antigos.
- Cliente usa a primeira importação vinculada por `user_id + cliente_id`; cadastro manual sem
  importação continua sem link.
- 2026-07-13 — Atalho implementado nos dois perfis, sem acionar consulta ou enriquecimento.

## 5. Perfil do participante — compactação de Estatísticas e Saldo

- O card lateral **Saldo** foi removido; saldo global continua disponível na tela própria `/app/saldo`.
- **Estatísticas** virou a faixa horizontal **Resumo Operacional**, dentro do bloco superior e no
  padrão DANFE: Consultas, Com sucesso, Com erro, Valor utilizado e Notas fiscais.
- Valores permanecem neutros; cor contextual aparece só no pequeno marcador em hex inline.
- O perfil fica sempre em largura total. Quando existe **Assinatura Ativa**, seus controles de
  pausa/reativação/cancelamento aparecem em uma seção própria no mesmo fluxo vertical.
- 2026-07-13 — Dois cards laterais removidos e conteúdo principal liberado.

## 6. Perfil do participante — snapshot consolidado das consultas

- A ficha não lê mais somente o `consulta_resultados` mais recente para montar certidões e
  Score. Uma consulta posterior de plano parcial (por exemplo, Gratuito só com cadastro) não
  pode esconder as certidões trazidas anteriormente por Compliance.
- O resultado mais recente continua fornecendo data, lote e campos que ele efetivamente
  atualizou; as fontes ausentes são completadas por `participante_scores.dados_consultados`,
  projeção canônica acumulada pelo `RiskScoreService`.
- `consultas_realizadas` também passa a acumular sem duplicação entre consultas, mantendo a
  coerência de blocos como SINTEGRA e QSA.
- O cabeçalho da ficha agora explicita **Dados Consolidados das Consultas** e identifica o
  **Último lote**, evitando atribuir todas as fontes ao plano da última execução.
- Regressão real coberta: participante 1520 possuía certidões no lote 215, mas o lote Gratuito
  217 era escolhido isoladamente e deixava o perfil apenas com a situação cadastral.
- 2026-07-13 — Leitura consolidada implementada no perfil, sem alterar resultados brutos.

## 7. Perfil do participante — certidões e SINTEGRA unificados

- A seção artesanal que mostrava apenas Federal, Estadual, FGTS e CNDT foi substituída pelo
  presenter canônico de Consultas, no padrão DANFE profissional compartilhado.
- A ficha passa a agrupar as seis fontes consultáveis: CND Federal, Estadual, Municipal, CRF
  FGTS, CNDT e SINTEGRA. SINTEGRA é cadastro estadual, não certidão de regularidade, mas fica no
  mesmo painel de fontes fiscais com situação, IE, UF, regime, mensagem e comprovante.
- Cada fonte usa a classificação canônica de status e exibe o link **Ver comprovante** quando o
  retorno possuir documento. O bloco SINTEGRA antigo, isolado e com chave de IE incompatível,
  foi removido para não duplicar informação.
- 2026-07-13 — Fontes fiscais consolidadas em cards responsivos de duas colunas.

## 8. Histórico unificado de consultas CNPJ + Clearance

- Cliente e Participante agora encerram a ficha com o mesmo card de últimas consultas do CNPJ.
- A leitura reúne Consulta CNPJ e snapshots NF-e/CT-e, identifica o papel do CNPJ no documento e
  mantém isolamento por usuário.
- O perfil de Cliente perdeu os cards laterais redundantes e passou a usar largura total.
- No Clearance completo, a investigação cadastral/CND/SINTEGRA da contraparte continua usando o
  pipeline canônico; o histórico mostra tanto o documento verificado quanto a Consulta CNPJ que
  atualizou as certidões.
- Detalhes e testes: [`historico-consultas-clearance.md`](historico-consultas-clearance.md).
- 2026-07-14 — Entregue com 30 testes / 125 assertions.

## 9. Ações responsivas dos perfis

- Cliente e Participante usam a mesma barra de ações antes do fluxo cadastral. No participante,
  ela vem após o resumo operacional; no cliente, vem diretamente após o cabeçalho. No celular,
  cada ação ocupa a largura disponível; em telas intermediárias, formam duas colunas; no desktop
  largo, uma fila compacta.
- A ação primária recebe o navy da marca. Edição, exportação, assinatura e retorno conservam
  hierarquia secundária conforme o contexto.
- Excluir cliente é permanente e fica numa faixa própria, separada das ações de continuidade.
  IDs, modais de exportação e hooks de JavaScript anteriores foram preservados.
- 2026-08-31 — Aplicado com o componente compartilhado `<x-proximos-passos>`.
- 2026-08-31 — Removida do perfil do cliente a faixa inicial de quatro KPIs (participantes, notas,
  localização e origem); esses dados permanecem nas seções específicas do perfil quando aplicáveis.

---

## 1. Layout dos perfis + KPIs DANFE + fix "Valor gasto"

**Problema:** barra lateral esparsa (estatísticas/saldo no participante; situação/metadados
no cliente) espremia os dados em 2/3 da largura.

**Feito:**
- `monitoramento/participante.blade.php` e `clientes/show.blade.php`: sidebar → **faixa
  horizontal no topo** (cells DANFE: swatch hex `w-2 h-2` + valor `font-mono` + accent
  `border-b-2`). Conteúdo principal vira **largura total**.
- Participante: a composição lateral foi removida por completo; a assinatura ativa participa do
  mesmo fluxo vertical e não altera a largura dos demais blocos.
- KPIs restilizados no padrão DANFE (sem cor vibrante no valor — regra do design system;
  cor vai no swatch/accent).

**Bug "Valor gasto" não atualizava** (`ParticipanteController::show`): só somava
`MonitoramentoConsulta.creditos_cobrados` (sistema **legado**, vazio pós-cutover 2026-06-07).
Fix: somar o valor cobrado no lote atribuído por participante, dividido por `total_participantes`.

---

## 2. Painel "Principais Negociantes" (contrapartes + risco)

> 🔴 **NÃO CONSTRUÍDO — conferido em 2026-08-15.** Esta seção inteira descreve um desenho, não o
> código. Não existem `NegociantesRiscoService`, `_negociantes-perfil.blade.php`, rota ou migration;
> a única ocorrência da palavra no repositório é um comentário no `MinhaEmpresaController`. Os oito
> arquivos citados abaixo e no §fim também não existem — inclusive os testes.
>
> O painel de contrapartes segue existindo **só** no resultado da consulta (partial
> `relacionamento-fiscal`). O desenho completo, com o racional do badge de risco por contraparte,
> está em [`../perfil-negociantes.md`](../perfil-negociantes.md) (`status: pendente`).

Trazido do resultado da consulta (`relacionamento-fiscal`) para os perfis, polido, com
badge de risco por contraparte + ação inline.

**Modelagem:**
- `ClienteFiscalResumoService::paraClientes(...)` → `relacionamentos` = participantes
  (contrapartes externas). Adicionado **`participante_id`** e **`documento`** em cada linha
  (+ flag `bool $todosRelacionamentos = false` para uncap; perfil passa `true`, consulta
  mantém cap 30).
- `ParticipanteFiscalResumoService` → `relacionamentos` = empresas próprias (badge
  `[PRÓPRIA]`, sem risco externo).
- `participante_scores` **não é morph**: colunas `participante_id`/`cliente_id` separadas
  (unique cada). `classificacao` ∈ {baixo, medio, alto, critico, nao_avaliado};
  `dados_consultados` (jsonb) guarda o snapshot pro resumo de certidão.

**Novos componentes:**
- `app/Services/Consultas/NegociantesRiscoService.php`:
  - `enriquecer(array $rels, int $userId): array` — 1 query em `participante_scores`,
    adiciona `['risco' => {consultado, classificacao, score_total, badge_hex, badge_label,
    certidao_resumo}]` por contraparte. Sem score → "Não consultado".
  - **`badge_hex` mapeado para hex DANFE** (`HEX_RISCO`: baixo #047857, medio #b45309,
    alto #c2410c, critico #b91c1c) — NÃO usar `ParticipanteScore::classificacao_cor` (devolve
    keyword CSS 'yellow' ilegível).
  - `certidao_resumo` = 1ª certidão irregular em `dados_consultados` via `CertidaoBadge`
    (cnd_federal/cnd_estadual/cndt/fgts → "CND Federal irregular").
- `resources/views/autenticado/partials/_negociantes-perfil.blade.php` (compartilhado
  cliente/participante via `$modo`).
- Modal "Consultar" inline em `clientes/show.blade.php` (reusa `POST /app/consulta/
  calcular-custo` + `POST /app/consulta/executar` → `redirect_url` → lote no histórico;
  **motor de cobrança intocado**).

**Ordem:** maior volume → menor (service já ordena por volume desc). Hierarquia por risco
foi **descartada** a pedido do usuário.

**Realce:** barra fina neutra `border-l-[3px] #334155` (não amarelo — amarelo colidia com
"médio risco" e poluía). Acende só em risco real OU não-consultado de alto volume (≥60% do maior).

**Melhorias finais (1+2+3+5):**
- **Resumo de exposição** (faixa topo, cliente): Contrapartes · Não consultadas (n+%) ·
  Irregulares · **Compras em risco R$** (compras de fornecedor irregular/cego).
- **Concentração %** por linha (barra + "% do volume").
- **Filtros + busca** client-side: Papel · Risco · Busca por nome/CNPJ. Filtro + paginação
  integrados (filtra → pagina 10/página, sem reload, sem scroll-to-top).
- **Split entrada/saída** por linha (↓ compras / ↑ vendas).
- CNPJ visível (mascarado) + **nome clicável** → `/app/participante/{id}` (drill-down).
- Legenda de cores do selo (cliente).

Paginação: todas as linhas no DOM, JS mostra 10 por vez; botões type=button (sem `<a>`),
sem reload/scroll. IIFE inline (re-executa no SPA).

---

## 3. Card "Movimentação & Análise Fiscal" (perfil cliente)

Espelha o "Movimentações" do participante, **dado já existia** (`ClienteMovimentacaoService`,
commit c95e1ff).

**Wiring em `DashboardController::clienteDetalhes`:**
- `$movimentacao = ClienteMovimentacaoService::kpisEResumoParaPreview($cliente)` (kpis +
  por_competencia + por_cfop).
- `$apuracaoPorComp` = imposto apurado **por competência** (ver abaixo).

**View (`clientes/show.blade.php`):**
- **KPI strip**: Faturamento (saídas) · Compras (entradas) · Nº notas · Ticket médio.
- **Gráfico mensal** entradas × saídas por competência (ApexCharts bar; `#chart-mov-cliente`;
  retry-load + cleanup SPA). **Precisou adicionar `<script src="/js/apexcharts.min.js">`** —
  a página do cliente não carregava o ApexCharts (só o participante carregava, no próprio view).
- **Gráfico "Imposto apurado por competência"** (`#chart-apuracao-cliente`, stacked
  ICMS/PIS/COFINS).
- Top produtos/CFOP migraram pra dentro do card.

**Decisão tributária crítica (repensada com o usuário):**
- ❌ Removido "Tributos destacados nas notas" — `impostos()` somava ICMS/PIS/COFINS de
  entradas+saídas sem separar (mistura **débito de saída com crédito de entrada** →
  incoerente; regime-cego pra Simples).
- ❌ Removido "Total apurado a recolher" (soma lifetime de competências) — somava meses
  **vencidos/pagos** como se fosse dívida em aberto → alarmista/falso.
- ✅ Substituído por **gráfico por competência** (1 mês por barra, declarado/histórico),
  caption *"valor declarado nos SPED em cada mês; cada competência vence no seu mês; não é
  saldo em aberto"*, + link "Apuração completa → Resumo Fiscal".

**Novo método** `ResumoFiscalService::aRecolherAgregado(uid, cid, comp): {icms,pis,cofins}`
— reusa o `agregarPorFamilia` validado (E116/E250→ICMS, M200→PIS, M600→COFINS) sobre
`getARecolherData(...)['linhas']`. Controller chama por competência (competências vêm de
`efd_notas.data_emissao` distinct 'YYYY-MM').

---

## Arquivos tocados (working tree, NÃO commitados — e perdidos)

**Novos — nenhum destes existe hoje (conferido em 2026-08-15):**
- ~~`app/Services/Consultas/NegociantesRiscoService.php`~~
- ~~`resources/views/autenticado/partials/_negociantes-perfil.blade.php`~~
- ~~`tests/Feature/ClienteFiscalResumoNegocianteTest.php`~~
- ~~`tests/Feature/NegociantesRiscoServiceTest.php`~~
- ~~`tests/Feature/PerfilNegociantesParticipanteTest.php`~~
- ~~`tests/Feature/PerfilNegociantesClienteTest.php`~~
- ~~`tests/Feature/PerfilNegociantesInlineBotaoTest.php`~~
- ~~`tests/Feature/PerfilClienteMovimentacaoTest.php`~~

> 📌 **A lição, para a próxima sessão:** trabalho que fica só no working tree de um host
> compartilhado com outras sessões desaparece sem aviso. Esta é a evidência — um doc que declarava
> "ENTREGUE, suíte verde" para 8 arquivos que ninguém commitou.

**Editados:**
- `app/Http/Controllers/Dashboard/ParticipanteController.php` (valor gasto + negociantes participante)
- `app/Http/Controllers/Dashboard/DashboardController.php` (`clienteDetalhes`: negociantes + movimentação + apuração)
- `app/Services/Consultas/ClienteFiscalResumoService.php` (participante_id, documento, todosRelacionamentos) ⚠️ tem WIP alheio
- `app/Services/ResumoFiscalService.php` (`aRecolherAgregado`)
- `resources/views/autenticado/monitoramento/participante.blade.php` (layout, KPIs, negociantes) ⚠️ tem WIP alheio
- `resources/views/autenticado/clientes/show.blade.php` (layout, KPIs, negociantes, modal consultar, card movimentação, 2 charts)

Spec do painel de negociantes: [`../perfil-negociantes.md`](../perfil-negociantes.md)
(o antigo `docs/perfil-negociantes/README.md` virou esse arquivo na reorganização de 2026-08-15;
o plano `docs/superpowers/plans/2026-06-26-perfil-negociantes.md` foi para `_arquivo/`).

---

## Gotchas / lições (reusáveis)

1. **Texto literal `@`-diretiva em comentário Blade quebra o compile.** Um `{{-- ... @php
   ... @endphp ... --}}` faz o regex de bloco do Blade casar do 1º `@php(` real até o
   `@endphp` do comentário → vaza diretivas no PHP compilado ("unexpected @"). **E
   `Blade::compileString` NÃO pega** (só valida compilação Blade, não o PHP gerado). Validar
   com `php -l` no compilado: `Blade::compileString(file)` → arquivo → `php -l`.
2. **ApexCharts não é global** — cada view carrega seu `<script src="/js/apexcharts.min.js">`.
3. **Apuração EFD não tem coluna `competencia`** — usa `scopePeriodo(dt_ini, dt_fim)`;
   competência (YYYY-MM) deriva de `efd_notas.data_emissao` (`TO_CHAR(... ,'YYYY-MM')`).
4. **`ResumoFiscalService::getARecolherData` retorna estrutura** `{tem_icms, tem_contribuicoes,
   linhas, total}`, não a lista — passar `['linhas']` pro agregador.
5. **Sem factories** pra `Participante`/`Cliente`/`EfdNota`/`ParticipanteScore` (só
   `User::factory()`); usar `Model::create([...])` / `DB::table('clientes')->insertGetId`.
6. **Dedup `efd_notas`**: 2 notas iguais colidem em índice único — usar `numero`/`chave_acesso`
   distintos nos testes.
7. **Test runner = `oficialdata-app-test-1`** (root); `tests/` não montado → `docker cp ./tests
   oficialdata-app-test-1:/var/www/html/` antes; `view:clear` no `oficialdata-app-1`.

## Pendências (F5 manual no browser — do usuário)

- Perfil cliente grande: resumo de exposição, filtros (papel/risco/busca CNPJ), paginação,
  concentração, split, drill-down, consultar inline (→ lote no histórico).
- Gráficos (movimentação mensal + imposto apurado por competência) renderizam (ApexCharts
  sob SPA depende de já ter carregado na sessão).
- Conferir que o "imposto apurado por competência" bate, mês a mês, com o Resumo Fiscal.
- Perfil participante: [PRÓPRIA], layout full-width, valor gasto ≠ R$ 0.
- Commit/push seletivo (cuidar do WIP alheio).

## Listagem de clientes — 2026-09-24

- [x] Visões advogado/imobiliária: identificação, contato, localização e consultas; campos fiscais ficam na visão contador.
- [x] Consultas consolidadas: último retorno por fonte, reunindo escopo cliente e participante do mesmo documento, restritos à conta. Detalhes mostram data própria e link ao lote.
- [x] Resumo de atenção distingue achados para revisão, falhas, fontes sem conclusão e certidões vencidas. Validade vem do registro canônico `certidoes`; sem prazo conhecido, não se presume vencimento.
- [x] Lista responsiva, nome sem truncamento e acesso à ficha pelo nome do cliente ou menu de ações.
- [x] Ordenação padrão por criação decrescente, com desempate por ID; nome e movimentação continuam disponíveis.

### Log de progresso

- 2026-10-05 — Ficha do cliente oferece conversas e tarefas opcionais vinculadas; [contrato](../../colaboracao.md).

- 2026-09-24 — Lista compactada por visão e últimos cadastrados primeiro. A listagem usa caixa única (não o cockpit descrito no documento histórico), conferido na view atual.

Validação: build Vite e render Blade com 12 fontes nas três visões aprovados; suíte focada bloqueada na preparação do banco `oficialdata_test` (tabelas ausentes/colisões de DDL), antes das assertions.

- 2026-09-24 — Removido o link redundante “Abrir ficha”; coluna de ações conserva apenas o menu compacto.

- 2026-09-24 — `ClienteConsultasResumo` consolida o histórico por fonte, conserva falhas recentes e separa vencimento de irregularidade. Ausência de consulta não vira regularidade; nenhum provedor é acionado pela lista.

Validação final em 2026-09-24: 15 testes / 48 assertions aprovados (`ClienteConsultasResumoTest` + `ClientesListaMovimentacaoTest`), Pint e Vite aprovados. Suíte executada no banco isolado `oficialdata_test_clientes_resumo`, resolvendo o bloqueio de concorrência mencionado acima.

- 2026-09-24 — Corrigido 500 por cache Blade criado como root durante validação: propriedade de `storage/framework/views` restaurada para `www-data`. Comandos Artisan de views e renders de produção devem sempre rodar com `docker exec -u www-data`; teste como root não valida permissões do servidor.

- 2026-09-25 — Clientes e participantes agora compartilham `components/cadastros/{cabecalho,tabela,identidade,contato,consultas}` e `App\Services\Cadastros\ConsultaResumo` (extraído de `ClienteConsultasResumo`). Cabeçalhos, ordem das colunas por visão, tipografia e detalhes deixam de ter implementações paralelas.
