---
status: concluido
atualizado: 2026-07-14
owner: OficialData
tags: [produtos, clearance, itens-na-listagem-e-detalhe]
---

# Itens negociados no expansivo da listagem e no detalhe da nota (Clearance)

**Status:** ✅ concluído (2026-07-14) · **Branch:** `feat/troca-plano-proration-limites-admin`

## Contexto

Pedido do Felipe: exibir o item negociado da nota no expansivo de `/app/clearance/notas`
e também em `/app/clearance/nota/{id}`. Escopo NF-e; CT-e não tem "item negociado"
(serviço de transporte — componentes vivem no `payload`) e NFS-e está fora do acervo
da listagem (subqueries excluem `NFSE`).

## Onde os itens vivem

| Origem | Fonte | Observação |
|---|---|---|
| XML (NF-e) | `xml_notas_itens` (relação `XmlNota::itens()`) | Tabela existe e está populada (extração recente; nem toda importação antiga tem itens) |
| EFD | `efd_notas_itens` | Saída fiscal escriturada só por C190 não tem C170 próprio |
| EFD fallback | gêmea `origem_arquivo='contribuicoes'` da mesma chave | Mesma regra de `EfdNota::itensDetalhe()`; badge "Itens via EFD Contribuições" |
| Snapshot SEFAZ | `nfe_consultas.produtos` | **Não usado**: consulta pública mascara descrição (`"M..."`) — inútil pra mostrar o que foi negociado |

## Implementação

- [x] `ClearanceController::anexarItensListagem()` — chamado por `enriquecerDetalhesListagem`.
      Carga em lote (window function `ROW_NUMBER`/`COUNT OVER PARTITION`), teto de 15 itens
      por documento; anexa `itens_nota`, `itens_total`, `itens_via_gemea` nas rows do union.
- [x] Fallback gêmea em lote: EFD sem itens + chave → busca nota `contribuicoes` da mesma
      chave (excluindo ids já na página) e usa os itens dela.
- [x] Partial `_detalhes-nota-listagem.blade.php` — seção "Itens da nota" (tabela DANFE:
      # / Descrição / NCM / CFOP / Qtd / Un / Vlr unit. / Vlr total), badge de contagem,
      footer "+N item(ns) — ver nota completa" quando trunca no teto.
- [x] `nota.blade.php` — card "Itens da Nota" (só renderiza quando há itens; importação
      antiga sem extração de itens não mostra card vazio). Eager load `itens` no
      `notaDetalhes`.
- [x] Formatação: qtd/precisão com trim de zeros; unitário com mínimo 2 casas (abre pra 4
      só com precisão real). NCM só existe no lado XML (EFD exigiria join com catálogo
      0200 — descartado na listagem por custo).
- [x] Detalhe EFD continua redirect pra `/app/notas?busca={chave}` — lá os itens já
      aparecem com catálogo lado a lado (nada a fazer).

## Testes

`tests/Feature/Clearance/ClearanceListagemDetalhesTest.php` (5 passed / 37 assertions):
- itens de nota XML no expansivo (descrição, NCM, CFOP, contagem);
- fallback gêmea contribuicoes com badge;
- itens na view de detalhe.

Suíte `tests/Feature/Clearance/` completa: 144 passed. Render validado com chromium
headless (listagem + detalhe).

## Rodada 2 (mesma data): cobertura em TODAS as views de nota

Pedido: aplicar em toda view que exibe nota. **Regra virou memória** (`feedback-itens-em-views-de-nota`).

- [x] Partial canônico `resources/views/autenticado/notas/partials/_itens-tabela.blade.php`
      (`itens`, `mostrarTributos` — colunas/somatório ICMS/PIS/COFINS —, `wrapperClass`, `titulo`;
      não renderiza vazio).
- [x] `xml-inline.blade.php` — card inline do drill-down. Cobre de uma vez: `/app/notas`
      (listagem) e o card compartilhado `notas-fiscais-card` usado em **minha-empresa,
      cliente (show) e participante** (mesmo endpoint AJAX `NotaFiscalController::detalhes`,
      que já eager-loadava `itens`).
- [x] `xml-nota.blade.php` — página cheia da nota XML (após card Cliente).
- [x] `clearance/nota.blade.php` — refatorada pro partial (dedup do card da rodada 1).
- [x] Já tinham itens (sem mudança): `efd-inline`/`efd-nota` (via `itensDetalhe()` + catálogo),
      busca avulsa `buscar-resultado` (Produtos do snapshot).
- [x] Fora de propósito: `notas-resultado` do lote (placeholder Camada B reserva o espaço pra
      comparação item-a-item com certificado A1), `_preview-historico-notas` (KPIs de lote),
      `xml-detalhes`/`efd-detalhes` de importação (listagens; drill cai nas páginas de nota),
      dossiês (agregado por participante/cliente, não por nota).

Testes: `tests/Feature/NotasItensXmlViewsTest.php` (3 testes — inline, página cheia, sem card
quando não há itens). Regressão: Clearance + NotaFiscalF5 + XmlImportarDedupRedirect = 156
passed / 614 assertions. Render validado (chromium): tabela com tributos, footer bate com o
Resumo Tributário.

## Rodada 3 (2026-07-14, noite): review /code-review aplicado + resultado do lote + parecer verde

Fixes do review (6 achados):
- [x] **Null-guard nos formatters** — prod tem 100% dos `efd_notas_itens` com `valor_unitario` NULL
      (34.338/34.338) e 2.252 com `quantidade` NULL; o expansivo fabricava "R$ 0,00"/"0". Agora
      NULL → "—" (fonte única no partial).
- [x] **Unificação total no partial `_itens-tabela`** — expansivo do clearance passou a usar o
      partial (novos params: `subtitulo`, `viaGemea`, `totalItens`, `verNotaUrl`; footer de soma
      some quando a lista está truncada, pra não somar só o recorte). Formatters duplicados
      eliminados. Const `ITENS_LISTAGEM_MAX = 15` + `carregarItensDeNotas()` extraído.
- [x] **Ordenação** — `NotaFiscalController::detalhes` (EFD linha 101 e XML linha 132) eager-load
      de `itens` com `orderBy(numero_item, id)`.
- [x] NCM `?:` (string vazia → "—"); pill de contagem com hex inline `#e5e7eb` (regra dura DANFE);
      teste de truncamento (16 itens → 15 + "+ 1 item(ns)").

Pedidos do Felipe na mesma sessão:
- [x] **Itens no resultado do lote** (`/app/clearance/notas/resultado/{id}`) —
      `anexarItensPorChave()`: resolve cada chave do lote contra o acervo (xml_notas preferido;
      efd fiscal com fallback gêmea contribuicoes, sem query extra), anexa nos objetos ANTES do
      `DivergenciaService::analisar` (o `(array) $snapshot` preserva). Sub-row `<details>`
      colapsado "Itens da nota (N) — do seu acervo" nos dois blocos (divergências e sem
      divergência). Só no render da página (polling AJAX não carrega).
- [x] **Parecer positivo em verde** — motivo "Documento confere com a SEFAZ — sem divergência."
      saía cinza-escuro; agora `severidade === 'ok'` → `✓` verde `#047857` (resultado do lote e
      "Leitura operacional" do expansivo). Chips CONFERE do `_conferencias` já eram verdes.

Testes: `ClearanceResultadoItensTest` (2 — acervo XML + gêmea EFD) + truncamento. Regressão:
151 passed; **8 falhas restantes são de billing/preço quebradas pelo re-base R$ 1:1 da sessão
paralela** (`creditsToCurrency` removido, preços novos) — fora deste escopo.

Consertos colaterais do re-base da paralela (destravavam TODO o test-DB):
- `custo_creditos` da migration `monitoramento_planos` integer → `decimal(8,2)` (PlanoCatalog
  agora seeda 2.40 no enterprise).
- Shim `PricingCatalogService::creditUnitPrice() = 1.0` (método removido, 7 views ainda chamam —
  `/app/clearance/notas` estava 500).

## Decisões

- Itens carregam junto da página (2–3 queries em lote), não por AJAX no expand — segue o
  padrão do expansivo atual, que já é server-rendered.
- Teto de 15 itens no expansivo; nota completa mostra tudo.
- CT-e/NFS-e: fora de escopo (sem conceito de item negociado / fora do acervo).
