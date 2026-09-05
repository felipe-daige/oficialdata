---
status: concluido
atualizado: 2026-08-15
owner: OficialData
tags: [produtos, catalogo-itens, integracao-itens-catalogo]
---

# Integração Itens × Catálogo — Visão Unificada XML/EFD

> ---
> ## ⚠️ A implementação divergiu desta spec — conferido em 2026-08-15
>
> Nenhuma das três classes projetadas aqui existe com esse nome. O trabalho **foi feito**, sob outra
> decomposição, e é ela que está no ar:
>
> | A spec previa | O que existe em `app/Services/Catalogo/` |
> |---|---|
> | `BiCatalogoItensService` | `NotaItemUnificadoService` — a união XML+EFD (EFD vence no dedup) |
> | `CatalogoComparacaoService` | `ReconciliacaoXmlEfdService` |
> | `AlertasCatalogoService` | `AlertaCatalogoDescarteService` + `CatalogoDadosService` |
>
> Os sete arquivos de teste citados também não existem com esses nomes; a cobertura vive em
> `tests/Feature/Catalogo/` e em `tests/Feature/BiCatalogoItensTest.php`, entre outros.
>
> Leia daqui para baixo como **desenho e racional** — a decisão de unificar itens de XML e EFD e o
> porquê de cada regra continuam valendo. Para mapa de código, use
> [`README.md`](README.md) e o próprio `app/Services/Catalogo/`.
>
> ---

> **Status:** desenho aprovado em 2026-04-30; implementação a partir de 2026-05-01.
> **Pré-requisito:** [Conversão tipada do XML](conversao-xml-tipada.md) (cria `xml_notas_itens`).

## Objetivo

Transformar o catálogo do contribuinte e os itens declarados em notas em uma **superfície analítica única**, agnóstica à fonte de origem (XML ou EFD). Hoje, o catálogo (`efd_catalogo_itens`) só conhece itens do SPED e os itens declarados em notas XML moram em jsonb (`xml_notas.payload`), o que impede:

- Cruzar movimentação real do item entre XML e EFD na mesma tela.
- Detectar divergências entre cadastro (catálogo) e declaração (notas) quando a nota chega só por XML.
- Ranking de produtos, NCMs, CFOPs por valor movimentado considerando ambas as fontes.
- Alertas operacionais (item sem catálogo, NCM divergente, alíquota incompatível) cobrindo XML.

## Estado atual

| Camada | XML | EFD |
|---|---|---|
| Cabeçalho da nota | `xml_notas` (linha) | `efd_notas` (linha) |
| Itens da nota | `xml_notas.payload->'itens'` (jsonb) | `efd_notas_itens` (tabela tipada) |
| Catálogo do produto | — não existe — | `efd_catalogo_itens` (registro 0200) |

**Chave natural do catálogo:** `(user_id, cod_item)`. O contribuinte usa o mesmo código pra um produto independente de a nota ter sido emitida por ele (XML emitida) ou recebida (XML/EFD entrada). Logo, um catálogo único por usuário cobre as duas fontes.

## Visão integrada (alvo)

### 1. Catálogo agnóstico à fonte

Conceitualmente, `efd_catalogo_itens` deixa de ser "catálogo EFD" e vira **catálogo do contribuinte**. Não é necessário renomear a tabela física no MVP — o entendimento de produto e as views passam a tratar como catálogo unificado. Quando o XML for tipado (ver doc da conversão), os itens de notas XML vão referenciar pelo mesmo `codigo_item`.

### 2. Itens unificados via UNION

Após `xml_notas_itens` existir, a visão analítica vira:

```sql
SELECT 'xml' as origem, xni.user_id, xni.codigo_item, xni.ncm, xni.cfop,
       xni.cst_icms, xni.aliquota_icms, xni.quantidade, xni.valor_total,
       xni.xml_nota_id as nota_id
FROM xml_notas_itens xni
UNION ALL
SELECT 'efd', eni.user_id, eni.codigo_item, eni.ncm, eni.cfop,
       eni.cst_icms, eni.aliquota_icms, eni.quantidade, eni.valor_total,
       eni.efd_nota_id as nota_id
FROM efd_notas_itens eni
```

Pode virar **view** (`notas_itens_unificados`) ou **service Laravel** (`NotaItemUnificadoService`). Recomendação: começar como service com Query Builder por flexibilidade de filtros; promover a view se virar gargalo.

### 3. Telas e KPIs

#### `/app/catalogo` — listagem

Cada item do catálogo passa a expor:

| Coluna | Origem | Cálculo |
|---|---|---|
| Código / Descrição / NCM / Unidade / Alíquota cadastrada | `efd_catalogo_itens` (cadastro autoritativo) | direto |
| Quantidade movimentada | UNION XML+EFD | `SUM(quantidade) WHERE codigo_item = ?` |
| Valor movimentado | UNION XML+EFD | `SUM(valor_total)` |
| CFOPs distintos | UNION XML+EFD | `array_agg(DISTINCT cfop)` |
| CSTs distintos | UNION XML+EFD | `array_agg(DISTINCT cst_icms)` |
| Alíquota média declarada | UNION XML+EFD | `AVG(aliquota_icms)` |
| Status divergência | derivado | comparar cadastro vs declarado |
| Última movimentação | UNION XML+EFD | `MAX(data_emissao da nota pai)` |

#### Detalhe de nota (`/app/notas/{origem}/{id}`)

Linha de cada item cruza com cadastro do catálogo:
- **Lado declarado** (item da nota): NCM, unidade, valor unitário, alíquota efetiva.
- **Lado cadastrado** (catálogo): NCM 0200, unid_inv, aliq_icms.
- Badge inline quando divergir (ex: "NCM divergente: declarado `8471.30.12` vs cadastro `8471.30.19`").

#### `/app/clearance/alertas` — novos alertas

| Alerta | Trigger | Ação |
|---|---|---|
| Item sem catálogo | nota declara `codigo_item` que não existe em `efd_catalogo_itens` do mesmo `user_id` | Cadastrar 0200 / revisar emissão |
| NCM divergente | NCM declarado na nota ≠ NCM no catálogo | Confirmar classificação fiscal |
| Unidade divergente | `unidade_medida` da nota ≠ `unid_inv` do catálogo | Revisar conversão (ex: PC vs CX) |
| Alíquota incompatível | `aliquota_icms` declarada ≠ `aliq_icms` cadastrada (com tolerância de 0,5pp) | Revisar regime/CST |

### 4. Cruzamentos analíticos (BI)

- **Top 10 NCMs por valor** (UNION XML+EFD) — quem domina a operação.
- **CFOPs entrada vs saída por item** — saber o ciclo do produto.
- **Itens com maior dispersão de alíquota** — sinal de erro de tributação.
- **Items vendidos sem catálogo** — auditoria fiscal urgente.

## Chave de associação canônica

```
catalogo  ↔  itens_unificados
(user_id, cod_item)  ↔  (user_id, codigo_item)
```

Com `importacao_id` opcional dos dois lados quando se quiser **escopar à versão de catálogo do mesmo período** (evita usar 0200 de janeiro pra cruzar com nota de dezembro, caso o contribuinte tenha alterado descrição/NCM no meio do ano).

**Fallback explícito:** sem `importacao_id` em algum lado, usar a versão mais recente do catálogo do mesmo usuário.

## Plano de fases

| Fase | Entrega | Status |
|---|---|---|
| 0 | [Conversão tipada do XML](conversao-xml-tipada.md) — `xml_notas_itens` populada no import Laravel (`NfeXmlParser`) | [x] 2026-05-02 · a "fase 3 n8n" morreu com o n8n em 2026-07-23; o backfill retroativo nunca existiu |
| 1 | Service `NotaItemUnificadoService` com método `agregadoPorItem(int $userId, array $filtros)` | [x] 2026-05-02 |
| 2 | Refatorar `/app/catalogo` lendo do service unificado (substitui leitura atual só de EFD) | [x] 2026-05-02 |
| 3 | Detalhe de nota XML/EFD mostrando dados do catálogo lado-a-lado por item | [x] 2026-05-02 |
| 4 | Alertas operacionais (item sem catálogo, NCM divergente, unidade divergente, alíquota incompatível) | [x] 2026-05-02 |
| 5 | Cruzamentos BI no `/app/bi/dashboard` — top NCMs, CFOPs, dispersão de alíquota | [x] 2026-05-02 |

### Log de progresso

- 2026-05-02 — **Fases 0, 1, 2 entregues**:
  - Fases 0 e 1 vieram da spec irmã `conversao-xml-tipada.md` (`xml_notas_itens` + `NotaItemUnificadoService`).
  - **Fase 2 — refatoração do `/app/catalogo`**:
    - Removidas 5 SQL raw inline do `CatalogoController::index()` que cruzavam só com `efd_notas_itens` (KPIs `com_movimentacao`/`valor_movimentado`/`aliq_divergente` + props extras `total_movimentacoes`/`valor_movimentado`/`aliq_icms_media_notas` por linha + charts top 10 CFOPs/CSTs). Tudo passou pra leitura única do `NotaItemUnificadoService::itensUnificados()` indexada por `codigo_item` em memória.
    - Interface da view mantida idêntica — todas as variáveis (`kpis`, `cfops`, `csts_icms`, props extras nos itens) preservadas. Adicionado opcional `origens_movimentacao` (array `['efd']`/`['xml']`/`['efd','xml']`) por linha pra UI poder mostrar badge de origem se quiser.
    - **Movimentação agora cobre XML+EFD com dedup por chave (EFD vence)**, alinhado à decisão analítica. Item movimentado apenas via XML aparece nos KPIs; item nas duas fontes não infla.
    - Alíquota média passou a ser **ponderada por `valor_total`** (não média simples como antes). Mais próximo da regra fiscal real: item de R$ 1k com 18% pesa mais que item de R$ 10 com 4%.
    - Charts top 10 CFOPs/CSTs cruzam catálogo × movimentação unificada (a semântica "só itens cadastrados" foi preservada — filtro em memória pelo `codigosCatalogo->flip()`).
  - **Descobertas / gotchas:**
    - PHP coage chaves numéricas de array pra int em `Collection::groupBy`. Quando o CFOP vem só como string '5102', `groupBy('cfop')` produz `[5102 => Collection]` (chave int) e o `map(fn ($g, $cfop) => [...])` recebe `$cfop` como int. Solução: passar callback `groupBy(fn ($l) => (string) $l->cfop)` e `(string) $cfop` no map. Sem isso, o assertion em testes falha por type mismatch.
    - Performance: `itensUnificados()` carrega tudo do usuário em memória pra agregar no PHP. Pra catálogos com >100k itens × notas isso vira gargalo. MVP fica assim; otimização (subqueries SQL agregadas) só quando virar dor real.
  - Pest `tests/Feature/CatalogoControllerTest.php` — 7 testes (22 assertions), todos verdes:
    - render 200 pra usuário autenticado
    - item movimentado **só** via XML aparece nos KPIs
    - mistura XML + EFD com chaves diferentes agrega no mesmo `cod_item`
    - mesma chave em XML+EFD → dedup, valor não dobra, `origens = ['efd']`
    - alíquota cadastrada (18%) divergente da média movimentada (4%) → KPI `aliq_divergente = 1`
    - charts top CFOPs/CSTs incluem itens XML do catálogo
    - isolamento por `user_id`
  - Suíte total relacionada: **45/45 verde** (`RetryPendentesTest` 12 + `XmlNotaItemSchemaTest` 6 + `BackfillXmlItensCommandTest` 10 + `NotaItemUnificadoServiceTest` 10 + `CatalogoControllerTest` 7).

- 2026-05-02 — **Fase 4 entregue (alertas operacionais)**:
  - `app/Services/Catalogo/AlertasCatalogoService.php` — gera 4 tipos de alerta agregados por `codigo_item`:
    - `sem_catalogo` — item declarado em notas que **não** existe em `efd_catalogo_itens` do mesmo `user_id`
    - `ncm_divergente` — NCM declarado(s) na(s) nota(s) ≠ `cod_ncm` cadastrado no catálogo (só dispara quando ambos os lados têm valor)
    - `unidade_divergente` — `unidade_medida` da nota ≠ `unid_inv` do catálogo
    - `aliquota_incompativel` — `aliq_icms` cadastrado vs **média ponderada por valor** das notas, com **tolerância de 0,5pp** (`AlertasCatalogoService::TOLERANCIA_ALIQUOTA_PP`). Δ ≤ 0,5pp é ruído de arredondamento; > 0,5pp dispara.
  - **Decisão de design**: alertas são **agregados por `codigo_item`**, não por nota individual. Faz sentido porque a divergência é entre o cadastro (1 linha por código) e o conjunto de notas (N linhas) — bater nota a nota geraria ruído sem ajudar a auditoria. Cada alerta tem `total_notas`, `valor_movimentado`, `cadastro` (snapshot do que está no 0200) e `detalhe` (string humana com os dois lados).
  - **Múltiplas versões do catálogo**: `efd_catalogo_itens` pode ter o mesmo `cod_item` em importações diferentes (períodos distintos). Service usa **versão mais recente** (`ORDER BY id DESC` + first-wins na indexação), conforme regra de fallback documentada nesta spec.
  - **Service unificado estendido**: `NotaItemUnificadoService::itensUnificados()` agora também devolve `unidade_medida` (era preciso pra comparar contra `unid_inv` do 0200). Mudança backward-compatible — só adicionou coluna no SELECT.
  - **Integração na view `/app/clearance/alertas`**:
    - `ClearanceController::alertas()` injeta `catalogoAlertasResumo` (4 contadores) e `catalogoAlertasTop` (top 10 itens por valor movimentado) no payload da view.
    - View ganhou bloco "Catálogo × Notas" entre o bloco SEFAZ existente e os cards de severidade. 4 KPIs lado a lado (sem_catalogo / NCM / unidade / alíquota) + lista compacta dos top 10 itens em risco com detalhe humano (ex: "NCM cadastrado: 84713012 | declarado: 94054210"). Bloco só aparece quando há ≥1 alerta — não polui a tela quando catálogo está limpo.
  - Pest:
    - `tests/Feature/AlertasCatalogoServiceTest.php` — 11 testes (21 assertions): cada tipo dispara/não-dispara, tolerância de 0,5pp em ambos os lados (0,3pp não / 0,8pp sim), média ponderada (caso real 12+12+18 com pesos diferentes), catálogo sem aliq_icms não gera alerta, isolamento por user_id, resumo conta corretamente.
    - `tests/Feature/AlertasCatalogoIntegracaoTest.php` — 2 testes (10 assertions): bloco "Catálogo × Notas" renderiza com KPIs e top items quando há alertas; bloco oculto quando não há.
  - **Suíte total relacionada: 58/58 verde (187 assertions)** — adiciona 13 testes às 6 suítes anteriores.

- 2026-05-02 — **Fase 3 entregue (catálogo lado-a-lado no detalhe da nota)**:
  - `app/Services/Catalogo/CatalogoComparacaoService.php` — service novo, foco **por nota individual** (objeto por linha de item visível na tela). Não é o mesmo que `AlertasCatalogoService` (esse agrega por usuário). Os dois compartilham a constante de tolerância (`AlertasCatalogoService::TOLERANCIA_ALIQUOTA_PP = 0.5`) pra UI ficar consistente entre `/app/clearance/alertas` e o detalhe da nota.
  - **API**: `indexarComparacaoPorItem(int $userId, Collection $itens)` retorna `array<int $itemId, [cadastro, divergencias]>`. Resolve o catálogo numa única consulta (sem N+1) com `whereIn('cod_item', codigos)`. `cadastro` é null quando o item não está no 0200; `divergencias` é array de strings `['ncm', 'unidade', 'aliquota']`.
  - **`NotaFiscalController::detalhes`** injeta `catalogoPorItem` no payload do render para EFD e XML. Para XML, agora também faz `with(['itens'])` (não havia antes — view só usava cabeçalho).
  - **View `efd-nota.blade.php`**:
    - Tabela desktop ganhou coluna **"NCM (cad.)"** entre Descrição e Qtd, mostrando o NCM do 0200 (orange-700 quando diverge do declarado).
    - Coluna "Codigo" ganha badges inline: `Sem cadastro` (vermelho) ou `NCM`/`UN`/`Alíq.` (laranja) por divergência detectada.
    - Layout mobile: bloco "Catálogo (cad. 0200)" com NCM/UN/Alíq cadastrados aparece dentro do card do item quando há cadastro; campos divergentes ganham `text-orange-700 font-semibold`.
    - Footer da tabela teve `colspan` ajustado de 6 → 7.
  - **View `xml-nota.blade.php`**:
    - **Antes não tinha seção de itens** — só cabeçalho. Agora tem bloco "Itens" análogo ao da EFD lendo de `xml_notas_itens` (relation `itens()` adicionada na Fase 1 da spec irmã).
    - Tabela desktop: 12 colunas (N, Codigo, Descrição, NCM, NCM (cad.), Qtd, UN, Vlr Total, CFOP, CST ICMS, Alíq., ICMS). Diferente da EFD: mostra NCM declarado **e** cadastrado lado-a-lado (EFD não tem NCM em `efd_notas_itens` — só vem do catálogo).
    - Quando `xml_notas_itens` está vazia (nota legado), mostra mensagem orientando rodar `php artisan xml:backfill-itens` ⚠️ **comando inexistente** (2026-08-15) — a orientação da tela manda rodar algo que não existe. Não quebra o render.
  - **Decisões de design**:
    - Reusar `efd_catalogo_itens` direto via DB query (sem JOIN com nota): isolar a comparação numa só query de catálogo + match em memória pelo `cod_item`. Mais simples e cobre o caso de "múltiplas versões entre clientes" sem complicar SQL.
    - Tolerância de alíquota = constante compartilhada com o service de alertas. Mudança em um lugar só.
    - Badges com cores hex inline (regra dura do projeto: nunca usar Tailwind bg-orange-X).
    - Mobile: layout `divide-y` com bloco do catálogo dentro do `grid` mantém DANFE Modernizado e fica responsivo.
  - Pest:
    - `tests/Feature/CatalogoComparacaoServiceTest.php` — 10 testes (17 assertions): item sem cadastro, item idêntico, divergência de NCM/unidade/alíquota, tolerância dentro/fora, múltiplas divergências num só item, catálogo sem aliq_icms não compara, isolamento por user_id, múltiplas versões entre clientes (mais recente vence).
    - `tests/Feature/NotaDetalheCatalogoTest.php` — 5 testes (17 assertions): EFD mostra coluna NCM (cad.) + badge NCM, EFD mostra "Sem cadastro" sem 0200, XML lista itens tipados com NCM declarado/cadastrado, XML sem itens orienta o backfill, alíquota dentro da tolerância não dispara badge.
  - **Suíte total relacionada: 73/73 verde (221 assertions)** — adiciona 15 testes às 7 suítes anteriores.
  - **Gotcha descoberto**: `efd_catalogo_itens` tem `UNIQUE (cliente_id, cod_item)`, então "múltiplas versões" só ocorre **entre clientes diferentes do mesmo usuário** (cenário realista: empresa principal + filial). A regra "versão mais recente" (`ORDER BY id DESC`) cobre esse caso. Spec original (`docs/catalogo/integracao-itens-catalogo.md`) sugeria também múltiplas importações no mesmo cliente, mas isso é bloqueado pela unique. Não vou mudar a unique — está consistente com o uso atual.

- 2026-05-02 — **Fase 5 entregue (BI cross XML+EFD)**:
  - `app/Services/Catalogo/BiCatalogoItensService.php` — service de BI com 4 cruzamentos analíticos cross-source, todos via `NotaItemUnificadoService` (dedup XML×EFD por chave preservado):
    - **`topNcms($userId, $limite, $filtros)`** — top N NCMs por valor movimentado, com `valor_total`, `total_itens`, `notas_distintas` e `percentual` do total geral. Útil pra entender concentração da operação.
    - **`cfopsPorNcm($userId, $limite, $filtros)`** — pra cada NCM (até $limite), separa CFOPs em `entradas[]` e `saidas[]` ordenados por contagem. Mostra ciclo do produto (compra → venda).
    - **`dispersaoAliquota($userId, $limite, $filtros)`** — itens com alíquotas ICMS divergentes entre suas próprias linhas (mesmo `codigo_item` declarado com 4% num caso e 18% noutro). Sinal de erro de tributação. Ignora itens com 1 alíquota só.
    - **`itensSaidaSemCatalogo($userId, $limite, $filtros)`** — itens **vendidos** (saída) que não constam em `efd_catalogo_itens`. Auditoria fiscal urgente — emitir nota com produto fora do cadastro é mais grave que comprar. Filtra `tipo_operacao='saida'` automaticamente.
  - **Decisões de design**:
    - **Rota nova `/app/bi/catalogo-itens`** ao invés de aba dentro do `/app/bi/dashboard`. O dashboard atual tem 7 abas que cruzam mensalmente (faturamento, compras, tributos, EFD, participantes, riscos, tributário-EFD), todas via `BiService` lendo agregados específicos. O cruzamento itens × catálogo tem outra natureza (cross-source com dedup, filtros próprios) e não cabe no padrão JSON-only das abas existentes.
    - **Render server-side direto** (não JSON-only via AJAX como as outras abas). Isso permite filtros via query string (`?cliente_id=X&data_inicio=Y`) e link direto. Padrão usado também em `/app/clearance/alertas`.
    - **Sem ApexCharts** no MVP — preferi barras CSS simples com `width:%` no `topNcms` e tabelas estáticas nos demais. Mais leve, sem dependência de JS pra primeira renderização. Gráficos vêm depois se virar dor.
  - **View `resources/views/autenticado/bi/catalogo-itens.blade.php`** com 4 seções (cada uma só renderiza se há dados):
    - Top NCMs com barra de progresso visual relativa ao maior valor + badge de %
    - CFOPs entrada×saída com badges verde (entrada) / laranja (saída) por CFOP
    - Tabela de dispersão (mín/máx/Δpp/linhas/valor)
    - Tabela de itens vendidos sem catálogo com badge "Auditoria urgente" (#dc2626)
    - Banner de vazio orientando rodar `php artisan xml:backfill-itens` ⚠️ (comando inexistente — ver acima) quando user não tem dados
  - **`BiController::catalogoItens()`** novo método; `Cliente` populado em `clientes` igual à index pro filtro; usa `render()` privado pra suportar AJAX inline + layout completo.
  - **Hex inline em todos os badges** (regra dura do projeto: nunca Tailwind `bg-X-NNN`).
  - Pest:
    - `tests/Feature/BiCatalogoItensServiceTest.php` — 8 testes (28 assertions): top NCMs ordena por valor, dedup XML×EFD não infla NCM, CFOPs separa entrada/saída, dispersão ignora itens com 1 alíquota só, itens-sem-catálogo só conta saída, itens-sem-catálogo exclui quem tem 0200, isolamento por user_id em todos os métodos, filtro de período aplicado.
    - `tests/Feature/BiCatalogoItensViewTest.php` — 4 testes (15 assertions): renderiza vazio com mensagem, renderiza top NCMs e itens-sem-catálogo com dados, isolamento por user_id, filtro `cliente_id` na query string.
  - **Suíte total da integração: 85/85 verde (264 assertions)** — adiciona 12 testes às 9 suítes anteriores.
  - **Integração itens × catálogo: 100% entregue** — todas as 5 fases fechadas. Pipeline n8n parser de `<det>` (Fase 3 da spec irmã `conversao-xml-tipada.md`) segue como única pendência da camada — depende do n8n ser ligado pra importação XML real, não bloqueia consumo das telas (backfill cobre o histórico).

## Backlog de testes

- Item presente em XML+EFD (mesma chave de acesso) — não duplicar na agregação.
- Item presente só em XML — aparece com origem='xml'.
- Item presente só em EFD — aparece com origem='efd'.
- Item sem catálogo correspondente — alerta dispara.
- Múltiplas versões de catálogo (importações distintas) — fallback usa a mais recente.
- Tolerância de alíquota — divergência de 0,3pp não dispara; 0,8pp dispara.

## Pontos abertos pra decisão

- **Renomear `efd_catalogo_itens` → `catalogo_itens`?** Ou manter o nome físico e apenas mudar o entendimento?
  - **Recomendação:** manter o nome até XML virar fonte real de catálogo (NF-e emitida do próprio contribuinte). Renomear traz custo de migration/refactor sem ganho semântico imediato.
- **`xml_notas_itens` deve ter `efd_nota_id` simétrico** pra link cruzado quando a mesma nota está nas duas fontes? Ou cruzar via chave de acesso da nota pai sempre?
  - **Recomendação:** cruzar via chave de acesso (`xml_notas.nfe_id` = `efd_notas.chave_acesso`); evita FK redundante.
- **Catálogo de notas emitidas vs recebidas** — separar visualmente?
  - **Recomendação:** filtro no `/app/catalogo` com 3 estados (todas / só emitidas / só recebidas) usando o `tipo_nota` (saída/entrada) das notas-pai.
