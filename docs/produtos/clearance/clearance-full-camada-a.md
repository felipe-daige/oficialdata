---
status: em-andamento
atualizado: 2026-07-13
owner: Felipe
tags: [produtos, clearance, clearance-full-camada-a]
---

# Clearance Full — Camada A (regularidade da contraparte)

> **Status:** em andamento (iniciado 2026-07-13)
> **Owner:** Felipe
> **Backlog:** `docs/backlog.md` → "Clearance Full — Camada A"

## Contexto

**Clearance Full = ao conferir uma nota, também investiga a REGULARIDADE do participante externo
(contraparte) da nota** — situação cadastral + IE/SINTEGRA + CND Federal. Objetivo: pegar
contraparte fantasma/inapta, **crédito de ICMS glosável** (fornecedor com IE baixada), nota fria.

- **Camada A** (esta spec) = **SEM certificado digital.** Reusa 100% o motor da Consulta CNPJ.
- **Camada B** (futura) = documento completo (tributos + itens + contraparte sem máscara) via
  **certificado A1/A3**. Fora de escopo aqui. Spec: `docs/superpowers/specs/2026-06-08-clearance-full-certificado-design.md`.

**Reversão consciente do kill de 2026-07-13** (`docs/clearance/planos.md`, `docs/comercial/README.md`):
aquele design (CND Federal + CNDT "na data da emissão", cobrado por documento) morreu por 3 defeitos.
A Camada A **endereça os 3** (ver Decisões) — não é o mesmo produto.

## Regra de negócio

- Toda nota tem **1 participante externo** (contraparte): entrada = emit (fornecedor), saída = dest
  (comprador). **Investiga sempre, os dois sentidos** (decisão de Felipe, 2026-07-13 — corrige o
  "pula saída" inicial).
- **Nota do acervo (EFD/XML):** `participante_id` já resolvido, CNPJ real → sempre investigável.
- **Busca avulsa de saída, chave nova (fora do acervo):** o dest vem **mascarado** pela SEFAZ
  (`00000...`). Sem CNPJ real não consulta — só se `CnpjMascaradoResolver` casar contra o acervo.
  **Nunca chuta CNPJ.** (Nota do acervo não tem esse problema.)
- **Fontes (3):** `cadastro` (minhareceita, **grátis**) + `sintegra` + `cnd_federal`. **NÃO**
  CNDT/FGTS/estadual/municipal — esses são o produto **Consulta CNPJ / Compliance** (cross-link,
  não recria). As 3 escolhidas são as **nota-cêntricas** (validade/crédito da nota).

## Arquitetura (reuso do motor de Consultas)

Cadeia de projeção **já existente** (Consulta CNPJ):

```
ProcessarConsultaJob (1 alvo × N fontes, FonteRegistry::fontesDe)
  → consulta_resultados (PersistenciaCnpj)
  → FecharLoteService::persistirScores
  → RiskScoreService::atualizarScore(participante, dados)
  → participante_scores (dados_consultados + ultima_consulta_em)   ← FONTE CANÔNICA
```

Camada A pluga em cima disso:

1. Ao conferir nota no Full, para cada **participante único do lote** (dedup por CNPJ):
   - Lê `participante_scores`. **Fresh** (`ultima_consulta_em` dentro da janela) → **reusa, R$ 0**.
   - **Stale/missing** → dispara consulta escopada às **3 fontes** pelo motor existente
     (`ProcessarConsultaJob` + `FecharLoteService`). Grava `participante_scores`. Cobra **por-CNPJ**.
2. Resultado do clearance lê `participante_scores` do participante da nota e exibe bloco
   **"Regularidade da contraparte"** (reusa `CertidaoBadge` + `RiskScoreService::GRAVIDADE_CERTIDAO`)
   + cruzamento **"nota AUTORIZADA × contraparte irregular"**.
3. Auto-cadastro do participante quando não existe (avulsa, CNPJ completo; guard de mascarado —
   `CnpjMascaradoResolver`, nunca cadastra `00000...`).

**Por que isto não é "a Consulta CNPJ com outro nome":** o valor incremental é **automação**
(dispara sozinho na conferência da nota, sem digitar CNPJ) + **cruzamento** (junta o status SEFAZ
da nota com a regularidade da contraparte). O dado em si é o mesmo `participante_scores` — por isso
**reusa**, não recomputa.

## Billing — DECIDIDO (2026-07-13, Felipe): preço FECHADO por nota

| Tier | Preço | Entrega |
|---|---|---|
| **Clearance** (`basico`) | **R$ 1,00** / nota | Status SEFAZ do documento |
| **Clearance completo** (`full`) | **R$ 2,00** / nota | + regularidade da contraparte (cadastral + SINTEGRA + CND Federal) |

Fonte única: `ValidacaoContabilService::CUSTO_DOCUMENTO` (5 un) e `CUSTO_DOCUMENTO_FULL` (10 un).
**Mesmo preço em lote e busca avulsa** — o que muda o preço é o TIER, nunca a origem.

**Custo (pior caso, contraparte nova):** SEFAZ 0,26 + SINTEGRA 0,26 + CND Federal 0,26 = **R$ 0,78**
(cadastral é grátis). Margem ≈ R$ 1,22 (61%).

**Dedup + frescura viraram MARGEM, não desconto.** Contraparte repetida no lote, ou já consultada
dentro da janela, não gera chamada nova — mas o preço por nota é o mesmo. Ex.: 100 notas de 10
fornecedores = cobra R$ 200, custo ≈ R$ 31.

> Nota histórica: o per-CNPJ (cobrar por contraparte consultada) foi avaliado e **descartado** por
> Felipe — preço fechado por nota é mais simples de vender e prever. O "defeito #1" do design morto
> (cobrar per-doc um artefato per-CNPJ) fica assumido conscientemente: o cliente paga por **nota
> conferida**, que é o entregável, e a economia de chamadas é margem do produto.

## Gate

- `config('clearance.full.habilitado')` = kill-switch master (default `false` até pronto).
- `EntitlementService::clearance_full` (já em `BOOLEAN_CAPS`) = quais planos têm — **falta cablar** o
  gate (hoje só declarado).
- `ClearanceLoteService::iniciar` **para de coagir** `full→basico` quando ambos `true`.

## Gaps / Plano de fases

- [x] **1. `RegularidadeContraparteService`** — dedup + gate de frescura + guard mascarado + dispatch
  reusando o motor. ✅ 2026-07-13 (`app/Services/Clearance/RegularidadeContraparteService.php`).
- [x] **2. Integração no fluxo** — `ClearanceLoteService::iniciarComItens` ganhou `bool $regularidade`;
  no `->then` do batch, após `FecharClearanceLoteService::fechar`, chama `investigarPorLoteClearance`
  (resolve as contrapartes pelos snapshots `nfe/cte_consultas` do lote). Lote passa `tier==='full'`;
  busca avulsa segue a flag global. ✅ 2026-07-13
- [x] **3. Gate** — `config('clearance.full.habilitado')` (master). `iniciar` já coage `full→basico`
  quando off, então a regularidade só liga com a flag on. Entitlement por plano (`clearance_full`) na
  UI = refinamento. ✅ 2026-07-13
- [x] **4. Surface** ✅ 2026-07-13:
  - `partials/_regularidade-contraparte.blade.php` — bloco no resultado do **lote** e da **busca
    avulsa**: badges (situação cadastral · SINTEGRA · CND Federal), motivos, cruzamento
    **"nota AUTORIZADA × contraparte irregular = crédito exposto a glosa"**, link pro dossiê
    (`app.risk.detalhe`). Classificação vem de `CruzamentosConsultasClearanceService::motivosIrregularidade`
    (mesmo motor das outras telas — não reclassifica).
  - **Escolha de tier (radio, EXCLUSIVA)** no lote (`name="clearance_tier"`) e na busca avulsa
    (`name="busca_tier"`): ou Clearance, ou Clearance completo — nunca os dois. Card selecionado
    ganha destaque; o custo exibido acompanha o tier (o KPI da avulsa não pode mostrar R$ 1,00 com
    o completo escolhido). `clearance-notas.js` deixou de ter `TIER = 'basico'` hardcoded — era isso
    que tornava o Full **inalcançável** pelo lote.
  - **Copy CUMULATIVA:** o completo abre com *"Tudo do Clearance (status SEFAZ, validação contábil,
    cruzamento EFD)"* e depois os `+` das 3 fontes da contraparte. Antes listava só as certidões e
    lia como **alternativa**, não como upgrade.
  - Card do certificado A1 deixou de ser "Em breve" → virou CTA "Cadastrar certificado" (o consumo
    já existe — `docs/clearance/certificado-a1.md`).
  - Placeholder "Tributos e itens (Declarado × SEFAZ)" migrou pra flag própria
    (`clearance.comparacao_declarado`, default `false`) — antes era gateado por `full.habilitado`, e
    ligar o Full teria feito o "em breve" sumir sem a comparação existir.
- [x] **5. Billing** — preço FECHADO por nota: `basico` 5 un (R$ 1,00) · `full` 10 un (R$ 2,00).
  Débito acontece ao iniciar o lote (`ClearanceLoteService`); o braço interno da regularidade não
  cobra nada. Lote e avulsa cobram igual (a avulsa aceita `tipo=basico|full`, coagido a `basico` se
  a flag estiver off). O tier fica em `consulta_lotes.resultado_resumo['tier']`. ✅ 2026-07-13
- [x] **6. Testes** — 10 verdes (`RegularidadeContraparteTest`): frescura, dedup, mascarado, isolamento,
  resolução por snapshot, billing (cobra / sem-saldo / beta). Validação manual = pendente. ✅ 2026-07-13

## Testes

`tests/Feature/Clearance/RegularidadeContraparteTest.php` (14) + `ClearanceFullPlaceholderTest` (5).
Suíte clearance: **133 passed / 446 assertions**.

Cobre: gate InfoSimples off → não dispara; stale dispara as 3 fontes; fresh reusa (R$ 0, sem chamada);
score vencido reconsulta; **CNPJ mascarado nunca vira consulta**; dedup (N notas do mesmo CNPJ = 1);
isolamento por usuário; resolução da contraparte pelo snapshot; billing (cobra / sem-saldo não
consulta / preço 0 = beta); **empresa própria nunca vira contraparte** (ver Armadilhas); bloco na tela
(irregular + cruzamento, regular sem alerta, Full OFF sem bloco); placeholder de tributos/itens
independente do Full.

## Etapas (mesmo contrato do Consulta CNPJ)

Fonte única: **`app/Services/Clearance/ClearanceEtapas.php`** — o papel que o campo `etapas` do
`MonitoramentoPlanoSeeder` cumpre na Consulta CNPJ.

| # | chave | label | básico | completo |
|---|---|---|---|---|
| 1 | `inicializacao` | Preparando consulta | ✅ | ✅ |
| 2 | `documentos` | Consultando SEFAZ | ✅ | ✅ |
| 3 | `cadastrais` | Cadastro da contraparte | — | ✅ |
| 4 | `certidoes_federais` | CND Federal | — | ✅ |
| 5 | `certidoes_estaduais` | SINTEGRA | — | ✅ |

As chaves 3/4/5 **não são livres**: têm que bater com `config('consultas.fonte_etapa')` — é assim que
o `ProcessarConsultaJob` descobre a etapa de cada fonte (cadastro→cadastrais,
cnd_federal→certidoes_federais, sintegra→certidoes_estaduais). Cravado em teste.

A tela recebe a trilha em **`data-etapas`** e monta o strip a partir dela (igual
`consulta-lote-detalhe.js` faz com `root.dataset.etapas`). Sem isso o `clearance-resultado.js` caía
em `getDefaultStepLabel()` e imprimia **"Etapa N"**.

Barra: documentos **0→50** (`ProcessarClearanceJob::pctSpan`), contrapartes **50→95**
(`ProcessarConsultaJob::pctBase/pctSpan`), `finalizado` **100**. A etapa 1 é publicada no cache já no
dispatch (`ClearanceLoteService`), antes de qualquer chamada externa.

## Armadilhas (aprendidas na marra)

- **O terminal tem que fechar na ÚLTIMA etapa, com o NOME dela.** `FecharClearanceLoteService`
  fechava sempre em "etapa 2 de 2" — no completo (5 etapas) isso desalinhava o strip e o JS caía no
  fallback genérico. Agora usa `ClearanceEtapas::ultima($tier)`.
- **`ProcessarConsultaJob` reemite `inicializacao` por alvo.** Na 2ª fase do clearance isso jogava o
  strip de volta pra "Preparando consulta" no meio da consulta da contraparte → flag
  `emitirInicializacao` (default `true` = Consulta CNPJ intacta).

- **`clearance-resultado.js` se auto-destruía.** `function initClearanceResultado()` (declaração no
  topo = propriedade global de mesmo nome) era **sobrescrita** por
  `window.initClearanceResultado = bootClearanceResultado` no rodapé — e o `boot` chama esse nome.
  Resultado: **recursão infinita** (`Maximum call stack size exceeded`), o script inteiro morria, o
  SSE nunca abria e a barra ficava em **0%** (nas DUAS telas de resultado: lote e busca avulsa).
  Veio do commit `00261df`, não do Clearance Full. Fix: a função interna virou
  `initClearanceResultadoPagina()`. Sintoma enganoso: parecia backend travado — mas a fila, o worker
  e o cache de progresso estavam certos; ninguém lia o cache.
  **Diagnóstico que funcionou:** renderizar a página, abrir no chromium headless com
  `--enable-logging=stderr` e ler o console. Zero requisições ao SSE no log = o navegador nunca
  pediu = JS morto.

- **Frescura não é só data — é data + COBERTURA.** `participante_scores` é compartilhado com a
  Consulta CNPJ: um score recente pode vir de um plano menor e ter **só o cadastral**. Reusá-lo
  entregava 1 fonte a quem pagou por 3 (bug real no lote 235: *"Situação cadastral: Ativa · SINTEGRA
  — · CND Federal —"*). `temTodasAsFontes()` exige `situacao_cadastral` + `sintegra` + `cnd_federal`
  presentes; faltando qualquer uma, reconsulta.
- **Progresso: emitir no fim de cada documento, não só no início.** `(indice-1)/total` num lote de
  **1 documento** = 0% — a barra ficava zerada a consulta inteira (a SEFAZ leva dezenas de segundos e
  ainda pode retentar em `605`).
- **Fechar o lote só quando as DUAS fases acabam.** `fechar()` emite `finalizado` → o front recarrega
  o resultado. Fechando antes da regularidade, o usuário caía numa tela com contraparte "em apuração"
  que nunca atualizava. Hoje quem fecha o clearance é o `finally` do batch da regularidade (é
  `finally`, não `then`: contraparte que falha não pode prender o clearance dos documentos, que já
  foram entregues e pagos). Faixas da barra: documentos 0→50, contrapartes 50→95, `finalizado` 100.

- **A empresa própria tem cadastro em `clientes` E em `participantes`.** (É explícito em
  `ValidacaoContabilService::participanteDaEmpresaPropriaId`.) Filtrar contraparte só por "existe em
  `participantes`" fazia a **empresa do próprio usuário** virar contraparte: aparecia no bloco e era
  **cobrada** como CNPJ novo. Contraparte = participante cujo documento **não é de nenhum cliente do
  usuário** (`participantesContraparte`). Pego renderizando a tela, não pelos testes — daí o teste de
  regressão dedicado.
- **Não gatear o "em breve" de tributos/itens em `full.habilitado`** — são features diferentes
  (Camada A vs Camada B).
- **Lote básico não pode mostrar o bloco de regularidade.** Nenhuma consulta foi disparada nele —
  exibir contraparte "em apuração" seria mentira (nada vem responder). Por isso o tier é gravado em
  `resultado_resumo['tier']` na criação do lote, e `FecharClearanceLoteService` **merge** em vez de
  sobrescrever o `resultado_resumo` (sobrescrever apagava o tier).

## Decisões já tomadas

- **2026-07-13 — Camada A (sem cert) ≠ Camada B (cert).** Full v1 = A.
- **2026-07-13 — Investiga o participante da nota SEMPRE** (entrada e saída), não só fornecedor de
  entrada.
- **2026-07-13 — Fontes = cadastral + SINTEGRA + CND Federal** (nota-cêntricas). CNDT/FGTS/estadual/
  municipal ficam no Consulta CNPJ (cross-link, não duplica Compliance).
- **2026-07-13 — Reversão do kill de 2026-07-13, com os 3 defeitos endereçados:**
  1. per-doc de dado per-CNPJ → **billing per-CNPJ + dedup**;
  2. "certidão na data da emissão" indeliverável → entrega **regularidade atual** (nunca retroativa);
  3. já existe no produto → **reusa `participante_scores`**, não recomputa (surface + automação é o valor).

## Decisões em aberto

- **Billing final:** per-CNPJ (recomendado) vs R$ 2,00/nota flat.
- **Janela de frescura** (reusa vs reconsulta): default **90 dias** (alinha `GuiaAlertaService`).
- **Semântica na saída:** investigar o comprador é "cliente frio", não crédito glosável — o rótulo
  do bloco muda conforme o sentido da nota?

## Log de progresso

- 2026-07-13 — **Preço final: R$ 1,00 (básico) · R$ 2,00 (completo), fechado por nota** (Felipe).
  Per-CNPJ removido: `CUSTO_DOCUMENTO_FULL`, tier na avulsa (`tipo=basico|full`), tier persistido no
  lote, `FecharClearanceLoteService` preserva o `resultado_resumo`. Lote básico deixou de mostrar o
  bloco (não promete o que não vem). 138 testes de clearance verdes.

- 2026-07-13 — Spec criada. Motor de Consultas mapeado (reuso integral da cadeia
  `ProcessarConsultaJob → participante_scores`). Escopo, fontes, regra entrada/saída e reversão dos
  3 defeitos definidos. Billing per-CNPJ confirmado por Felipe.
- 2026-07-13 — **Fase 1 entregue.** `RegularidadeContraparteService` (dedup por CNPJ + id, gate de
  frescura via `participante_scores.ultima_consulta_em`, guard de mascarado/inválido, dispatch do
  `ProcessarConsultaJob` reusando o pipeline). Config `clearance.full.consultas_incluidas` +
  `frescura_dias`. 7 testes verdes (`RegularidadeContraparteTest`). Sem billing/estorno neste nível.
- 2026-07-13 — **Fase 4 (surface) entregue + LIGADO EM PROD.** Bloco de regularidade no resultado
  (lote + avulsa), opt-in no lote (o `TIER='basico'` hardcoded no JS tornava o Full inalcançável),
  aviso de cobrança à parte no modal, certificado deixou de ser "em breve". **Bug real pego no
  render:** a empresa própria virava contraparte (e seria cobrada) — corrigido + teste de regressão.
  133 testes de clearance verdes.
- 2026-07-13 — **Fases 2, 3, 5 entregues.** Integração no `->then` do batch do clearance
  (`investigarPorLoteClearance` resolve a contraparte pelos snapshots do lote). Gate pela flag
  master. Billing per-CNPJ (`preco_regularidade_creditos`, default 5 un). Avulsa segue a flag; lote
  segue o tier. 10 testes verdes na suíte da Camada A + 27 testes de clearance afetados sem
  regressão. **Falta a Fase 4 (surface no resultado do clearance)** — hoje a regularidade já aparece
  nas telas que leem `participante_scores`. Backend pronto pra teste manual (flag on).
