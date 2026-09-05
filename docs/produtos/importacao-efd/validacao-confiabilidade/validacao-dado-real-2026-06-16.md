---
status: concluido
atualizado: 2026-06-16
owner: OficialData
tags: [produtos, importacao-efd, validacao-confiabilidade, validacao-dado-real-2026-06-16]
---

# Validação com dado real — reconciliação computado × declarado (2026-06-16)

> **O que é:** prova objetiva de que as features que consomem EFD entregam número fiel à
> **declaração oficial** do contribuinte, rodada contra a massa real importada (não fixtures).
> Complementa as auditorias F1–F9 (correção de código) com a reconciliação numérica final.
>
> **Massa:** user_id 1, cliente_id 3, 14 EFDs (7 ICMS/IPI + 7 PIS/COFINS), jan–jul/2024,
> comércio perfil B (regime cumulativo). 10.118 `efd_notas`, 13.851 itens, 3.636 catálogo.
>
> **Método:** os mesmos serviços que alimentam as telas (`EfdAgregadorService`,
> `ResumoFiscalService`, `CruzamentoApuracaoService`) rodados via tinker, comparados contra
> `efd_apuracoes_icms` (E110/E116/E210/E250) e `efd_apuracoes_contribuicoes` (M200/M600).

---

## 1. Carga tributária débito-saída — computado (notas) × declarado (apuração)

| Tributo (débito-saída) | Computado pelo BI | Declarado no SPED | Divergência |
|---|---|---|---|
| **ICMS** | R$ 415.046,03 (C190) | R$ 415.046,03 (E110 `icms_tot_debitos`) | **0,000%** |
| **PIS** | R$ 60.051,68 | R$ 60.036,10 (M200 nc+cum) | 0,03% |
| **COFINS** | R$ 277.148,01 | R$ 277.089,70 (M600 nc+cum) | 0,02% |
| **Faturamento saída** (dedup origem) | R$ 25.693.321,49 | — (gold) | exato |

As diferenças de 0,02–0,03% em PIS/COFINS são arredondamento por nota (centavos sobre dezenas de
milhar). ICMS bate **1:1** com a apuração declarada. Fonte do ICMS é o **C190** (`efd_notas_consolidados`),
não os itens — no perfil B o C170 fiscal vem com ICMS≈0 (peculiaridade P2).

## 2. "A Recolher & Vencimentos" (Fechamento Mensal) — tela × apuração líquida

Quadro do `/app/resumo-fiscal` (guias E116 cod 310 + débito especial 350 + E250 ST 333 +
PIS/COFINS `*_total_recolher`) reconciliado contra a apuração líquida do SPED
(`icms_a_recolher + icms_deb_especiais + st_icms_recolher + st_deb_especiais`):

| Competência | ICMS tela (E116/E250) | ICMS SPED (E110/E210) | dif | PIS+COFINS | Total a recolher |
|---|---|---|---|---|---|
| 2024-01 | 87.483,27 | 87.483,27 | 0,00 | 43.927,19 | 131.410,46 |
| 2024-02 | 114.448,29 | 114.448,29 | 0,00 | 40.245,19 | 154.693,48 |
| 2024-03 | 122.208,33 | 122.208,29 | 0,04 | 45.607,07 | 167.815,40 |
| 2024-04 | 90.495,87 | 90.495,87 | 0,00 | 39.444,40 | 129.940,27 |
| 2024-05 | 106.657,80 | 106.657,80 | 0,00 | 53.223,36 | 159.881,16 |
| 2024-06 | 122.343,52 | 122.343,52 | 0,00 | 50.586,22 | 172.929,74 |
| 2024-07 | 126.993,61 | 126.993,61 | 0,00 | 52.746,75 | 179.740,36 |
| **Total** | | | | | **R$ 1.096.410,87** |

Bate **ao centavo** (só 2024-03 com R$0,04 de arredondamento). O número que o contador mais olha —
*quanto pagar e quando* — é fiel.

## 3. Cruzamento declarado × notas (flag verde/amarelo/vermelho) — 7 meses

`CruzamentoApuracaoService::paraCompetencia` (verde ≤2% / amarelo ≤10% / vermelho / neutro):

| Mês | ICMS débito | ICMS crédito | PIS | COFINS |
|---|---|---|---|---|
| 2024-01 | 🟢 0,00% | 🟢 0,00% | 🟢 0,01% | 🟢 0,00% |
| 2024-02 | 🟢 0,00% | 🟢 0,00% | 🟢 0,01% | 🟢 0,00% |
| 2024-03 | 🟢 0,00% | 🟢 0,00% | 🟢 0,01% | 🟢 0,00% |
| 2024-04 | 🟢 0,00% | neutro | 🟢 0,02% | 🟢 0,00% |
| 2024-05 | 🟢 0,00% | 🟢 0,00% | 🟢 0,00% | 🟢 0,00% |
| 2024-06 | 🟢 0,00% | neutro | 🟢 0,00% | 🟢 0,00% |
| 2024-07 | 🟢 0,00% | neutro | 🟢 0,12% | 🟢 0,12% |

Todos verde. `neutro` (abr/jun/jul no crédito ICMS) = declarado e computado ambos 0 → **não pinta
verde falso** (regra "não finge conformidade", `classificarFlag` com `temFonte`). Divergência máxima
do período: 0,12%.

## 4. Testes (árvore atual, branch `feat/xml-decidir-depois-auto-cliente`)

- F1–F9: 43 passed / 137 assertions (`EfdAgregadorServiceTest`, `…F3..F9Test`, `ResumoFiscalCruzamentoTest`).
- Fechamento: 21 passed (`ResumoFiscalARecolherTest`, `ResumoFiscalCruzamentoTest`, `CruzamentoApuracaoServiceTest`).

## 5. Conclusão e limites

✅ **A camada de consumo de EFD é confiável** para comércio/regime cumulativo (perfil B): BI,
Resumo Fiscal, Dashboard de Notas, Catálogo, Ficha e o sistema de flags refletem as declarações
oficiais com divergência ≤0,12% (arredondamento).

⚠️ **Não exercitado** (falta SPED real do perfil): regime **não-cumulativo** (M100/M500) e
**indústria** (IPI/DIFAL, perfil A). Valor/vencimento das guias sempre corretos; só o *rótulo* do
código de receita (310/350/333) é UF-dependente, com fallback genérico seguro.

⚠️ **Falta** validação visual nas telas (a camada de dados está provada).
