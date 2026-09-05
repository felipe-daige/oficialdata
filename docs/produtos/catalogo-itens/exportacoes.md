---
status: concluido
atualizado: 2026-07-08
owner: OficialData
tags: [produtos, catalogo-itens, exportacoes]
---

# Catálogo de Produtos — Exportações (PDF · XLSX · CSV/ZIP)

**Rota base:** `/app/catalogo` — `CatalogoController`
**Status:** entregue (2026-07-08)

## Contexto

`/app/catalogo` mostra o registro 0200 do SPED cruzado com a movimentação real nas notas
(KPIs, tabela de itens, Top CFOPs/CSTs, drift de cadastro). Não havia export. Pedido: PDF + XLSX + CSV.

## Arquitetura

Mesmo padrão do Raio-X de notas (`docs/dashboard-notas/exportacoes.md`):

- `app/Services/Catalogo/CatalogoDadosService.php` — **extraído do controller**. Fonte única
  das agregações (KPIs, itensQuery, Top CFOPs/CSTs, facetas). Tela e exports leem daqui →
  números batem. Regras P1/P2/P4 preservadas verbatim (dedup origem, ICMS do C170 fiscal ≈ 0,
  notas canceladas fora).
- `app/Services/Catalogo/Export/CatalogoReportBuilder.php` — monta o `$relatorio` (4 seções),
  já formatado, consumido pelos 3 formatos.
- `resources/views/reports/catalogo.blade.php` — PDF (paisagem), reusa `_bar-chart` e
  `_stacked-bar`.
- `app/Services/Catalogo/Export/CatalogoXlsxBuilder.php` — aba Resumo + 1 por seção (OpenSpout).
- `app/Services/Catalogo/Export/CatalogoCsvZipBuilder.php` — ZIP com 1 CSV por seção.

## Seções

1. **Catálogo de itens** — cadastro 0200 × movimentação: código, descrição, NCM, tipo, alíquota
   catálogo × alíquota média nas notas, movimentação, valor, status (OK/Divergente/Sem movimentação).
2. **Top 10 CFOPs** por frequência (barra + valor).
3. **Top 10 CSTs ICMS** por frequência (barra empilhada 100%).
4. **Drift de cadastro** — mudanças de NCM/alíquota/unidade/descrição entre importações.

Resumo/ressalvas no topo: KPIs (total, com/sem movimentação, valor, alíq. divergente, NCM faltando)
+ banner de NCM faltando e alíquota divergente.

## Rotas

```
GET /app/catalogo/exportar-pdf       app.catalogo.exportar-pdf
GET /app/catalogo/exportar-xlsx      app.catalogo.exportar-xlsx
GET /app/catalogo/exportar-csv-zip   app.catalogo.exportar-csv-zip
```

Sob `RequiresEntitlement:export` + `SetsDownloadToken`.

## Filtros

O form de filtros da tela é GET (recarrega a página), então `window.location.search` já carrega
tudo — inclusive `cfops[]`/`csts[]` multi-select. O componente `<x-catalogo-export-option>` monta
a URL de export a partir de `location.search` (não de selects por id, que não cobririam os arrays).

## Fases

- [x] Extrair `CatalogoDadosService` (comportamento idêntico; testes vizinhos verdes)
- [x] `CatalogoReportBuilder` + PDF + XLSX + CSV/ZIP
- [x] Rotas + botão (`x-export-menu` + `x-catalogo-export-option`)
- [x] Testes (`CatalogoExportTest`, 8 casos)
