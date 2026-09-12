---
status: concluido
atualizado: 2026-06-04
owner: app/Laravel
tags: [produtos, bi, ampliacao-apuracao-cfop-export]
---

# BI Fiscal — Ampliação: Apuração × Notas, CFOP analítico, Export CSV

> **Status:** código concluído (2026-06-04) — 13 testes verdes (36 assertions), pint limpo, code review final sem achados Critical/Important. 1 nit do review corrigido (cfopRanking double-count PIS/COFINS por cfop×tipo). Falta só validação manual de browser.
> **Owner:** app/Laravel
> **Branch:** `feat/bi-apuracao-cfop-export` (criada de `feat/teto-premium-trial`, NÃO de `main` — ver Aprendizados). Não mergeada, não pushada.
> **Pré-req:** dados EFD extraídos e auditados (✅), camada canônica `EfdAgregadorService` (F1–F9 ✅).

## Contexto

O BI Fiscal (`/app/bi/dashboard`, `BiController` + `BiService` + `bi.js` + `index.blade.php`) já
está maduro: 7 abas (Faturamento, Compras, Tributos, EFD, Participantes, Riscos, Tributário EFD),
toda métrica passando pela query canônica `EfdAgregadorService` (Q-MOV / Q-CARGA), auditada nas
frentes F1–F9 (`project_validacao_confiabilidade_efd_f1`).

Dos 5 objetivos originais do roadmap ("apuração × notas, ranking, CFOP, resumo tributário,
exportação"), **ranking e resumo tributário já existem**. Esta task fecha os 3 gaps reais:

1. **Apuração × Notas** (gold) — declarado ao fisco vs computado das notas, **analítico
   multi-período**. Não duplica o Resumo Fiscal (`ResumoFiscalService::getCruzamentosData`, que é
   per-competência/cliente, visão executiva de 1 mês).
2. **CFOP analítico no BI** — ranking + carga + descrição CONFAZ + tendência. O Dashboard de
   Notas tem listagem por CFOP; aqui é a leitura analítica.
3. **Exportação CSV por aba** — não existe export em nenhuma aba hoje.

### Decisões de brainstorming (2026-06-04)

| Tema | Decisão |
|---|---|
| Apuração × Notas | Aba analítica **multi-período** reusando `EfdAgregadorService` (apurada vs débito-saída). Resumo Fiscal continua sendo a visão executiva de 1 competência. |
| Export | **CSV nativo, por aba.** UTF-8 + BOM + separador `;` (Excel BR). Sem nova dependência composer (evita rebuild da imagem Docker; `vendor/` não é montado). Segue padrão `ConsultaReportService`. |
| CFOP | Cobre as 4 dimensões: ranking valor/qtd entrada×saída · carga por CFOP · descrição CONFAZ · tendência mensal (top 5). |
| Mapa CFOP | **Top ~120 usados + fallback por família.** `config/cfop.php`. Completar depois se necessário. |

## Princípios herdados (não reabrir)

- **Dedup de origem (P1) só em valor/contagem de nota, NUNCA na leitura de tributo.** ICMS vem do
  C190 (`efd_notas_consolidados`); PIS/COFINS dos itens origem `contribuicoes`. Excluir
  `cancelada` (P4). Ver `project_validacao_confiabilidade_efd_f1` e `EfdAgregadorService`.
- CFOP analítico lê **valor do C190** (item fiscal do perfil B tem ICMS≈0 — P2).
- TDD obrigatório mesmo em fix de 1 linha. `tests/` **não é montado** → `docker cp` antes de rodar.
- Filtros seguem o padrão visual já existente no BI (período + cliente no header).
- Badges: cor sempre `style="background-color:#hex"` inline (Tailwind v4 oklch).

## Arquitetura

```
EfdAgregadorService (camada canônica — adicionar métodos)
  + cargaTributariaApuradaMensal()      gold declarado por mês
  + cfopRanking()                        por CFOP: valor, qtd, ICMS/ST/IPI (C190) + PIS/COFINS (itens contrib)
  + cfopMensal()                         mesma quebra agrupada por mês (tendência)
        │
BiService (consumo — adicionar métodos finos que formatam + cruzam)
  + getApuracaoVsNotas()                 merge apurada × débito-saída por mês + Δ% + flag
  + getCfopAnalitico()                   ranking + carga + descrição (config/cfop.php) + concentração
  + getCfopTendencia()                   top N CFOPs no tempo
  + exportarAba($aba, filtros)           monta linhas CSV reusando os getters existentes
        │
BiController (endpoints AJAX + 1 de export)
  + apuracaoNotas()   GET /app/bi/apuracao-notas
  + cfop()            GET /app/bi/cfop
  + exportar()        GET /app/bi/exportar?aba=...   (streamDownload CSV)
        │
index.blade.php   + 2 abas (Apuração × Notas, CFOP) + botão "Exportar CSV" por aba
bi.js             + render das 2 abas (ApexCharts) + handler de export
config/cfop.php   mapa CFOP (top usados) + helper de fallback por família
```

## Plano de fases

### Fase 0 — Setup
- [ ] Branch `feat/bi-apuracao-cfop-export`.
- [ ] Confirmar massa de teste (HIDRATOP user 1, cliente 82, 14 EFDs jan–jul/2024).

### Fase 1 — Apuração × Notas
- [ ] `EfdAgregadorService::cargaTributariaApuradaMensal()` — ICMS/ST por `periodo_inicio`;
      PIS/COFINS via importação. Verificar se filtro por `cliente_id` é viável (apuração é
      per-importação; checar `efd_importacoes.cliente_id`).
- [ ] `BiService::getApuracaoVsNotas()` — merge mensal, Δ R$/% por imposto, flag 🟢<2% 🟡2–10% 🔴>10%.
- [ ] `BiController::apuracaoNotas()` + rota.
- [ ] Aba na view: KPIs (declarado/computado/Δ) + gráfico barras + tabela mensal.
- [ ] `bi.js`: render.
- [ ] Testes Pest: apurada-mensal bate com `efd_apuracoes_*`; Δ% correto; gold C190 saída
      ICMS = R$ 415.046,03 (E110) como âncora.

### Fase 2 — CFOP analítico
- [ ] `config/cfop.php` — ~120 CFOPs + helper `descricaoCfop($cod)` com fallback por família.
- [ ] `EfdAgregadorService::cfopRanking()` + `cfopMensal()`.
- [ ] `BiService::getCfopAnalitico()` + `getCfopTendencia()`.
- [ ] `BiController::cfop()` + rota.
- [ ] Aba na view: tabela ranking (cód+descrição, valor, qtd, entrada/saída, carga) + gráfico
      barras + gráfico tendência top 5.
- [ ] `bi.js`: render.
- [ ] Testes Pest: valor do C190 (não itens fiscais); PIS/COFINS dos itens contrib; descrição
      resolve via mapa e via fallback.

### Fase 3 — Export CSV
- [ ] `BiService::exportarAba()` (ou montagem no controller) — reusa getters por aba.
- [ ] `BiController::exportar()` — `streamDownload`, UTF-8 BOM, `;`, filename com aba+data.
- [ ] Botão "Exportar CSV" no header de cada aba + handler `bi.js` (respeita período/cliente).
- [ ] Testes Pest: header correto, BOM presente, separador `;`, linhas batem com o getter.

### Fase 4 — Fechamento
- [ ] `docs/backlog.md` atualizado.
- [ ] Atualizar este doc (seção Aprendizados).
- [ ] Validação manual com massa real (roteiro abaixo).
- [ ] `./vendor/bin/pint`.

## Roteiro de validação manual
- [ ] Apuração × Notas: meses com EFD ICMS+PIS/COFINS mostram declarado≈computado (Δ baixo);
      mês só com 1 tipo mostra Δ alto coerente.
- [ ] CFOP: top CFOPs batem com o esperado (ex.: 5916 = R$ 7,87mi conhecido da auditoria F3);
      descrição aparece nos comuns, família no resto.
- [ ] Export: cada aba baixa CSV que abre no Excel BR sem mojibake; valores batem com a tela.
- [ ] Filtro período/cliente afeta as 2 abas novas e os exports.

## Decisões em aberto
- Limiares de divergência (2% / 10%) — confirmar com massa real; ajustáveis em constante.
- Filtro por cliente na apuração: viável só se `efd_importacoes` tiver `cliente_id` confiável;
  senão a aba Apuração × Notas ignora o filtro de cliente (documentar na UI).
- IPI declarado = 0 no perfil comercial (E520 em jsonb, fora de escopo) — mostrar como "—".

## Aprendizados (execução 2026-06-04)

- **Base de branch — `main` estava MUITO atrás.** Toda a fundação do BI (`EfdAgregadorService` 294 linhas, `BiService` pós-F1 com 26 refs a `$this->efd`, BI maduro + paginação) vive em `feat/teto-premium-trial`, **não em `main`**. Branchear de `main` deixou o working tree sem o service; um subagente "recriou" o arquivo do zero (stub) achando que não existia. Corrigido recriando a branch a partir de `feat/teto-premium-trial`. **Lição:** antes de branchear, verificar onde a dependência do plano realmente está commitada (`git cat-file -e <branch>:<arquivo>`), não assumir que `main` está em dia.
- **Massa real encolheu vs a memória.** A memória citava 14 EFDs / ICMS 415k / 7 meses; o banco `fiscaldock` (user 1) hoje tem **1** apuração ICMS (jan/2024 = R$ 36.640,20) e **0** apurações PIS/COFINS. O cruzamento Apuração × Notas funciona certo nesse cenário esparso: ICMS declarado == computado == 36.640,20 → flag verde (gold 1:1 C190=E110); PIS/COFINS = 0 por falta de dados. CFOP real: 24 CFOPs distintos, descrições CONFAZ resolvendo (5916, 5405...), tributos computados (6102 = R$ 33k).
- **Comparação apuração = bruto×bruto** (não líquido): ICMS `icms_tot_debitos`, PIS/COFINS `*_nao_cumulativo + *_cumulativo`. O `cargaTributariaApurada` que já existia usa o líquido "a recolher" — método NOVO `cargaDeclaradaBrutaMensal` foi necessário.
- **`cliente_id` existe direto** em `efd_apuracoes_icms`/`efd_apuracoes_contribuicoes` → filtro de cliente na aba Apuração × Notas é viável (decisão em aberto resolvida).
- **PIS/COFINS apuração não tem coluna de período** → competência derivada via `MIN(data_emissao)` das notas da importação (cada SPED PIS/COFINS = 1 mês).
- **Schema (gotchas de teste):** `efd_notas` exige `numero` (NOT NULL) e `importacao_id` (NOT NULL); `efd_notas_consolidados` exige `cst_icms` (NOT NULL). `efd_notas.cancelada` **existe** (não remover de inserts). Testes rodam no DB separado `oficialdata_test` (phpunit.xml) — sem risco pra produção; mas todo teste com DB precisa de `uses(RefreshDatabase::class)`.
- **Helpers reais do `bi.js`** (o plano tinha placeholders): `setKpi(id,val)`, `renderChart(id, options)` (já aplica `mobileChartOptions` e destrói/recria — não usar `new ApexCharts`), `formatCurrency`, `formatAxisCurrency`, `setEmptyChart`. NÃO existe `formatBRL`.
- **Testes pré-existentes que falham no container (NÃO regressão):** `BiControllerTest` (7, espera `periodoAtivo` que o `index()` não tem nesta branch — cópia stale) e `BiEndpointsTest > bi page does not have version querystring` (a view cache-busta `bi.js` com `?v=filemtime`). Ambos ambientais, ver `feedback_tests_nao_montado`.

## Pendências
- Validação manual de browser: abrir `/app/bi/dashboard`, abas "Apuração × Notas" e "CFOP"; testar os botões "Exportar CSV" das 4 abas (abrir no Excel BR sem mojibake); conferir filtro período/cliente.
- Stash `stash@{0}` (`Participante documento null-safety`) foi separado da branch — reaplicar onde fizer sentido.
- Push/merge a cargo do usuário (ver `reference_git_remote_correto`).
