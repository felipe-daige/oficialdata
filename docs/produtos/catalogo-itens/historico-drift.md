---
status: concluido
atualizado: 2026-08-15
owner: OficialData
tags: [produtos, catalogo-itens, historico-drift]
---

# Histórico / drift do catálogo (0200)

> **2026-06-03.** Captura mudanças de cadastro de um item do catálogo entre importações
> (NCM, alíquota, unidade, descrição) — útil como sinal de risco fiscal (NCM errado = alíquota/ST errada).

## Por que change-log (e não "manter versões")
Manter 1 linha por (item, importação) reintroduziria **fan-out** nos joins de consumo do catálogo (auditado na F4 — `cod_item` precisa ser único pra não inflar `valor_movimentado`/KPIs). Então `efd_catalogo_itens` **continua com 1 versão por item** (a mais recente) e o histórico vive numa tabela separada.

E o histórico **não é recalculável** depois que o valor é sobrescrito → é o caso clássico que justifica persistir.

## Mecanismo
1. **`efd_catalogo_itens` agora faz `ON CONFLICT ... DO UPDATE`** (era `DO NOTHING`). Isso (a) corrige o catálogo ficar **congelado na 1ª importação** e (b) faz o re-import atualizar o item → dispara o trigger. ⚠️ ~~Aplicar o mesmo `DO UPDATE` no 0200 do PIS/COFINS no n8n.~~ **Resolvido:** desde a migração para o motor Laravel (2026-07-23) quem grava é `PersistenciaEngine:345` — `upsert(..., ['cliente_id','cod_item'], $atualiza)`, um caminho só para os dois tipos de EFD.
2. **Trigger `efd_catalogo_historico_trg`** (AFTER UPDATE em `efd_catalogo_itens`): pra cada campo rastreado que mudou (`cod_ncm`, `aliq_icms`, `unid_inv`, `descr_item`), grava 1 linha em **`efd_catalogo_historico`** (`campo`, `valor_anterior`, `valor_novo`, `importacao_id` que trouxe a mudança, `changed_at`). Não grava quando nada muda.
3. **`CatalogoHistoricoService`**: `timelineItem($userId, $codItem)` (timeline de mudanças do item) e `resumoMudancas($userId, $importacaoId?)` (insight: quantos itens mudaram NCM/alíquota, total, itens afetados).

## Onde mora
- Migration: `2026_01_30_000002_create_notas_sped_table.php` (tabela + função + trigger; aplicada manualmente no banco rodando, já que editar migration não re-aplica delta).
- Model `App\Models\EfdCatalogoHistorico` · Service `App\Services\CatalogoHistoricoService`.
- TDD: `tests/Feature/CatalogoHistoricoTest.php` (3 testes / 12 assertions).

## UI (feita)
- **Painel de drift** no topo do `/app/catalogo` (`index.blade.php`): só aparece quando há mudanças; mostra Total + por campo (NCM/Alíquota/Unidade/Descrição) + itens afetados. Dados via `CatalogoController` → `resumoMudancas`.
- **Timeline por item** no drill-down "Ver detalhes" (`CatalogoController::historico()`): lista cada mudança (de → para) com data e badge do campo, via `timelineItem`.
- TDD da UI inclusa em `CatalogoHistoricoTest` (index expõe `drift`; historico renderiza a timeline). F4 sem regressão.

## Pendências

- ~~**n8n:** aplicar o `DO UPDATE` no 0200 (fiscal **e** contribuicoes).~~ ✅ **Fechada** —
  o motor Laravel faz `upsert` num caminho único, e o histórico está vivo:
  **3.239 linhas em `efd_catalogo_historico`** em produção (medido em 2026-08-15). O trigger
  dispara; o painel de drift e a timeline têm dado.
- **Wipe por usuário:** incluir `efd_catalogo_historico` na lista de DELETE (tem `user_id`) —
  **continua aberta**.
