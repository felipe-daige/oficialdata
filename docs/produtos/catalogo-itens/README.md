---
status: congelado
atualizado: 2026-12-10
owner: OficialData
tags: [produtos, catalogo-itens]
---

# Catálogo EFD × Itens de Nota

> 🔴 **Área apagada em 10/12/2026** (reforma da navegação, entrega 3): rotas, telas, código e tabelas
> saíram da plataforma. Este documento ficou como registro histórico; não descreve nada que exista.
> Dump dos dados no servidor: `/root/backup-fiscal-20261210/fiscal.dump`.


## Leitura dos PDFs — 14/10/2026

- [x] PDF do catálogo de itens: descrição integral e indicadores em ficha, sem truncar o nome para caber. [Inventário, evidências e limites](../relatorios-pdf/pdf-executivo-redesign.md#revisão-integral-de-leitura--14102026).

Log: 14/10/2026 — Revisão PDF validada com exemplos renderizados locais; sem chamadas pagas ou substituição de documentos arquivados.


> Catálogo de itens (registro 0200 do SPED) cruzado com a movimentação real das notas. Base para análise por NCM/CFOP/CST, alertas de divergência e drift de cadastro.

## Documentos neste diretório

> Índice gerado em 2026-08-15 — estes arquivos existiam sem estar linkados de lugar nenhum.
> Título e status vêm do próprio arquivo.

| Status | Doc | Assunto |
|---|---|---|
| ✅ `concluido` | [`exportacoes.md`](exportacoes.md) | Catálogo de Produtos — Exportações (PDF · XLSX · CSV/ZIP) |
| ✅ `concluido` | [`historico-drift.md`](historico-drift.md) | Change-log do cadastro 0200 (`efd_catalogo_historico` via trigger) |
| ✅ `concluido` | [`integracao-itens-catalogo.md`](integracao-itens-catalogo.md) | Desenho da visão unificada XML+EFD — **entregue com outros nomes**, ver banner no topo do arquivo |
| ✅ `concluido` | [`conversao-xml-tipada.md`](conversao-xml-tipada.md) | Desenho da tipagem de itens XML — **entregue**, `xml_notas_itens` existe |

## Status — corrigido em 2026-08-15

> 🔴 **A versão anterior desta tabela dizia que a visão unificada "não existe no tree atual".
> Estava errada nas quatro linhas de baixo — tudo isso está no ar.** Medido contra o banco e o
> `route:list`, não deduzido:
>
> | O que o doc dava como inexistente | Realidade em 2026-08-15 |
> |---|---|
> | tabela `xml_notas_itens` | **existe** (populada pelo `NfeXmlParser` no import de NF-e) |
> | `NotaItemUnificadoService` | **existe** — `app/Services/Catalogo/NotaItemUnificadoService.php`, 5 métodos públicos |
> | tela `/app/bi/catalogo-itens` | **existe** — `BiCatalogoItensController`, com export CSV/XLSX/PDF e descarte/restauração de alerta |
> | bloco "Catálogo × Notas" no clearance | **existe** — `ClearanceController:2694` → `ReconciliacaoXmlEfdService::resumoAlertas()` |
> | comando `xml:backfill-itens` | **este, sim, nunca foi criado** — não está no `artisan list` |

| Camada | Estado | Conteúdo |
|---|---|---|
| **Associação EFD** (`efd_catalogo_itens` × `efd_notas_itens`) | ✅ Concluído (2026-06-03) | `/app/catalogo`, detalhe da nota período-fiel, alerta NCM faltando, comando `efd:auditar-itens-catalogo` |
| Histórico/drift do cadastro 0200 | ✅ Concluído (2026-06-03) | [`historico-drift.md`](historico-drift.md) — change-log `efd_catalogo_historico` via trigger (**3.239 linhas** em produção, 2026-08-15 — o trigger dispara de verdade) |
| [Visão unificada XML+EFD](integracao-itens-catalogo.md) | ✅ Entregue | `NotaItemUnificadoService` (UNION XML+EFD, EFD vence no dedup) + `/app/bi/catalogo-itens` + bloco no clearance |
| [Conversão XML tipada](conversao-xml-tipada.md) | ✅ Entregue (sem o backfill) | `xml_notas_itens` existe e é populada no import; o comando `xml:backfill-itens` não foi construído |

## Telas — lado EFD

- `/app/catalogo` — listagem com KPIs (movimentação, valor movimentado, alíq. divergente), alíquota média das notas, top CFOPs/CSTs, painel de drift + timeline de histórico.
- `/app/notas/efd/{id}` — detalhe da nota com catálogo lado a lado (período-fiel; fallback de itens via gêmea PIS/COFINS quando a saída fiscal só tem C190). A rota registrada é `app/notas/{origem}/{id}` (`app.notas.detalhes`), com `origem` ∈ `efd`/`xml`.
- Alertas (dashboard de notas): `detectarNcmFaltando` no `NotasFiscaisAlertService`.

## Telas — visão unificada (construídas)

- `/app/bi/catalogo-itens` — ranking NCM/CFOP por valor cobrindo XML+EFD (`BiCatalogoItensController`),
  com `exportar` (CSV/ZIP), `exportar-xlsx`, `exportar-pdf` e descarte/restauração de alerta.
- Bloco "Catálogo × Notas" em `/app/clearance/alertas` (sem catálogo, NCM divergente, unidade
  divergente, alíquota incompatível), alimentado por `ReconciliacaoXmlEfdService::resumoAlertas()`.

## Convenções

- Chave natural do catálogo: `(user_id, cod_item)` — catálogo do contribuinte, agnóstico à fonte.
- Período-fidelidade (lado EFD): `EfdNota::catalogoPorItem()` reconstrói o cadastro como estava na importação da nota via `CatalogoHistoricoService::valoresNaData()`. Sem histórico → mantém a versão atual (custo zero).
- Quando a visão unificada for construída: service único de leitura `app/Services/Catalogo/NotaItemUnificadoService.php`; no dedup por chave, **EFD vence** (oficialmente apurado); XML-only e EFD-only somam; tolerância de alíquota 0,5pp.
