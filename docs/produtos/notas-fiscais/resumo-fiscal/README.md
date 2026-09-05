---
status: concluido
atualizado: 2026-07-08
owner: Felipe (via Claude)
tags: [produtos, notas-fiscais, resumo-fiscal]
---

# Resumo Fiscal → Fechamento Mensal por Empresa

> **Status:** entregue em produção (2026-06-05) — branch `feat/resumo-fiscal-fechamento-mensal`; falta validar perfis não-cumulativo/indústria
> **Owner:** Felipe (via Claude)
> **Backlog:** adicionar linha em `docs/backlog.md`

## Contexto

`/app/resumo-fiscal` é hoje um painel mono-empresa / mono-competência que reconstrói, a
partir dos blocos EFD, a apuração fiscal de uma empresa num mês: resumo executivo (5 KPIs a
recolher), apuração ICMS/IPI (E110/E210/E310), apuração PIS/COFINS (M200/M600), retenções
(F600), cruzamentos (declarado × notas) e alertas.

**Problema que motivou o refactor:** sobreposição com o BI Fiscal. O BI já cobre
multi-período / multi-cliente / gerencial (gráficos, tendência, ranking, export) e já tem
`/app/bi/apuracao-notas` (`getApuracaoVsNotas`) calculando "declarado × notas" — **por um
caminho diferente** do `ResumoFiscalService::getCruzamentosData`. Os dois podem divergir para
a mesma empresa/mês. Além disso o resumo-fiscal não deixa claro seu papel e duplica análises.

**Decisão de direção (2026-06-04):** manter e **elevar como "Fechamento Mensal por empresa"** —
o drill-down de UMA empresa num mês, lente que o BI não cobre bem. A visão de carteira/várias
empresas permanece no BI (não recriar aqui).

## Job-to-be-done (escopo aprovado)

1. **Primário — conferir antes de transmitir/pagar.** Validar que a apuração bate com as notas,
   sem omissão, e responder "o que pagar e quando". Foco: confiança + divergência acionável +
   guia consolidada.
2. **Secundário — entregar espelho ao cliente.** Export/print polido do mês (fase B).
3. **Fora de escopo — visão de carteira/recorrente.** Fica no BI Fiscal.

## Estado atual / Arquitetura

- Controller: `app/Http/Controllers/Dashboard/ResumoFiscalController.php` (index + 6 endpoints AJAX).
- Service: `app/Services/ResumoFiscalService.php` (lê `EfdApuracaoIcms`, `EfdApuracaoContribuicao`,
  `EfdRetencaoFonte`; cruzamento via `EfdAgregadorService::tributarioCreditoDebito`).
- View: `resources/views/autenticado/resumo-fiscal/index.blade.php` (6 seções accordion,
  lazy-load por `IntersectionObserver`, render client-side em JS inline).
- Rotas: `app.resumo-fiscal*` em `routes/web.php` (linhas ~206-212).

**BI relacionado (não mexer na UI):** `BiService::getApuracaoVsNotas` usa
`EfdAgregadorService::cargaDeclaradaBrutaMensal` × `cargaTributariaDebitoSaidaMensal`, com flag
de completude `fonte_icms`/`fonte_contribuicoes` e flags verde/amarelo/vermelho/`sem_dado`.

**Verdade-base disponível:** SPED bruto em `storage/app/private/SPED/` (CNPJ 97551165000193) —
EFD Fiscal e EFD Contribuições, Jan→Jul/2024. Usar para auditoria SPED-bruto × tela.

## Arquitetura-alvo da tela (narrativa do fechamento)

Filtro cliente + competência no topo (mantém). Cinco blocos de cima para baixo:

1. **Completude do mês** — recebi EFD ICMS/IPI? E Contribuições? Banner âmbar honesto quando
   falta um; o resto da tela se ajusta (omite linha / marca `sem_dado`, nunca finge R$ 0).
2. **A Recolher & Vencimentos** — quadro único: ICMS próprio / ICMS-ST / DIFAL-FCP / PIS / COFINS,
   com valor a recolher + vencimento + total do mês. Absorve a KPI-strip atual.
3. **Está batendo?** — cruzamento declarado × notas + alertas em destaque (o semáforo do mês),
   cada item com "ver onde diverge".
4. **Espelho da apuração** — detalhe colapsável E110/E210/E310, M200-M600, F600 (auditar a linha).
   É o conteúdo detalhado de hoje, rebaixado na hierarquia (nada se perde).
5. **Exportar / Imprimir espelho** — fase B.

## Fluxos

### Cruzamento declarado × notas (dedup cirúrgica)

Hoje `getCruzamentosData` tem lógica própria. Alvo: reusar os **mesmos builders** do BI
(`EfdAgregadorService::cargaDeclaradaBrutaMensal` / `cargaTributariaDebitoSaidaMensal`),
filtrados na competência única, e extrair a regra de flag (verde ≤ FLAG_VERDE; amarelo ≤
FLAG_AMARELO; vermelho; `sem_dado` quando falta a fonte) para um ponto único consumido por
resumo-fiscal **e** BI. Resultado: um número de divergência só no sistema; resumo-fiscal ganha
`sem_dado` de graça. **Não alterar a UI do BI**, apenas a fonte do cálculo.

### A Recolher & Vencimentos

| Tributo | A recolher (fonte) | Vencimento (fonte) |
|---|---|---|
| ICMS próprio | `EfdApuracaoIcms::icms_a_recolher` | E116 (`icms_obrigacoes`) |
| ICMS-ST | `st_icms_recolher` | E250 (`st_obrigacoes`) |
| DIFAL/FCP | `difal_fcp` | E316 se houver; senão estimado |
| PIS | `pis_total_recolher` | **estimado 25/mm+1 (rótulo "estimado")** |
| COFINS | `cofins_total_recolher` | **estimado 25/mm+1 (rótulo "estimado")** |
| **Total do mês** | soma das linhas presentes | — |

Linha só aparece se a fonte (EFD correspondente) existe — completude manda.

### Completude

Usa `fonte_icms`/`fonte_contribuicoes` (já existentes nos builders do agregador). Corrige o bug
atual em `getResumoExecutivo` onde `saldo_liquido` soma PIS/COFINS ausente como 0 (mascara
"sem dado" como "zero a pagar").

## Gaps / Plano de fases

- [x] **Fase 0 — Auditoria SPED-bruto × tela.** ✅ Concluída 2026-06-04 — ver
  `auditoria-sped-2026-06.md`. Extração correta nos 7 meses (banco = SPED); cruzamento verde.
  Achados ALTA: A3 ("a recolher" ignora guias 350/350+ST) e A4 (obrigações lêem chave/data
  erradas → render vazio + alerta vencido nunca dispara). Revisa Tasks 7/9 + nova task de bugfix.
- [x] **Fase 1 — Service compartilhado de cruzamento.** ✅ `CruzamentoApuracaoService` (flag 2/10
  canônico + `paraCompetencia`); `ResumoFiscalService` e `BiService` delegam. Paridade testada.
- [x] **Fase 2 — Completude + correção do saldo líquido.** ✅ `tem_icms`/`tem_contribuicoes`,
  saldo = total das guias, flag `parcial`, banner âmbar na view. Fix A4 (alerta de vencido).
- [x] **Fase 3 — Quadro "A Recolher & Vencimentos".** ✅ `getARecolherData` dirigido por E116/E250
  (todas as guias 310/350/333 + PIS/COFINS estimado), endpoint + bloco na view. Corrige A3.
- [x] **Fase 4 — Reorganização da IA da tela.** ✅ Visão do Mês → A Recolher → Está Batendo →
  Alertas → Espelhos (colapsados); título "Fechamento Fiscal".
- [x] **Fase 5 (B) — Export/Imprimir espelho.** ✅ `@media print` + botão Imprimir; export CSV
  (`exportar` + `BiExportService::toCsv`).
- [x] **Fase 6 — Export completo do fechamento (2026-07-08).** PDF (`exportarPdf` → `reports.resumo-fiscal`,
  7 seções) e **XLSX** (`exportarXlsx` → `ResumoFiscalXlsxBuilder`, 1 aba por seção), compartilhando o
  payload `payloadFechamento()`. Botões unificados no modal Exportar (design system). **Assimetria por
  design:** o **CSV cobre só "A Recolher"** (1 tabela — o formato não comporta as 7 seções); PDF/XLSX são
  o export completo. A copy do modal explica isso ao usuário.

## Testes

- Pest (`tests/Feature`, `tests/Unit`). Lembrar: `tests/` não é montado no container — `docker cp`
  antes de rodar (ver memory `feedback_tests_nao_montado`).
- Cobertura nova: service compartilhado de cruzamento (igualdade resumo-fiscal × BI), completude
  (`sem_dado` quando falta fonte), saldo líquido com uma EFD ausente, quadro a recolher (vencimento
  estimado rotulado).
- Validação manual: auditoria SPED-bruto × tela nos 7 meses (Fase 0) + roteiro datado em
  `docs/testes-manuais/`.

## Decisões já tomadas

- 2026-06-04 — Elevar como Fechamento Mensal; carteira fica no BI.
- 2026-06-04 — JTBD: conferir/pagar (primário), espelho ao cliente (secundário).
- 2026-06-04 — Deduplicar cruzamento via service compartilhado, sem tocar UI do BI.
- 2026-06-04 — Vencimento PIS/COFINS exibido como **estimado (25/mm+1) com rótulo claro**, nunca
  como data oficial.
- 2026-06-04 — Completude obrigatória: faltando uma EFD, omitir linha / marcar `sem_dado`, nunca R$ 0.

## Decisões em aberto

- Vencimento ICMS por UF: E116 nem sempre traz `dt_vcto`; quando ausente, definir se estima por UF
  ou exibe "consultar". (Resolver na Fase 3 com base no que o SPED real trouxer — Fase 0 informa.)

## Log de progresso

- 2026-06-04 — Spec aprovada (brainstorming). Direção, JTBD, IA, dedup e regra de vencimento
  definidos. Próximo: plano de implementação (writing-plans) começando pela Fase 0 (auditoria).
- 2026-06-05 — Fases 1-5 entregues em produção (TDD, 22 testes verdes na feature). Decisão:
  trabalho direto em prod (sem worktree, a pedido do usuário). Auditoria confirmou extração
  correta; A3/A4 corrigidos. Validado contra HIDRATOP real (Jul saldo 44.920→179.740). Pendente:
  validar regime não-cumulativo e perfil indústria com SPED real desses perfis.
