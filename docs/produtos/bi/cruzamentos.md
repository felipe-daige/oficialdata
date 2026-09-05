---
status: em-andamento
atualizado: 2026-08-15
owner: OficialData
tags: [produtos, bi, cruzamentos]
---

# BI — Cruzamentos Planejados

> **Status:** ✅ FASE 4 COMMITADA (`304148d`, 2026-07-11, data-ready) — ICMS-ST × regime + estoque H010 × movimentação, ambos degradando pra empty-state (base sem massa). Fases 2+3 em `80ce55a`; fase 1 em `22459c7`. Suíte Bi 96 passed. Falta validação visual no browser + push.
>
> **Atualização de 2026-08-15 (o n8n morreu no meio desta doc):**
> - As "22 falhas pré-existentes" da suíte **acabaram** — a árvore fecha em 4349 ✓ / 0 falhas
>   (`cb4568a4`, 2026-08-15).
> - **Bloco H:** a tabela `efd_estoque` **existe** (0 linhas) e o `CruzamentosEfdInternosService` já
>   lê dela — o que falta é a **extração**: não há `HandlerH010` em
>   `app/Services/Efd/Handlers/`. Continua bloqueado por massa + handler, não por tabela.
> - **M800 deixou de ser limitação.** `HandlerApuracaoM` trata `M400/M410` **e** `M800/M810`
>   (COFINS não tributado) desde a migração para o motor Laravel. O cruzamento "receitas não
>   tributadas" pode deixar de ser PIS-only — é a próxima melhoria natural desta página.
> **Export A4 (2026-07-12):** relatório PDF do cruzamento — ver "Fase 5" abaixo. Suíte Bi + Entitlements 209 passed.
> **Backlog:** `docs/backlog.md` → "BI cross consultas × clearance"

## Fase 1 — entregue (Consultas × Clearance)

`CruzamentosConsultasClearanceService` + página `/app/bi/cruzamentos` (`BiCruzamentosController`) + card-resumo "Risco de fornecedores" em `/app/clearance/alertas` (só aparece com risco) + item na sidebar.

Cruzamentos implementados:
1. **Fornecedor com certidão/situação irregular × volume de compras** — situação cadastral (BAIXADA/INAPTA/SUSPENSA/NULA) ou CND Federal/Estadual/CNDT positiva, via `participante_scores` (fonte única com Score/Alertas desde 2026-07-04), cruzado com compras dele.
2. ~~Fornecedor sancionado (CEIS/CGU)~~ — REMOVIDO 2026-07-07 junto com as fontes CGU/CNJ.
3. **Nota cancelada na SEFAZ × situação do emitente** — `nfe_consultas.status = CANCELADA` (esparso; depende do clearance em lote).

## Fase 2 — entregue (2026-07-11): compras XML + período + drill

- **Compras = EFD + XML.** EFD: entradas não canceladas com dedup P1 **escopado ao participante** (`BiService::dedupParticipanteSql` — regra canônica de MOVIMENTO, converge com ficha/dossiê/Score; antes era `origem_arquivo='fiscal'` cru). XML: `tipo_nota=ENTRADA`, `finalidade != devolução` (mesma expressão do `BiService::getTopFornecedores`), casado por `emit_documento`; chave que já existe em `efd_notas` fica FORA (**EFD vence**, espelha `NotaFiscalService::listarUnificadas`).
- **Filtro de período** (`data_inicio`/`data_fim` sobre `data_emissao`) em compras EFD+XML, canceladas SEFAZ (linhas sem data ficam fora quando o período é aplicado) e drill. Canceladas também ganharam filtro `cliente_id`.
- **Drill-down por documento**: `GET /app/bi/cruzamentos/fornecedor/{participante}/notas` (`fornecedorNotas`, JSON, gate `bi_completo` no controller, 404 cross-user, limite 100 docs por emissão desc) + expand na linha do fornecedor (script inline `window.cruzamentosDrill`, padrão catalogo-itens; badge EFD/XML, link "Abrir" para `/app/notas?busca={chave}` com `data-link` — delegação do SPA cobre elemento dinâmico).
- **Diagnóstico** agora conta fornecedores por documento em EFD **e** XML.
- Testes: `tests/Feature/Bi/BiCruzamentosFase2Test.php` (9) + suíte Bi inteira verde (82 passed / 327 assertions). Deploy: `route:cache` + `view:clear` aplicados em prod.

## Fase 3 — entregue (2026-07-11): EFD-internos

`CruzamentosEfdInternosService` (novo) + 2 seções na página. Flags de divergência via `CruzamentoApuracaoService::classificarFlag` (limites canônicos verde ≤2% / amarelo ≤10% / vermelho).

1. **Receitas não tributadas (M400) × CST das saídas** — declarado = soma `PIS_RECEITA_TOTAL` do jsonb `pis_nao_tributado->M400` (competência via `efd_importacoes.periodo_inicio`, fallback min `data_emissao`); computado = itens de saída com `cst_pis IN (04..09)` do arquivo **contribuicoes** (não cancelada). **Convergência validada ao centavo na massa real** (user 1: 7 meses 0% exato; user 4: mar/2025 -9,45% amarelo e jun/2025 -17,63% vermelho — divergências REAIS). PIS-only por herança do n8n; **desde o motor Laravel o `HandlerApuracaoM` também persiste M800/M810** (COFINS), então estender é possível (nota de 2026-08-15).
2. **Retenções na fonte (F600) × fonte pagadora × regularidade** — agrupado por `efd_retencoes_fonte.cnpj`, join `participantes` (user+documento), regularidade da projeção canônica `participante_scores` via `CruzamentosConsultasClearanceService::motivosIrregularidade` (tornado público — mesma classificação do cruzamento de fornecedores). Badges: Regular / motivos vermelhos / Não consultada. Nome linka pra ficha do participante.

**Decisões fase 3:**
- **Não duplicar** o declarado×notas de ICMS/PIS/COFINS nem o retido×deduzido agregado — já vivem no Resumo Fiscal via fonte única `CruzamentoApuracaoService`/`ResumoFiscalService`; a página só linka.
- **Fora por falta de dado:** estoque H010 (bloco H **não é extraído** — a tabela `efd_estoque` existe, o que falta é um `HandlerH010` no motor Laravel) e ICMS-ST × regime do fornecedor (zero movimento ST na base: `st_icms_recolher=0` nas 21 apurações, `valor_icms_st=0` em todos os consolidados). Construir quando houver massa.

## Fase 4 — code-complete data-ready (2026-07-11)

2 cruzamentos novos em `CruzamentosEfdInternosService` + seções 4 e 5 na página (canceladas virou 6ª). **A base atual não tem massa pros dois** — as seções degradam pra empty-state explicativo; o código acende sozinho quando o dado chegar.

1. **ICMS-ST nas compras × regime do fornecedor** (`icmsStRegime`) — ST destacado nas entradas via `efd_notas_consolidados` (C190; fiscal-only por construção, sem dedup), entradas não canceladas, agrupado por `participante_id` com `regime_tributario` da última consulta. Badge âmbar pra Simples Nacional/MEI (conferir CEST/MVA), cinza "Não consultado" quando regime ausente. Contexto no header: soma `st_icms_recolher` (E210) do período.
2. **Estoque declarado (H010) × movimentação do item** (`estoqueVsMovimentacao`) — inventário mais recente por cliente em `efd_estoque` (só `ind_prop` 0|1 = estoque próprio), item a item com descrição do catálogo (0200), contra movimentação entrada/saída (`efd_notas_itens`, `origem_arquivo='fiscal'` — C170) nos 12 meses até `dt_inventario`. Flag "Sem giro 12m" = capital parado (ou saída só em C190, sem item — a tela explica a limitação). Corte de exibição: 100 itens por valor desc. KPI: qtd + valor parados.

**Tabela `efd_estoque`** criada na migration central (`2026_01_30_000002`, H005 desnormalizado no H010: `dt_inventario`, `motivo_inventario`, `vl_inventario_total`, `cod_item`, `qtd`, `vl_unit`, `vl_item`, `ind_prop`, `cod_part`, `vl_item_ir`), unique dedup `(importacao_id, dt_inventario, cod_item, ind_prop, cod_part) NULLS NOT DISTINCT` (padrão consolidados). DDL aplicada manual no banco dev.

**O que NÃO foi feito (decisão 2026-07-11, a pedido):** extração do bloco H (hoje seria um handler em `app/Services/Efd/Handlers/`, não n8n) e plug no pipeline de progresso (`EfdProgressoBuilder`/`EfdResumoBuilder`/JS). Sem arquivo EFD real com bloco H preenchido não dá pra construir nem validar o workflow — e o bloco `estoque` no strip de progresso viraria chip "skip" morto em toda importação fiscal. Plugar os dois juntos quando houver arquivo com inventário.

**Bugfix colateral:** `CruzamentosConsultasClearanceService::diagnostico` quebrava com 500 quando o user tinha 0 CNPJs consultados e ≥1 fornecedor nas entradas — `map` sobre Eloquent Collection vazia preserva o tipo Eloquent e `intersect()` chama `getKey()` em strings. Fix: `toBase()` antes do map.

Testes: `BiCruzamentosFase4Test` (7 — ST agrupamento/exclusões/E210/filtros/vazamento, estoque janela 12m/ind_prop/inventário mais recente/catálogo/filtros, página com dado e empty-state). Suíte Bi 96 passed / 401 assertions.

**Revisão pré-commit (2026-07-11):** header da página renomeado pra "Cruzamentos Fiscais" (era "Consultas × Clearance", stale); bloco "Como interpretamos esta tela" reescrito com 1 mini-título por seção; texto do F600 esclarece que o "Total retido" é o valor cheio do documento e pode incluir CSLL/IRRF (retenção 4,65%) — por isso Total > PIS+COFINS não é erro.

Testes: `BiCruzamentosEfdInternosTest` (7). Suíte Bi 89 passed / 360 assertions; `ResumoFiscalCruzamentoTest` 9 passed (vizinho intacto).

## Cruzamentos EFD para dashboards — estado

| Cruzamento | Dados envolvidos | Estado |
|---|---|---|
| ICMS declarado vs notas | E110 vs C190 | ✅ Resumo Fiscal (`CruzamentoApuracaoService`, fonte única) |
| PIS/COFINS declarado vs notas | M200/M600 vs itens contribuições | ✅ Resumo Fiscal (idem) |
| Receitas não tributadas vs CSTs | M400 vs `cst_pis` 04–09 | ✅ fase 3 — `/app/bi/cruzamentos` |
| Retenções para compensação | F600 × apuração (agregado) | ✅ Resumo Fiscal (retido × deduzido) |
| Retenções × fonte pagadora | F600 × `participantes` × `participante_scores` | ✅ fase 3 — `/app/bi/cruzamentos` |
| Estoque vs movimentação | H010 vs C170 | ✅ fase 4 code-ready — tela pronta; falta `HandlerH010` no motor Laravel (sem arquivo real pra validar) |
| ICMS-ST vs regime do fornecedor | C190 (ST das entradas) + E210 + `regime_tributario` | ✅ fase 4 code-ready — tela pronta; empty-state até haver movimento ST na base |

## Fase 5 — entregue (2026-07-12): relatório A4 (PDF)

`CruzamentosReportBuilder` (`app/Services/Bi/Export/`) + view `resources/views/reports/bi-cruzamentos.blade.php` + `BiCruzamentosController::exportarPdf`. Botão único "Exportar" no header da tela (`<x-export-menu>` PDF-only, preserva os filtros da URL — cliente/período).

**Fonte única:** o builder reusa os MESMOS services da tela (`CruzamentosConsultasClearanceService` + `diagnostico`), então os números do PDF batem com a tela por construção. Não recomputa nada por fora.

**O que o A4 agrega além da tela:**
1. **Parecer executivo** derivado por regra dos mesmos KPIs (crítico = há compra de irregular; atenção = só canceladas; sem cobertura = 0 overlap; ok = nada a tratar).
2. **Carimbo de diligência** — cada fornecedor irregular e cada nota cancelada trazem a data da última consulta/verificação (`participante_scores.ultima_consulta_em` / `nfe_consultas.consultado_em`). Serve como registro de que o adquirente verificou (Súmula 509 STJ / boa-fé).
3. **Checklist de providências** — itens acionáveis derivados dos achados (exigir CND, avaliar glosa, conferir escrituração de canceladas, consultar fornecedores ainda sem consulta).
4. **Metodologia auditável** — fontes, regra de dedup de compras (EFD vence na chave), disclaimers.

**Gate (segue o padrão de permissão por plano):** rota `GET /app/bi/cruzamentos/exportar-pdf` com **dupla middleware** `RequiresEntitlement:bi_completo` + `RequiresEntitlement:export`. Escolha: a tela tem paywall DURO (dados nem computam pro Free), então o PDF exige `bi_completo` também — senão Free baixaria via PDF o que não vê na tela. `:export` (PDF universal) fica pra marca d'água nos pagos sem formato de export. Guarda defensiva de `bi_completo` também dentro do controller. Trial libera tudo (política canônica).

**Testes:** `tests/Feature/Bi/BiCruzamentosExportarPdfTest.php` (5) — Free 403, pago baixa PDF (content-type + filename), trial baixa, cookie `bi_download`, botão na tela. `LIMITE_PDF = 80` por tabela (planilha traria tudo — CSV/XLSX ficam pra fase futura se houver demanda).

## Cruzamentos Consultas × Clearance

- Fornecedor com **CND positiva** + notas dele **canceladas na SEFAZ**
- Fornecedor no **CEIS** + volume de compras dele no período
- Nota com **divergência de valor** + regime tributário do emitente
- **Notas frias** + situação cadastral do emitente (suspensa/baixada)

## Plano de fases

- [x] Fase 0: cálculo on-demand por cruzamento (sem view materializada; volume é query agregada)
- [x] Fase 1: cruzamentos Consultas × Clearance (irregular×compras, cancelada×emitente; sancionado removido 2026-07-07)
- [x] Dashboard `/app/bi/cruzamentos` consolidando + sidebar
- [x] Card cross-fonte em `/app/clearance/alertas`
- [x] Fase 2 (2026-07-11): compras via XML (EFD vence), filtro de período, drill-down por documento
- [x] Fase 3 (2026-07-11): EFD-internos viáveis — M400 × CST + F600 × fonte pagadora (H010 bloqueado, ST sem massa)
- [x] Fase 4 (2026-07-11): código data-ready — ICMS-ST × regime + estoque H010 × movimentação (tabela `efd_estoque` criada; seções com empty-state)
- [x] Fase 5 (2026-07-12): relatório A4 (PDF) — parecer executivo + carimbo de diligência + providências + metodologia; gate `bi_completo`+`export`; fonte única com a tela
- [x] Fase 6 (2026-07-14): KPIs 1-por-cruzamento + view alinhada ao design system DANFE (ver abaixo)
- [ ] Fase 4b (quando houver arquivo com bloco H): `HandlerH010` no motor Laravel + plug no pipeline de progresso (`estoque` em EfdProgressoBuilder/ResumoBuilder/JS/efd-detalhes)
- [ ] Enriquecer cancelada-SEFAZ (adiado)

## Fase 6 — KPIs + design system (2026-07-14)

Antes: 3 cards soltos `border-l-4` cobrindo só 2 dos 6 cruzamentos. Agora:

- **Faixa "Resumo dos cruzamentos"** no padrão canônico (bloco branco + header gray-50 + grid
  `grid-cols-2 lg:grid-cols-6 divide-x`): 1 KPI por cruzamento, cada um com sub-valor —
  irregulares (qtd + R$ comprado), M400×CST divergentes (qtd + Δ R$ + nº competências),
  retido na fonte (R$ + fontes/não consultadas), ICMS-ST (R$ + nº fornecedores),
  estoque sem giro (R$ + itens), canceladas SEFAZ (qtd + R$).
- `$resumo` expandido no `BiCruzamentosController::index` — derivado das coleções já carregadas,
  zero query nova (números batem com as seções por construção). Chaves antigas preservadas.
- View no DS: headers de seção canônicos (gray-50 + label uppercase widest + badge de contagem),
  bloco de filtros com header "Filtros", `font-semibold` no thead, hover nas linhas,
  `font-mono` nos valores monetários. Dots coloridos por seção mantidos (reduzidos p/ w-2).
- Testes: 27 verdes (84 assertions) nos 6 arquivos BiCruzamentos*/CruzamentosConsultasClearance.
