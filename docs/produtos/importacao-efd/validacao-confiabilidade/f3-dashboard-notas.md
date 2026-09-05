---
status: concluido
atualizado: 2026-06-02
owner: OficialData
tags: [produtos, importacao-efd, validacao-confiabilidade, f3-dashboard-notas]
---

# F3 — Auditoria do `DashboardNotasFiscaisController` (Dashboard de Notas Fiscais)

> **Status:** ✅ corrigido — 2026-06-02 · Massa: HIDRATOP (user 1).
> 6 abas via JSON + ApexCharts: Visão Geral, CFOP, Participantes, Tributário, Alertas, Compliance.
> **TDD:** `tests/Feature/DashboardNotasFiscaisF3Test.php` — 4 testes / 18 assertions.

## Causa raiz comum
O helper `aplicarFiltros` **não excluía cancelada (P4)** e, com `tipo_efd='todos'` (default), **não deduplicava origem (P1)** → toda aba herdava a dobra. As abas de tributo liam de `efd_notas_itens` (P2/P8).

## Achados e fixes

### 🔴 F3-A1 — Dobra de origem + canceladas nas abas de valor (Visão Geral, Participantes, Compliance)
- **Causa:** sem dedup (P1) e sem `cancelada=false` (P4). A mesma NF-e (fiscal+contribuicoes) somava 2×.
- **Medido (Visão Geral, massa real):** `total_notas` **10.118 → 7.488**; `valor_saidas` **R$ 36.188.758,74 → R$ 25.693.321,49**; `valor_entradas` 16.967.277,55 → 16.937.771,84; modelo 55 **q 8.408 / R$ 49,2mi → q 5.782 / R$ 38,7mi**.
- **Fix:** `aplicarFiltros` agora aplica `cancelada=false` (todas as abas). Novo `aplicarDedupOrigem` aplica o dedup canônico (origem='fiscal' OU sem gêmea fiscal por chave) **só quando tipo_efd='todos'** — chamado em `visaoGeral`, `participantes`, `compliance`. Com `tipo_efd` específico a origem já restringe → sem dedup.
- **Cuidado documentado:** dedup **não** é aplicado nas abas que leem item/C190 por imposto (Tributário, CFOP) — lá fiscal e contribuicoes carregam tributos diferentes da MESMA nota; deduplicar perderia o lado certo.

### 🔴 F3-A2 — Aba Tributário lia tributo dos itens (crédito PIS/COFINS inflado ~200×)
- **Causa:** ICMS de `efd_notas_itens` (≈0 no fiscal, P2 — funcionava por sorte via itens contrib); PIS/COFINS somando itens de **todas as origens** → os itens FISCAIS de entrada carregam PIS/COFINS irrelevante e inflavam o **crédito**.
- **Medido (massa real, crédito):** PIS crédito **R$ 34.355,96 → R$ 168,46**; COFINS crédito **R$ 158.919,87 → R$ 777,33**. Saldo PIS **R$ 25.696 (falso) → R$ 59.883 (correto)**.
- **Fix:** ICMS débito/crédito do **C190** (saída/entrada); PIS/COFINS débito/crédito **só dos itens origem 'contribuicoes'**. Idem evolução mensal e tabela por período. Alerta "PIS/COFINS incompleto" agora avalia só itens de contribuicoes (antes os itens fiscais — sempre 0 — davam falso-positivo ao filtrar a EFD ICMS/IPI, P8). CST ICMS agora do C190 (perfil B detalha por C190).

### 🔴 F3-A3 — Aba CFOP lia itens esparsos e perdia CFOPs inteiros
- **Causa:** CFOP de `efd_notas_itens` (C170). No perfil B os itens fiscais são esparsos → CFOPs inteiros somem.
- **Medido:** total por itens **R$ 27.276.408,51** vs C190 **R$ 38.714.726,74**; o CFOP **5916 (R$ 7.869.304,91)** simplesmente não aparecia na análise por itens.
- **Fix:** CFOP do **`efd_notas_consolidados` (C190/D190)** com `valor_operacao` — fonte autoritativa, uma linha por operação (sem dobra de origem; C190 só existe no fiscal).

## Pendências F3 (🟡/🟢)
- **🟢 Compliance — critério irregular:** usa `situacao_cadastral !== 'ATIVA'` (trataria o código '02' como irregular). Usar `Participante::classificar*` (ver `project_criterio_situacao_regular`). É situação, não valor.
- **Aba Alertas:** delega a `NotasFiscaisAlertService` → auditada na **F7**, não aqui.
- **Edge tipo_efd=PIS/COFINS na aba CFOP:** C190 é fiscal; sob filtro PIS/COFINS-only a aba fica vazia (CFOP é conceito fiscal). Aceitável; sinalizar na UI se virar dúvida.

**Arquivo:** `app/Http/Controllers/Dashboard/DashboardNotasFiscaisController.php`. Sem regressão (suíte `Bi/` segue com as 8 falhas pré-existentes de controller/período).
