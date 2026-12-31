---
status: concluido
atualizado: 2026-12-22
owner: OficialData
tags: [produtos, notas-fiscais, dashboard, exportacoes]
---

# Dashboard de Notas Fiscais — Exportações (PDF · XLSX · CSV)

**Rota base:** `/app/notas/dashboard` — `DashboardNotasFiscaisController`
**Status:** em implementação (2026-07-08)

## Contexto

O dashboard tem 6 abas (Visão Geral, CFOP, Participantes, Tributário, Alertas, Compliance)
alimentadas por endpoints JSON. Não havia export. Pedido: PDF + XLSX + CSV.

**Objetivo declarado pelo usuário:** o export precisa trazer **dados e gráficos que os outros
PDFs/planilhas não têm**. Não é "mais um relatório do BI".

## O que os outros relatórios já cobrem

| Relatório | Cobre |
|---|---|
| `reports/bi-executivo` (BI Fiscal) | Faturamento mensal, tributos, CFOP (valor), UF, catálogo, devoluções, contrapartes+score, riscos, dossiês |
| `reports/resumo-fiscal` (Fechamento) | **1 competência**, apuração ICMS, apuração PIS/COFINS, retenções, a recolher, cruzamentos, alertas fiscais |
| [Planilhas cadastrais](../../cadastros/participantes-lista.md) | Cadastro e regularidade em XLSX ou CSV |
| `reports/alertas` (Central) | Alertas de contraparte (certidão, score) |
| `reports/consulta-lote` | Consulta CNPJ por participante |

## Seções EXCLUSIVAS deste export (delta)

1. **Mix por modelo de documento** — NF-e 55 × CT-e 57 × NFS-e × …, quebrado em entrada/saída,
   qtd + valor + %. Nenhum relatório tem. Gráfico: **barra empilhada 100%** (partial novo).
2. **Evolução entradas × saídas** — série multi-mês. Gráfico: **colunas verticais agrupadas**
   (partial novo `_column-chart`). BI mostra só faturamento (saída).
3. **Concentração de contrapartes** — top5/top10 % de entradas e de saídas (risco de
   dependência de fornecedor/cliente). Não existe em lugar nenhum.
4. **Matriz de contrapartes** — papel (fornecedor/cliente/**ambos**) + janela da relação
   (primeira/última nota) + split entrada/saída por participante. O BI lista volume+score,
   não o papel nem a janela.
5. **Perfil de CST ICMS** — tributado × ST × isento × não-tributado, por valor de operação
   (fonte C190). O BI só tem CFOP.
6. **Saldo mensal por tributo** — débito/crédito/saldo de ICMS, PIS e COFINS **mês a mês**.
   O Resumo Fiscal apura **uma** competência; aqui é a série do período filtrado.
7. **Alertas do acervo** — saída do `NotasFiscaisAlertService` (duplicadas, valor zerado, sem
   CNPJ, CFOP inconsistente, sem itens, gap temporal, PIS/COFINS incompleto, NCM faltando).
   Nunca foi pra PDF.
8. **Compliance de contrapartes com exposição** — volume movimentado com participante
   irregular, em R$, no recorte do dashboard.

Seções deliberadamente **não** repetidas do BI: UF, catálogo, top-notas, dossiês, score da carteira.
CFOP entra, mas com o ângulo do dashboard (qtd de linhas C190 + tipo/natureza), não só valor.

## Arquitetura

- `app/Services/Notas/DashboardNotasService.php` — **extraído do controller**. Fonte única dos
  6 payloads: a tela e os 3 exports leem os mesmos métodos, então os números batem.
  Controller vira casca (`response()->json($service->…)`).
- `app/Services/Notas/Export/DashboardNotasReportBuilder.php` — monta o `$relatorio` (seções
  ordenadas, já formatado em BRL) consumido pelos 3 formatos.
- `resources/views/reports/notas-dashboard.blade.php` — PDF (paisagem).
- `resources/views/reports/partials/_column-chart.blade.php` — colunas verticais agrupadas (novo).
- `resources/views/reports/partials/_stacked-bar.blade.php` — barra empilhada 100% (novo).
- `app/Services/Notas/Export/DashboardNotasXlsxBuilder.php` — 1 aba por seção (OpenSpout).
- `app/Services/Notas/Export/DashboardNotasCsvZipBuilder.php` — 1 CSV por seção dentro de ZIP
  (CSV é 1 tabela; o relatório tem N seções — mesmo padrão do `BiCsvZipBuilder`).

Gráficos em PDF são CSS puro (dompdf não executa JS) — `<div>` com `width:%` e
`style="background-color:#hex"` inline (regra dura do design system).

## Rotas

```
GET /app/notas/dashboard/exportar-pdf       app.notas.dashboard.exportar-pdf
GET /app/notas/dashboard/exportar-xlsx      app.notas.dashboard.exportar-xlsx
GET /app/notas/dashboard/exportar-csv-zip   app.notas.dashboard.exportar-csv-zip
```

Todas sob `RequiresEntitlement:export` + `SetsDownloadToken` (cookie `bi_download` p/ o overlay
do `<x-download-button>`). Filtros vão na query string, iguais aos das abas.

## Fases

- [x] Fase 1 — extrair `DashboardNotasService` do controller (comportamento idêntico)
- [x] Fase 2 — `DashboardNotasReportBuilder` + partials de gráfico
- [x] Fase 3 — PDF
- [x] Fase 4 — XLSX
- [x] Fase 5 — CSV (ZIP)
- [x] Fase 6 — botões na view + rotas
- [x] Fase 7 — testes

## Decisões

- **CSV = ZIP de CSVs.** Um CSV plano não representa 8 seções heterogêneas. Segue `BiCsvZipBuilder`.
- **Participantes no export não paginam** — o PDF/planilha levam a carteira inteira do recorte
  (a tela pagina de 15 em 15). Tabela do PDF limitada a 50 linhas p/ não estourar; XLSX/CSV levam tudo.
- **Dedup fiscal × contribuições** aplicada exatamente como nas abas (`aplicarDedupOrigem`),
  e **não** nas abas de imposto (Tributário/CFOP) — mesma regra do dashboard. Ver
  memory `project-efd-dedup-regras-canonicas`.
