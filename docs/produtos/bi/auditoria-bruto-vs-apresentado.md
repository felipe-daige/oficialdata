---
status: concluido
atualizado: 2026-06-04
owner: OficialData
tags: [produtos, bi, auditoria-bruto-vs-apresentado]
---

# Auditoria — SPED bruto × o que apresentamos ao contador

> **Status:** concluída 2026-06-04 — **bate 1:1** no perfil auditado.
> **Massa:** user 1 / cliente 82 / HIDRATOP COMERCIO (CNPJ 97551165000193), **jan/2024**.
> **Arquivos:** import #21 `EFD ICMS/IPI` + import #22 `EFD PIS/COFINS` (regime **cumulativo**, comércio perfil B).
> **Método:** extração do `.txt` bruto direto da coluna `efd_importacoes.arquivo_base64` (que guarda o texto bruto, sem newlines), parse dos registros canônicos, confronto contra `efd_*` no banco e contra `BiService`.

## Resultado — diferença zero no declarado

| Métrica | SPED bruto | Banco / BI | Fonte SPED |
|---|---|---|---|
| Receita — mercadorias (NF-e) | 2.617.192,48 | 2.617.192,48 | C190/C100 saída (#21) |
| Receita — serviços (NFS-e) | 359.120,68 | 359.120,68 | A100 saída (#22) |
| **Receita total** | **2.976.313,16** | **2.976.313,16** | — |
| Compras — mercadoria | 2.364.945,51 | 2.364.945,51 | C190 entrada (#21) |
| Compras — frete CT-e | 18.144,12 | 18.144,12 | D100 (#21, modelo 57) |
| ICMS débito / a recolher | 36.640,20 / 35.605,35 | idem | E110 (#21) |
| PIS devido / a recolher | 7.822,65 | 7.822,65 | M200 (#22) |
| COFINS devido / a recolher | 36.104,54 | 36.104,54 | M600 (#22) |

**Cross-checks internos do arquivo:** E110 débito = C190 saída ICMS; E110 crédito = C190 entrada ICMS; saldo apurado = débito − crédito = 35.605,35. Tudo fecha.

**Dedup verificado:** as NF-e de mercadoria existem nos dois arquivos; o sistema conta **uma vez** (do `fiscal`, 2.617.192,48) e não soma o C100 do PIS/COFINS (1.580.249,73). As NFS-e só existem no #22 e entram exatas. Nada dobrou.

## Observações (não são erros)

1. **PIS/COFINS computado das notas × declarado:** difere por **centavos** (PIS 7.823,36 vs 7.822,65; COFINS 36.104,89 vs 36.104,54) — arredondamento item-a-item × apuração consolidada (0,001%), flag verde. O declarado (o que vai ao fisco) é exato.
2. **"Compras" mistura mercadoria + frete CT-e** e **"Tributação" é carga bruta, não a recolher.** Ambos endereçados na entrega de 2026-06-04 (abaixo).

## Ajustes entregues nesta sessão (decorrentes da auditoria)

- **A — Impostos a recolher (líquido):** `BiService::getResumoGeral` ganhou `total_a_recolher` (= `EfdAgregadorService::cargaTributariaApurada`, agora com filtro de `clienteId`). KPI "Tributação" passou a mostrar **Carga bruta** + **A recolher** (R$ 79.532,54 em jan/2024).
- **B — Frete separado das compras:** `getResumoGeral` ganhou `total_frete` (entrada modelo 57) e `total_compras_mercadoria`. KPI "Aquisições" mostra **Merc.** + **Frete** distintos.
- **C — este documento.**
- Teste: `tests/Feature/Bi/ResumoGeralBreakdownTest.php` (frete/mercadoria/a recolher).

## Escopo NÃO coberto (pendências de massa)

A extração está fiel **para este perfil**. Não exercitado (sem massa real): indústria com **IPI**, **Lucro Real / não-cumulativo** (créditos de PIS/COFINS), inventário **bloco H**, demais registros do **bloco F**. Repetir o confronto quando houver EFD desses perfis. Ver `project_efd_bloco_f_pendencias`, `project_efd_bloco_h_pendente`.
