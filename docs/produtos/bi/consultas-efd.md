---
status: congelado
atualizado: 2026-08-15
owner: Codex
tags: [produtos, bi, consultas-efd]
---

# BI — Consultas CNPJ × EFD

> ---
> ## 🔴 Esta implementação FOI REMOVIDA — conferido em 2026-08-15
>
> O Log abaixo declara ter criado a rota `/app/bi/consultas-efd`, a view
> `resources/views/autenticado/bi/consultas-efd.blade.php`, o
> `app/Services/Bi/BiConsultasEfdService.php` e dois testes. **Nenhum dos quatro existe.** A rota não
> está em `routes/web.php` e a view não está em `resources/views/autenticado/bi/`.
>
> Não foi trabalho perdido: o commit existiu (`e6581559`, `8519b769` — *"feat(bi): cruzamento
> Consultas CNPJ × EFD em /app/bi/consultas-efd"*) e **foi substituído** pela implementação de
> 2026-06-16, que faz o mesmo cruzamento sob outro nome:
>
> | Papel | Onde vive hoje |
> |---|---|
> | Rota | `/app/bi/cruzamentos` |
> | Controller | `App\Http\Controllers\Dashboard\BiCruzamentosController` |
> | Serviço | `app/Services/Bi/CruzamentosConsultasClearanceService.php` |
> | View | `resources/views/autenticado/bi/cruzamentos.blade.php` |
>
> O serviço vivo cruza **o mesmo par** — resultado das consultas de CNPJ × volume de compras no
> acervo — e desde a fase 2 (2026-07-11) soma EFD **+** XML, com filtro de período e drill-down por
> documento. Leia daqui para baixo como **desenho e racional**, nunca como mapa de código.
>
> ---

> **Status:** código entregue (Fases 1, 2 e 3); falta apenas validação manual com a massa real
> **Owner:** Codex
> **Backlog:** `docs/backlog.md` → "BI consultas CNPJ × EFD"

## Contexto

Hoje a base real já tem massa suficiente para um cruzamento útil entre consultas CNPJ e operação fiscal declarada em EFD, mesmo sem clearance e sem CND Federal.

Snapshot observado em 2026-05-03 no banco da aplicação:

- `efd_importacoes`: 14
- `efd_notas`: 6324
- `efd_notas_itens`: 13845
- `efd_catalogo_itens`: 3636
- `participantes`: 354
- `consulta_lotes`: 3
- `consulta_resultados`: 20
- `xml_notas`: 0
- `nfe_consultas`: 0
- `cte_consultas`: 0

Também já existe interseção concreta entre os dois mundos:

- 18 participantes distintos já foram consultados
- 16 participantes consultados já aparecem em `efd_notas`
- essas ligações já cobrem 458 notas EFD

Ou seja: o próximo BI mais aderente à realidade atual não é `consultas × clearance`, e sim `consultas × EFD`.

## Objetivo

Transformar as consultas CNPJ já persistidas em uma camada analítica operacional, cruzando regime tributário, situação cadastral e sinais do parecer com volume e materialidade fiscal das EFDs.

Entregas-alvo:

- ranking de participantes consultados por valor movimentado em EFD
- recorte por regime tributário atual sobre compras/vendas declaradas
- visão de participantes consultados com maior impacto fiscal
- base pronta para evoluir depois para `consultas × clearance`

## Status atual resumido

Esta task está **quase pronta na base técnica**.

Já está entregue:

- service analítico de `consultas CNPJ × EFD`
- rota dedicada `/app/bi/consultas-efd`
- tela inicial render server-side
- KPIs, resumo por regime, resumo por situação cadastral e ranking principal
- parecer fiscal resumido por participante
- correção estrutural do vínculo canônico por `documento`, sem depender de `participante_id` de importação
- cobertura automática focada verde

Falta para fechamento:

- validação manual com a massa real já existente no banco
- refinamento visual e de leitura da tela conforme o uso real
- decidir pequenos ajustes de produto como cobertura de consultados sem EFD e drill-down

## Fora do escopo

- clearance NF-e / CT-e
- CND Federal e demais fontes extras de compliance
- dependência de `xml_notas`
- score fiscal final consolidado
- novo workflow n8n
- materialized views ou ETL pesado antes de validar valor do cruzamento

## Decisão / Approach

Começar com cálculo on-demand no Laravel usando `consulta_resultados`, `participantes` e `efd_notas`, priorizando valor operacional e validação com a massa real já existente.

A primeira versão deve trabalhar no nível de participante, não de item:

- consulta traz contexto cadastral e tributário
- EFD traz volume, quantidade de notas e direção operacional
- o join canônico é por `participante_id`

Se o produto provar valor com essa primeira camada, a evolução natural é descer para cruzamentos por item, NCM e CFOP dentro do universo dos participantes consultados.

## Hipótese de produto

O usuário quer responder perguntas como:

- quais participantes já consultados concentram mais compras ou vendas?
- quais participantes em `Simples Nacional`, `Lucro Presumido` ou `Lucro Real` têm maior impacto fiscal na operação?
- quais participantes consultados com algum sinal de atenção movimentam mais valor?
- onde vale a pena aprofundar diligence ou reconsulta quando clearance e demais fontes estiverem disponíveis?

## Fontes de dados

### Consultas

- `consulta_lotes`
- `consulta_resultados`
- `participantes`
- `resultado_dados` jsonb do `minhareceita.org`

Campos de interesse imediatos:

- `participante_id`
- `consultado_em`
- `status`
- `resultado_dados->regime_tributario`
- `resultado_dados->situacao_cadastral`
- `resultado_dados->porte`
- `resultado_dados->mei`
- `resultado_dados->simples_nacional`
- sinais resumidos já expostos pelo parecer fiscal

### Operação EFD

- `efd_notas`
- opcional depois: `efd_notas_itens`, `efd_catalogo_itens`

Campos de interesse imediatos:

- `participante_id`
- `tipo_operacao`
- `data_emissao`
- `valor_total`
- `modelo`
- `cliente_id`

## Métricas da primeira versão

### 1. Participantes consultados por valor movimentado

Para cada `participante_id` já consultado:

- `valor_total_efd`
- `total_notas_efd`
- `ultima_consulta_em`
- `regime_tributario_atual`
- `situacao_cadastral`

Ordenação padrão:

- maior `valor_total_efd`

### 2. Compras vs vendas por participante consultado

Separar por `tipo_operacao`:

- entradas
- saídas

Objetivo:

- distinguir fornecedores relevantes de clientes relevantes
- evitar leitura agregada cega de movimentação total

### 3. Regime tributário × materialidade

Agregados por `regime_tributario`:

- quantidade de participantes consultados
- valor total movimentado em EFD
- total de notas
- ticket médio por participante

### 4. Situação cadastral × impacto fiscal

Recorte inicial:

- `ATIVA`
- demais estados quando aparecerem na base real

Mesmo que hoje a massa esteja majoritariamente `ATIVA`, a superfície já deve nascer preparada para destacar casos fora do padrão.

## Proposta de entrega

### Fase 0: revisão com massa real

- [ ] validar `/app/catalogo`
- [ ] validar `/app/bi/catalogo-itens`
- [ ] validar `/app/notas/efd/{id}`
- [ ] validar `/app/consulta/historico`
- [ ] validar `/app/consulta/lote/{id}`
- [ ] anotar bugs ou inconsistências que afetem o cruzamento novo

### Fase 1: service de BI consultas × EFD

- [x] criar service dedicado em `app/Services/Bi/` ou pasta análoga já existente
- [x] montar query base por `participante_id`
- [x] agregar valor, total de notas, entradas, saídas, última consulta e atributos cadastrais
- [x] garantir isolamento por `user_id`

### Fase 2: tela dedicada

- [x] criar rota dedicada, preferencialmente fora do `/app/bi/dashboard` atual
- [x] render server-side com filtros por cliente e período
- [x] tabela principal de participantes consultados por impacto fiscal
- [x] cards resumidos por regime tributário e situação cadastral

### Fase 3: refinamentos analíticos

- [x] destacar participantes sem consulta recente
- [x] destacar concentração excessiva por participante
- [x] permitir drill-down para notas EFD do participante
- [x] avaliar se entra parecer fiscal resumido na mesma tela

## Critérios de aceite

- a tela funciona só com `consulta_resultados` + `efd_notas`
- nenhum trecho depende de clearance ou `xml_notas`
- os números respeitam `user_id`, `cliente_id` e período
- participantes consultados sem notas EFD não inflam os indicadores de movimentação
- participantes com notas EFD e sem consulta não entram no BI desta task

## Testes

Cobertura esperada:

- participante consultado com notas EFD aparece com agregados corretos
- participante consultado sem notas EFD não entra na lista principal
- separação correta entre `entrada` e `saida`
- filtros por período e cliente
- isolamento por `user_id`
- agrupamento coerente por `regime_tributario`

Validação manual esperada:

- abrir a tela com a base atual
- conferir top participantes consultados por valor
- cruzar 2-3 casos com o detalhe de notas e com o resultado da consulta

## Decisões em aberto

- entra como rota nova (`/app/bi/consultas-efd`) ou aba do BI existente?
- o parecer fiscal resumido entra já na primeira versão ou fica para a fase 3?
- participantes consultados sem notas EFD devem aparecer em seção secundária de cobertura ou ficam fora completamente?

## Log de progresso

- 2026-05-03 — task criada a partir da massa real existente em produção local: EFD + `consulta_resultados`, sem `xml_notas` e sem clearance.
- 2026-05-03 — **Fase 1 entregue no código**:
  - `app/Services/Bi/BiConsultasEfdService.php` criado para cruzar `consulta_resultados` com agregados de `efd_notas`.
  - `BiController::consultasEfd()` criado com render server-side e filtros por `cliente_id`, `data_inicio` e `data_fim`.
  - rota nova `/app/bi/consultas-efd`.
  - view `resources/views/autenticado/bi/consultas-efd.blade.php` criada com KPIs, resumo por regime, resumo por situação cadastral e tabela principal de participantes consultados por impacto fiscal.
  - parecer fiscal resumido já aparece como badges por participante, reaproveitando `ParecerFiscalService`.
  - testes criados:
    - `tests/Feature/BiConsultasEfdServiceTest.php`
    - `tests/Feature/BiConsultasEfdViewTest.php`
  - validação automática focada concluída em `2026-05-03`: **5 testes passando, 22 assertions**.
  - pendência remanescente: validação manual com a massa real nas telas da Fase 0.
- 2026-05-03 — **Correção estrutural do cruzamento**:
  - o BI deixou de associar consulta ↔ EFD por `participante_id` de importação e passou a cruzar por `documento` normalizado dentro do `user_id`.
  - racional: `participante_id` é identidade operacional derivada da importação/manual; para compliance e cruzamentos analíticos, a entidade canônica precisa ser o documento.
  - `BiConsultasEfdService` agora resolve o último `consulta_resultados` bem-sucedido por documento e agrega `efd_notas` de todos os participantes EFD com o mesmo documento.
  - teste novo cobrindo exatamente esse cenário: mesma empresa em `participante_id` diferente entre consulta e EFD.
  - validação automática focada após refactor: **6 testes passando, 30 assertions**.
- 2026-05-03 — **Leitura atual da task**:
  - a base funcional está pronta e consistente para uso inicial.
  - o fechamento agora depende mais de validação manual com a massa real e refinamento da tela do que de nova infraestrutura de backend.
- 2026-05-03 — **Fase 3 entregue (refinamentos analíticos)**:
  - `BiConsultasEfdService` ganhou duas constantes (`DIAS_CONSULTA_ANTIGA = 90`, `CONCENTRACAO_THRESHOLD_PERCENT = 30.0`) e dois badges novos no `parecer_resumo` por participante:
    - **Consulta antiga** (`#9ca3af`) — quando `consultado_em` é nulo ou >= 90 dias. Tooltip leva o número de dias.
    - **Concentração X,X%** (`#b45309`) — quando o participante representa >= 30% do `valor_total_efd` somado entre os participantes consultados visíveis no painel após filtros. Cálculo em memória sobre a `Collection` já materializada — **sem novas queries**.
  - Cada linha agora também expõe `concentracao_percentual` (float, 2 casas) — útil pra ordenação/segmentação no front sem recálculo.
  - View `consultas-efd.blade.php`: razão social + documento da célula "Participante" viraram `<a href="route('app.participante', participante_id)" data-link>`, abrindo a página completa do participante com notas EFD. O `<div>` da data de consulta ficou de fora do link (não é parte do drill-down).
  - Testes adicionados:
    - `BiConsultasEfdServiceTest`: sinaliza/não sinaliza consulta antiga (>=90 vs <90 dias); sinaliza concentração >=30%; carteira equilibrada (25% cada × 4) não dispara badge; `concentracao_percentual` zera quando painel é vazio.
    - `BiConsultasEfdViewTest`: drill-down renderiza `href="..."` correto e `data-link`. Helper `consultasEfdResultado` aceita `consultado_em` opcional.
  - **Suíte focada: 12 testes verdes (48 assertions)** — `BiConsultasEfdServiceTest` (9) + `BiConsultasEfdViewTest` (3).
  - Sem regressão em consumidores: `BiController::consultasEfd` usa só o contrato existente do `painel()`; campos novos são aditivos.
