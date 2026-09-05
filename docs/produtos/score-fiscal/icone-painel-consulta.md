---
status: concluido
atualizado: 2026-07-14
owner: OficialData
tags: [produtos, score-fiscal, icone-painel-consulta]
---

# Ícone de risco no painel de consulta (`/app/consultas`) — alinhar com o Score Fiscal

> Status: **em implementação** (2026-07-14). Origem: pedido do Felipe — "verifique se o ícone ao lado
> confere com o cálculo de risco de score; não dá pra falar que tá tudo bem só com situação cadastral;
> precisa de padrão mínimo com tooltip avisando que precisa de mais consultas; motivo do crítico/médio
> visível fora do tooltip".

## Diagnóstico (auditoria em prod, 2026-07-14)

O ícone da lista era gerado por `ConsultaController::buildParticipanteAlertData` — uma heurística
paralela ao score canônico (`RiskScoreService` + `participante_scores`). Três defeitos comprovados:

1. **Check verde mentiroso (327 casos):** participante só-cadastral ganhava ✓ verde "Consultado sem
   alertas críticos" enquanto o score canônico diz `inconclusivo` (cobertura mínima: CND Federal +
   2 certidões). E 1 caso com ✓ verde e score **alto** (participante 1526 — CND Estadual positiva;
   a heurística só olhava CND Federal).
2. **Falso "Risco crítico" por parse de data (3 casos):** `Carbon::parse('05/08/2026')` interpreta
   `m/d/Y` (8 de maio, não 5 de agosto). CND "POSITIVA COM EFEITOS DE NEGATIVA" válida até ago/out
   aparecia vencida → X vermelho (participantes 1529, 1513, 1531).
3. **Fonte errada:** o ícone lia só o **último** `ConsultaResultado`; consulta parcial posterior
   "esquecia" certidões anteriores. `participante_scores.dados_consultados` faz merge (fonte única —
   o filtro "regularidade" da MESMA tela já lê de lá via `regularidadePorParticipante`).

## Decisão

- **Fonte única:** ícone, chip e badge CND leem `participante_scores.dados_consultados` (merge),
  com fallback on-the-fly pelo último resultado quando não há linha de score (legado pré-cutover).
- **Classificação recomputada na leitura** (`calcularScores` + `classificarComCobertura` sobre o
  merge) — regra atual do service sempre vale (ex.: piso por certidão positiva, introduzido depois
  de parte das linhas persistidas), sem backfill.
- `alerta_nivel` passa a ser a classificação canônica: `critico | alto | medio | baixo |
  inconclusivo | nao_avaliado | nunca_consultado`. Labels/cores de
  `RiskScoreService::getLabelClassificacao/getCorClassificacao`.
- **Padrão mínimo:** cadastral-only → `inconclusivo` (nunca ✓ verde). Tooltip e texto inline avisam
  que faltam certidões para um score real.
- **Motivo visível fora do tooltip:** chip colorido + motivo curto na linha (ex.:
  "ALTO RISCO · CND Estadual positiva") para `critico/alto/medio`; texto discreto para
  `inconclusivo`. Motivos derivados em `RiskScoreService::motivosIrregularidade()` (fonte única,
  labels de `categoriaLabels()`).
- **Certidão vencida não muda a classificação** (score classifica status, não frescor) — vira
  aviso no detalhe: "CND Federal vencida em dd/mm/aaaa — reconsulte". Frescor de consulta já tem
  badge próprio na linha.
- **Datas d/m/Y:** novo `App\Support\DataBr::parse()` é o parse canônico. `AlertaCentralService`
  e `EstimarRegimeIndefinido` migrados no mesmo commit; `MinhaEmpresaController` ficou de fora
  (arquivo carrega mudanças de outra task em andamento — migrar quando ela fechar).
- Aba Clientes: score resolvido por `cliente_id` OU participante equivalente (mesmo documento),
  o mais recente vence.

## Fases

- [x] Diagnóstico + auditoria prod (matriz ícone × classificação)
- [x] `DataBr::parse` + motivos/cobertura no `RiskScoreService`
- [x] `ConsultaController`: `buildParticipanteAlertData` lendo score canônico (participantes + clientes); badge CND com merge + data corrigida
- [x] `consulta-lote.js`: mapa de ícones por classificação + chip inline com motivo + painel de detalhes
- [x] Testes Feature (regressões: 1526 verde→alto, datas d/m/Y, cadastral-only nunca verde, merge parcial)
- [x] Render/screenshot dos estados do chip

## Testes

`tests/Feature/ConsultaPainelAlertaScoreTest.php`

## Decisões em aberto

- Migrar a última cópia local do parse d/m/Y (`MinhaEmpresaController::~340`) para `DataBr::parse`
  quando a task que está mexendo nesse arquivo fechar.
- CND badge "Positiva c/ efeito" continua âmbar informativo (CertidaoBadge classifica como regular
  para o score — nuance visual mantida de propósito).
