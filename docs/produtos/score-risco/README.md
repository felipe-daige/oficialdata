---
status: concluido
atualizado: 2026-12-10
owner: OficialData
tags: [produtos, score-risco]
---

# Score de Risco (antes "Score Fiscal")

> **10/12/2026:** as telas `/app/score-risco` saíram com a área fiscal. O score segue calculado
> (`participante_scores`) e aparece nos perfis, dossiês e alertas de certidão.


## Score de Risco por eixos — 13/11/2026

- [x] Desenho B aprovado pelo Felipe: eixos (cadastral, fiscal, judicial, crédito, integridade,
      ambiental), o **pior eixo** define o risco, selo verde só com **2 eixos cobertos além do
      cadastral**, vertical é lente (ordem), não peso. Spec, regras e calibração:
      [`score-risco-eixos.md`](score-risco-eixos.md).
- [x] Motor `App\Services\Risco\{ClassificadorSinais, AvaliadorRisco, Eixo, Gravidade, Sinal}`;
      `RiskScoreService::avaliar()`/`detalharEixos()`/`metodologiaEixos()`.
- [x] `participante_scores.eixos`/`cobertura`/`metodologia_versao` (ALTER em prod 13/11/2026).
- [x] Telas, painel da consulta, dossiê PDF/XLSX, PDF do lote (agora também para advogado e
      imobiliária), exports do Score; CPF avaliado; `RiscoCreditoCpfService` removido.
- [x] Rota `/app/score-risco` (301 de `/app/score-fiscal/*`).
- [x] `score:backfill` rodado em 13/11/2026: 245 linhas na metodologia 2 (103 mudaram de classificação; lote 997/cliente 722 `baixo → critico`). Telas validadas em claro/escuro, desktop/celular (render headless).
- [x] Fase 2: eixo Imóvel — ônus da matrícula lida por IA, GeoSampa, CND de obra; CETESB áreas contaminadas no ambiental ([regras](score-risco-eixos.md#fase-2--eixo-imóvel-13112026)).

> 🔴 As seções abaixo sobre **pesos, média ponderada, piso por certidão e cobertura "CND Federal
> + 1"** descrevem o motor anterior a 13/11/2026 e estão **superadas** pelo Score por eixos. Os
> subscores das 5 certidões (`score_cnd_*` etc.) continuam gravados só para alertas e BI.

Log: 13/11/2026 — Dossiê de CPF (participante e cliente) passa a mostrar os blocos de fontes consultadas; selo `NAO_CONSULTADA` sai "Indisponível"; resumo sem nota quando inconclusivo.
Log: 13/11/2026 — Fase 2: eixo Imóvel (ônus da matrícula, GeoSampa, CND de obra).
Log: 13/11/2026 — Score Fiscal virou Score de Risco por eixos (caso lote 997: saía 0 · Baixo Risco com 113 protestos e recuperação judicial; agora sai Crítico).

## Leitura dos PDFs — 14/10/2026

- [x] Score e alertas em PDF: fichas por documento, motivos/subscores e materialidade; classificações preservadas. [Inventário, evidências e limites](../relatorios-pdf/pdf-executivo-redesign.md#revisão-integral-de-leitura--14102026).

Log: 14/10/2026 — Revisão PDF validada com exemplos renderizados locais; sem chamadas pagas ou substituição de documentos arquivados.


> Status: ✅ **em produção.** Conferido em 2026-08-15: o placeholder
> `DashboardController::scoreFiscalPlaceholder` **não existe mais**, `RiskScoreController` serve as
> 7 rotas de `/app/score-risco` (incluindo os 3 exports), e `participante_scores` tinha **682
> linhas** com dado real (242 em 13/11/2026, 132 delas de CPF). Não há simulação no controller — ele lê `ParticipanteScore`.
>
> ⚠️ O item "Score Fiscal real: substituir simulação do `RiskScoreController`" no backlog do
> `CLAUDE.md` está **vencido** — a substituição já aconteceu.

## Documentos neste diretório

> Índice gerado em 2026-08-15 — estes arquivos existiam sem estar linkados de lugar nenhum.
> Título e status vêm do próprio arquivo.

| Status | Doc | Assunto |
| ✅ `concluido` | [`score-risco-eixos.md`](score-risco-eixos.md) | Score de Risco por eixos — desenho aprovado e regras (13/11/2026) |
|---|---|---|
| ✅ `concluido` | [`credito-reforma-fundamentacao-legal.md`](credito-reforma-fundamentacao-legal.md) | Score de Crédito IBS/CBS — Fundamentação Legal e Fontes |
| ✅ `concluido` | [`credito-reforma.md`](credito-reforma.md) | Score de Crédito IBS/CBS (Reforma Tributária) — Spec |
| ✅ `concluido` | [`exportacoes.md`](exportacoes.md) | Exportações do Score Fiscal |
| ✅ `concluido` | [`icone-painel-consulta.md`](icone-painel-consulta.md) | Ícone de risco no painel de consulta (`/app/consultas`) — alinhado ao score canônico |

## Contexto

O motor `RiskScoreService` já existia (ponderado, 8 categorias, classificador, persistência,
estatísticas) mas **nunca foi ligado a dados reais**: a rota era um placeholder, `participante_scores`
estava vazia e `atualizarScore()` não era chamado em lugar nenhum. Além disso, o motor lia um shape
*flat* (`$dados['cnd_federal'] = "NEGATIVA"`) incompatível com o shape *aninhado* que a camada de
consultas grava em `consulta_resultados.resultado_dados` (`cnd_federal => ['status'=>..., ...]`).

## Escopo desta entrega — "Score de Regularidade"

Pondera **apenas as 5 categorias com fonte de dado real em plano ativo** (ver `RiskScoreService::$pesos`):

| Categoria | Peso base | Fonte (`resultado_dados`) |
|---|---|---|
| Cadastral | 0.15 | `situacao_cadastral` (Gratuito+) |
| CND Federal | 0.20 | `cnd_federal` |
| CND Estadual | 0.15 | `cnd_estadual` |
| FGTS | 0.10 | `crf_fgts` |
| Trabalhista (CNDT) | 0.10 | `cndt` |

> **Compliance/sanções (CGU CNC + CNJ improbidade) saiu do cálculo** — ver dívida técnica abaixo.
> `scoreCompliance()` ainda é computado e persistido em `score_compliance`, mas **não entra no total
> ponderado nem no detalhamento** (removido de `$pesos`).

**Renormalização dinâmica:** para cada consulta o score é a média ponderada **só sobre as categorias
presentes** (com dado avaliável), com os pesos renormalizados para somar 1.0 sobre elas. Categorias
não consultadas ou INDETERMINADAS **não entram no denominador** (não puxam o score pra 50). Isso
trata naturalmente os tiers de plano (Gratuito = só cadastral; Due Diligence = todas).

**Mapeamento de subscore (0 = ótimo … 100 = pior), via `App\Support\CertidaoBadge`:**
- Regular (verde) → 0
- Irregular (vermelho) → alto (CNDs 70; sanção/condenação 100; situação inapta/baixada/nula 100; suspensa 50)
- INDETERMINADO (âmbar) → **excluído** (fonte oficial não emitiu ≠ irregular; mesma regra do CND Federal 611)
- Não consultada / neutro → **excluído**

## DÍVIDA TÉCNICA — Sanções (fora do cálculo)

`Sanções/compliance` (`cgu_cnc` + `cnj_improbidade`, peso base 0.15) **não pesa no score** hoje: as
fontes CGU CNC e CNJ Improbidade **estão implementadas**, mas só integram o plano `due_diligence`, que
está **inativo** (`PlanoCatalog::due_diligence.is_active = false`). Sem plano ativo consumindo-as, o
subscore vinha sempre "não avaliado" e só poluía o detalhamento. `scoreCompliance()` continua
computando e o valor é persistido em `score_compliance` para uso futuro — apenas não entra no total nem
no display. Removido de `RiskScoreService::$pesos` no commit `79eb946` ("remove Sanções do score"); a
renormalização dinâmica cuida do resto. Para reintroduzir, basta reativar `due_diligence` e recolocar o
peso da categoria em `$pesos`.

> **ESG (trabalho escravo / IBAMA) e Protestos foram REMOVIDOS do sistema (2026-07-07)** — eram legado
> sem fonte, nunca consultados. Fonte, colunas de score, views, exports e menções de UI foram
> apagados. Não reintroduzir como "em breve".

## Fases

- [x] **F1 — Adapter + renormalização dinâmica** (`RiskScoreService`, TDD unit). Lê o shape aninhado
      reusando `CertidaoBadge`; pesos só sobre categorias presentes.
      Testes: `tests/Unit/RiskScoreServiceTest.php` (11).
- [x] **F2 — Persistência no fechamento do lote** (`FecharLoteService::persistirScores` →
      `atualizarScore` por participante a partir do `resultado_dados`). Clientes ficam fora (tabela
      é por `participante_id`). Colunas `score_*` viraram nullable (null = não avaliado; ALTER manual
      na prod + migration editada). `atualizarScore` NÃO toca o Participante (regra CLAUDE.md).
      Testes: `tests/Feature/ScoreFiscalPersistenciaTest.php` (4).
- [x] **F3 — Trocar placeholder pela rota real** `RiskScoreController@index`/`show` (`app.risk.index`
      / `app.risk.show`); removidos os métodos de simulação (`consultar`/`atualizarEmLote`/
      `simularDadosConsulta`); subscores "não avaliado" no
      `show`; volume vindo do EFD por `participante_id` (efd_notas não tem split emit/dest).
      **Index dividido em dois grupos:** "Consultados" (com score, ordenado por risco desc, nulls
      last; paginação `page`) e "Não consultados" (sem score ainda; paginação `nc`) — senão os
      poucos avaliados ficam enterrados no meio de todos os participantes do EFD.
      Testes: `tests/Feature/ScoreFiscalViewTest.php` (3).
- [x] **F4 — matriz de produtos do Due Diligence** (`consulta/nova`):
      `Sanções (CGU) · Improbidade (CNJ) (em breve)`.
- [x] **F6 — Score também para CLIENTES + backfill do histórico + lista só CNPJ** (2026-06-06):
      `participante_scores` virou polimórfico (add `cliente_id` nullable + unique parcial; Postgres
      trata NULL como distinto; ALTER manual na prod). `RiskScoreService::atualizarScoreCliente`,
      `FecharLoteService` persiste participante E cliente, `Cliente::score()`. Comando
      **`score:backfill`** (`--user`, `--dry-run`) recalcula o histórico — consultas fechadas antes
      da feature não tinham score. Index agora lista de `ParticipanteScore` (consultados, com coluna
      Tipo Participante/Cliente) + união participantes/clientes sem score (não consultados),
      **filtrando só CNPJ (14 dígitos), sem CPF**. Rodado na prod: BORGES (participante) + HIDRATOP
      (cliente) aparecem. Detalhe de cliente (página `show`) ainda é só de participante — pendência.
- [x] **F8 — CPF em contexto próprio de risco de crédito** (2026-07-13): as listas e KPIs do
      Score Fiscal continuam exclusivos de CNPJ. CPFs aparecem abaixo, numa seção separada de
      risco de crédito, sempre como `Não avaliado` enquanto não houver fonte autorizada de crédito.
      Movimentação EFD comprova relacionamento comercial, mas não vira score. A ficha e os dossiês
      PDF/XLSX não oferecem Consulta CNPJ nem fabricam a classificação `Médio` para CPF.
- [x] **F7 — Badge de situação cadastral em "Regularidade & Score"** (2026-07-02): a situação
      já pesava 15% no score (`scoreCadastral`: ATIVA=0, SUSPENSA=50, INAPTA/BAIXADA/NULA=100)
      mas o bloco "Dados cadastrais" não tinha badge — só as certidões apareciam na lista de
      regularidade. `ResultadoDetalhePresenter::blocoCadastro` agora emite badge com a MESMA
      régua do subscore (verde/âmbar/vermelho), propagando para dossiês PDF e telas web que
      consomem `blocos()`. Nenhuma mudança no cálculo do score.
- [ ] **F5 — Validação manual com massa real** (rodar consultas reais e conferir o score na tela).

## Piso de classificação por certidão positiva (2026-07-04)

**Problema:** o score é uma média ponderada renormalizada. Uma única certidão Positiva era
**diluída** pelas demais categorias regulares e classificava o alvo como "baixo risco". Ex. real
(BRENCO, `08070566001769`): só a CND Estadual positiva → `70 × 0,15 / 0,70 = 15` → **baixo**.
Fazendo a conta para cada certidão isolada (resto regular), **nenhuma** tirava o alvo de "baixo":
Federal `20`, Estadual `15`, FGTS `7`, CNDT `6` (limiar baixo = ≤20).

**Correção — piso, não reponderação** (`RiskScoreService::pisoPorCertidoes` + `classificarComCobertura`):
o **score numérico continua igual** (para ranking/detalhe), mas a **classificação** recebe um piso.
`classificação_final = max(classificação_ponderada, piso)`. O piso também vence "inconclusivo" — um
débito conhecido nunca é "Consulta incompleta".

**`inconclusivo` se lê "Consulta incompleta" (2026-09-25; antes "Risco Não Conclusivo").** Cobertura
mínima = CND Federal **+ mais 1** certidão (Estadual, FGTS ou CNDT) — não "+2", como vários textos
diziam. O nome antigo soava como alerta quando é falta de dado. O selo nunca vai sozinho:
`RiskScoreService::faltaParaConcluir()` diz o que consultar, e é o `alerta_motivo_curto` do painel. Fonte única da gravidade: `RiskScoreService::GRAVIDADE_CERTIDAO`
(reusada pela severidade do alerta `certidao_positiva`).

| Sinal irregular (avaliado) | Piso de classificação |
|---|---|
| CND Federal positiva | alto |
| CND Estadual positiva | alto |
| FGTS/CRF positiva | médio |
| CNDT positiva | médio |
| Cadastral SUSPENSA (subscore 50) | alto |
| Cadastral INAPTA/BAIXADA/NULA (subscore 100) | crítico |

"Positiva" segue o padrão `CertidaoBadge`: **"Negativa" e "Positiva com efeitos de negativa" são
REGULARES**; só "Positiva" pura dispara. Subscore `> 0` = irregular; `0` = regular; `null` = não avaliado.

**UI:** a lista de Riscos (`RiskScoreController@index`) passou a ordenar por **classificação primeiro**
(crítico→baixo), depois pelo score numérico — senão um alvo com piso "alto" mas score numérico baixo
ficaria enterrado no fim. Backfill da classificação persistida rodado uma vez (recalcula sozinho a cada
nova consulta via `persistirScore`; o comando `score:backfill` também reaplica o piso).

Testes: `tests/Unit/RiskScoreCoberturaTest.php` (casos de piso por certidão + cadastral).

## Barra de detalhamento + metodologia no PDF (2026-07-12)

**Fix da barra de subscore** (todas as superfícies que usam as partials `_score-detalhamento` —
web: minha-empresa, risk/show, monitoramento/participante, clientes/show; PDF: dossiê e
consulta-lote): a fórmula antiga era `largura = 100 − score` (barra = regularidade), o que deixava
o **pior caso (BAIXADA, subscore 100) com barra VAZIA** — lia-se como "sem dado". Nova regra:
**regular (0) = barra cheia verde; irregular preenche PELO RISCO** (SUSPENSA 50 = meia barra âmbar,
BAIXADA 100 = cheia vermelha). Cor desambigua os dois extremos. Caso real: FORZA MANUTENCOES
(participante 1787, BAIXADA por incorporação, score 100/crítico) aparecia sem nada no detalhamento.
Regressão cravada em `ScoreDetalhamentoPartialTest` ("irregular preenche a barra PELO RISCO").
Em 2026-07-12 a mesma regra foi aplicada também à barra agregada do resumo do dossiê PDF
(`reports/dossie/_resumo.blade.php`): `score_total=100` agora renderiza barra cheia vermelha
em vez de `width:0%`. Regressão coberta em `Participantes/DossiePdfTest`.

**Seção "Como o risco é classificado" no PDF do Score Fiscal** (`reports/risk-score.blade.php`):
metodologia explícita em 3 blocos — (1) fontes/pesos/penalidades, (2) faixas do score total,
(3) pisos por irregularidade conhecida — + regra de cobertura mínima. Fonte única:
`RiskScoreService::metodologia()` lê pesos, `penalidadeIrregular`, faixas e `GRAVIDADE_CERTIDao`
reais do service — mudou a regra no código, o PDF acompanha sem editar view. Testes em
`RiskScoreExportTest` (valores do service + render da seção).

## Detalhe do participante — UX (2026-07-12)

`/app/score-risco/participante/{id}` (`RiskScoreController::show` + `risk/show.blade.php`)
reformada em série de commits (`14d4c7c`…`2549f3b`):

- **Headline pela classificação persistida** (não pela faixa numérica): piso por certidão
  positiva/baixada aparece com nota "classificação elevada por irregularidade conhecida".
- **Certidões estruturadas**: "Dados da Última Consulta" deixou de ser dump JSON — renderiza os
  blocos do `ResultadoDetalhePresenter` (mesmo partial da Consulta CNPJ), server-side.
- **Badges**: situação cadastral (BAIXADA em **vermelho crítico #b91c1c** — era cinza apagado;
  também na ficha do monitoramento), regime e papel comercial (Fornecedor/Comprador/Ambos pelas
  notas EFD).
- **Crédito IBS/CBS**: banner "Como é calculado" com os números reais (potencial = volume ×
  alíquota; em risco = potencial × (1−fator); tabela de fatores) + **período coberto** pelo
  volume EFD (MIN/MAX emissões, mesmo filtro dedup) — o valor é acumulado do acervo, não taxa anual.
- **Origem**: `ParticipanteOrigem` deriva a fonte pelo vínculo real com a importação, priorizando
  `importacao_efd_id` e o tipo/arquivo EFD; só exibe "Manual" quando a origem manual é explícita.
- **Fix 404**: `/app/consultas` não existe (rota é `/app/consultas`) — corrigido em
  risk/show, risk/index, partial `_score-detalhamento` e detalhe AJAX. Botão do detalhe
  pré-seleciona o CNPJ (`?participantes={id}`).
- **Dossiê PDF** (download, sem data-link) e **metodologia expansível** (`<details>` reusando
  `RiskScoreService::metodologia()` — paridade com o PDF). Largura total do shell (`w-full`, desde 2026-08-16).
- **Card "CNPJs em Risco Crítico"** (2026-07-12): passou a exibir o motivo ao lado do score
  (`ParticipanteScore::motivo_principal_risco`), derivado dos subscores persistidos: situação
  cadastral irregular, CND Federal/Estadual positiva, FGTS/CRF positivo ou CNDT positiva. Se houver
  mais de um sinal, a UI mostra o principal e mantém a lista completa no `title`.

Aberto (brainstorm 2026-07-12): alertas ativos do CNPJ na tela, status/CTA de monitoramento,
evolução histórica do score (exige recalcular por consulta), cruzamento com clearance
(canceladas escrituradas), seletor de período no volume/crédito.

## CPF — risco de crédito (2026-07-13)

O Score Fiscal de CNPJ não é reutilizado para CPF. `RiscoCreditoCpfService` retorna um contrato
sem nota (`score_total = null`, `classificacao = nao_avaliado`) e explica os dados que faltam:
histórico de pagamento/atraso, renda ou capacidade, restrições financeiras e uma fonte de crédito
autorizada. Quantidade, valor e período das notas ficam visíveis apenas como contexto comercial.
Essa mesma semântica é usada na ficha do participante, no detalhe do Score de Risco e nos dossiês
PDF/XLSX.

**Gotcha OPcache (2026-07-12):** 500 "Call to undefined method ResultadoDetalhePresenter::regimeDisplay()"
com o método existindo — OPcache do processo web preso em bytecode velho (mtime preservado engana
a revalidação); CLI enxergava normal. Fix: `docker restart oficialdata-app-1`. Ver memory
`project-env-bind-mount-inode`.

## Decisões em aberto

- ~~Clientes não são pontuados~~ — falso desde a F6 (2026-06-06): `participante_scores` é
  polimórfico (`participante_id` ou `cliente_id`). Corrigido em 13/11/2026.
- Incluir sinais do EFD (saúde fiscal própria) num score combinado é um produto separado — fora daqui.
