---
status: concluido
atualizado: 2026-06-23
owner: OficialData
tags: [produtos, bi, regras-faturamento-cfop]
---

# BI Fiscal — Saldo Líquido e CFOPs fora da base comercial

**Status:** ✅ entregue e no ar em prod (2026-06-23). Não commitado (push é do usuário).
**Origem:** feedback do contador (Marcio). Saldo Líquido aparecia negativo (`−R$ 8,75M`) sem sentido + lista de CFOPs que "não compõem faturamento".

## Contexto

Em comércio, na nomenclatura EFD: **Entrada = compra/aquisição**, **Saída = venda/faturamento**.
HIDRATOP (massa real): saídas `R$ 25,69M` > entradas `R$ 16,94M` — saudável.

## Decisões (contador, 2026-06-23)

1. **Saldo Líquido = Saídas − Entradas** (faturamento − aquisições). Positivo quando vende mais que compra. Antes era `Entradas − Saídas` → negativo p/ empresa saudável.
2. **CFOPs que não compõem a base comercial** — a nota **inteira** é excluída (decisão nível-nota) quando qualquer item (C170) ou consolidado (C190) carrega um CFOP da lista.
3. **Escopo = base comercial consistente** — a exclusão vale para faturamento, aquisições, volume de notas/valor, ticket médio e rankings. **A carga tributária NÃO é afetada** (imposto a recolher continua real — devolução/estorno têm efeito tributário legítimo).

## Lista canônica de CFOPs

`config/efd.php` → `cfops_fora_faturamento` (editável via ENV `EFD_CFOPS_FORA_FATURAMENTO`, CSV). Default = 9 do Marcio:

| CFOP | Operação (CONFAZ) |
|---|---|
| 1407 | Compra p/ uso/consumo c/ mercadoria sujeita a ST (entrada) |
| 1915 | Entrada de mercadoria remetida p/ industrialização/conserto |
| 1916 | Retorno de mercadoria remetida p/ industrialização/conserto |
| 2202 | Devolução de compra p/ comercialização (interestadual) |
| 2556 | Compra de material p/ uso ou consumo (interestadual) |
| 5411 | Devolução de compra p/ comercialização c/ ST |
| 5916 | Retorno de mercadoria recebida p/ industrialização/conserto |
| 6915 | Remessa de mercadoria p/ conserto/reparo (interestadual) |
| 6916 | Retorno de mercadoria recebida p/ conserto (interestadual) |

Fora da lista por ora (até validação do Marcio): bonificação, brinde, comodato, remessa simples, transferência, ativo imobilizado, demais devoluções/conserto.

## Implementação

- **`config/efd.php`** (novo) — lista + fonte CONFAZ comentada, editável sem deploy.
- **`app/Services/EfdAgregadorService.php`** — helper `semCfopsForaFaturamento(Builder, $notaCol)` com `whereNotExists` em `efd_notas_consolidados` (C190) e `efd_notas_itens` (C170). Aplicado **dentro de `notasDedup()`** (base comercial única) + em `totalNotas()`. A `carga tributária` (`cargaTributaria*`) usa queries próprias sobre C190/itens, **não passa por `notasDedup`** → imposto preservado.
- **`app/Services/BiService.php`** — `getKpisEfd` (`saldo_liquido`) e `getFluxoMensalEfd` (`saldo`): `saidas − entradas`.
- **`resources/views/autenticado/bi/index.blade.php`** — painel `<details>` "Como funciona — regras de cálculo do BI Fiscal" no topo da aba CFOP (dedup, saldo, chips dos CFOPs vindos do config).

## Onde reflete / não reflete

| Reflete (exclui CFOPs) | Não reflete (preserva) |
|---|---|
| Faturamento, aquisições | Carga tributária / a recolher |
| Volume de notas e valor | Ranking por CFOP da aba (lista os CFOPs — intencional) |
| Ticket médio | |
| Rankings (participante/bloco/UF) | |
| Saldo Líquido, fluxo mensal | |
| Denominador da alíquota efetiva | |

## Testes

`tests/Feature/Bi/CfopForaFaturamentoTest.php` ⚠️ (não existe — conferido 2026-08-15; o mais próximo em `tests/Feature/Bi/` é `CfopTest.php`) — 10 testes (C190, C170, nota mista, faturamento/mensal, notasDedup, totalNotas, carga intacta, saldo). Regressão verde em Bi/Agregador/Dashboard/Validacao.

## Pendente

- Push (do usuário).
- Validação visual em prod com a massa real.
- Decisão do Marcio sobre ampliar a lista de CFOPs.
