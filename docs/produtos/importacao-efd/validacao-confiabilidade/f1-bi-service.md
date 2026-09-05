---
status: em-andamento
atualizado: 2026-08-15
owner: OficialData
tags: [produtos, importacao-efd, validacao-confiabilidade, f1-bi-service]
---

# F1 — Auditoria do `BiService` (consumo de EFD)

> ~~**Status:** 🔴 documentado, fixes não iniciados — 2026-06-02~~
> **Status real:** **A1–A11 corrigidos** no mesmo dia (ver o Log de progresso mais abaixo, e o
> `EfdAgregadorService`, que nasceu daqui e cita este arquivo no docblock). O cabeçalho ficou
> congelado no momento em que o doc foi aberto.
> **Continuam pendentes, conferido no código em 2026-08-15:** 🟡 **A9b** — `getTributarioPorRegime`
> segue como estava (`BiService.php:1358`, o `:1072` da tabela envelheceu) e 🟢 **A12** — o critério
> de "irregular" continua inline (`BiService.php:638`), em vez de usar
> `Participante::classificarSituacao`.
> **Massa:** HIDRATOP, `user_id=1`, `cliente_id=82`, 14 EFDs jan–jul/2024 (7 fiscal + 7 PIS/COFINS), comércio (perfil B). **`xml_notas` = 0 para este user** → todo número abaixo é 100% EFD, sem contaminação XML.
> **Método:** medir o output real de cada método (`app(BiService::class)->metodo($u)`) e cruzar contra (a) SPED bruto, (b) `efd_apuracoes_*` declarada, (c) `efd_notas_consolidados` (C190). Documentar antes de corrigir (ver `feedback_auditoria_estilo_documentado`).

---

## 0. Ground truth da massa (referência para todos os achados)

```
efd_notas por origem / tipo / cancelada
  contribuicoes  entrada  q=9      R$        29.505,71
  contribuicoes  saida    q=3559   R$    14.277.524,26
  contribuicoes  saida(c) q=4      R$             0,00   (cancelada)
  fiscal         entrada  q=2829   R$    16.937.771,84
  fiscal         saida    q=3669   R$    21.911.234,48
  fiscal         saida(c) q=48     R$             0,00   (cancelada)

modelos:  00 NFS-e -> só contribuicoes (993, saída, R$ 3.781.887,01)
          55 NF-e  -> fiscal 5829 + contribuicoes 2579
          57 CT-e  -> só fiscal (717, TODAS entrada, R$ 134.622,28)

chaves presentes nas DUAS origens (P1): 2.578 NF-e
```

### Fontes canônicas confirmadas (gold standard)

| Grandeza | Valor | Fonte | Confere com |
|---|---|---|---|
| **ICMS débito (saída)** | **R$ 415.046,03** | `efd_notas_consolidados` (C190) saída | **bate 1:1 com E110 `icms_tot_debitos` declarado** |
| ICMS crédito (entrada) | R$ 1.754,32 | C190 entrada | — |
| ICMS-ST | R$ 0,00 | C190 `valor_icms_st` | declarado 0 (comércio, sem ST nesta massa) |
| IPI | R$ 0,00 | C190 `valor_ipi` | declarado 0 |
| PIS débito (saída) | R$ 60.051,68 | itens `contribuicoes` saída | declarado M `pis_*_devida` = R$ 58.016,02 |
| COFINS débito (saída) | R$ 277.148,01 | itens `contribuicoes` saída | declarado M `cofins_*_devida` = R$ 267.764,16 |

> **Peculiaridade nova e crítica (corrige A2 do README):** ICMS NÃO está em "itens vazios". Está vazio **só nos itens de origem `fiscal`** (R$ 0,04 — perfil B usa C190, não C170). Mas os **itens de origem `contribuicoes` (C170 do arquivo PIS/COFINS) CARREGAM `valor_icms` = R$ 416.578,65** — quase igual ao C190. Logo, todo método que faz `SUM(efd_notas_itens.valor_icms)` **sem filtrar origem** lê ~R$ 416k (não R$ 0), pegando ICMS do arquivo errado (PIS/COFINS) por coincidência numérica. É mais perigoso que "mostra zero": mostra um número plausível vindo da fonte errada e frágil.

### Definições canônicas a reusar (enshrined)

**Q-MOV — valor de notas por operação (faturamento/compras), dedup de origem (P1)**
```sql
-- Escrituração FISCAL é a base de saídas/entradas de mercadoria (ICMS/IPI).
-- Somam-se apenas os documentos que SÓ existem no PIS/COFINS: NFS-e (modelo 00,
-- serviços) não têm escrituração fiscal. Evita dobrar as 2.578 NF-e compartilhadas.
SELECT SUM(valor_total)
FROM efd_notas
WHERE user_id = :u
  AND tipo_operacao = :tipo            -- 'saida' | 'entrada'
  AND cancelada = false                -- P4
  AND (origem_arquivo = 'fiscal' OR modelo = '00');   -- P1 + serviços
```
- saída = **R$ 25.693.121,49** (fiscal 21.911.234,48 + NFS-e 3.781.887,01)
- entrada = **R$ 16.937.771,84** (fiscal; as 9 entradas `contribuicoes` são NF-e duplicadas, descartadas)
- _Edge bulletproof:_ existe **1** NF-e que só vive em `contribuicoes` (2.579 modelo-55 contrib − 2.578 compartilhadas). A regra `modelo='00'` a perde. Se precisar zerar o gap: `... OR (origem_arquivo='contribuicoes' AND (chave_acesso IS NULL OR chave_acesso NOT IN (SELECT chave_acesso FROM efd_notas WHERE user_id=:u AND origem_arquivo='fiscal' AND chave_acesso IS NOT NULL)))`. Impacto da simplificação: < 0,001% — aceitável, mas documentar.

**Q-CARGA — carga tributária (débito sobre saídas)**
```sql
-- ICMS/ST/IPI: do C190 (consolidado fiscal), saída, NÃO-cancelada. Bate com E110.
SELECT SUM(c.valor_icms)    AS icms,
       SUM(c.valor_icms_st) AS icms_st,
       SUM(c.valor_ipi)     AS ipi
FROM efd_notas_consolidados c
JOIN efd_notas n ON n.id = c.efd_nota_id
WHERE c.user_id = :u AND n.tipo_operacao = 'saida' AND n.cancelada = false;
-- PIS/COFINS: itens da origem 'contribuicoes', saída, NÃO-cancelada.
SELECT SUM(i.valor_pis) AS pis, SUM(i.valor_cofins) AS cofins
FROM efd_notas_itens i
JOIN efd_notas n ON n.id = i.efd_nota_id
WHERE i.user_id = :u AND n.origem_arquivo = 'contribuicoes'
  AND n.tipo_operacao = 'saida' AND n.cancelada = false;
```
- Total carga saída ≈ **R$ 752.245,72** (icms 415.046,03 + pis 60.051,68 + cofins 277.148,01)
- **Alíquota efetiva canônica ≈ 752.245,72 / 25.693.121,49 = 2,93%**
- Alternativa "declarado" (headline): usar `efd_apuracoes_icms`/`_contribuicoes` direto (mais limpo p/ números de capa; itens dão granularidade mês/nota/participante).

---

## Achados por método

Severidade: 🔴 entrega número falso pro contador · 🟡 distorce mas não inverte conclusão · 🟢 cosmético/menor.

### 🔴 A1 — `getFaturamentoPorPeriodo` dobra faturamento + conta canceladas
- **Linhas:** `BiService.php:43-56`.
- **Causa:** query `efd_notas` filtra `tipo_operacao='saida'` mas **(i) não filtra `origem_arquivo` (P1)** e **(ii) não exclui `cancelada` (P4)**.
- **Impacto medido:** método retorna **R$ 36.188.758,74** (qtd 7.280). Canônico Q-MOV saída = **R$ 25.693.121,49**. **Inflação de R$ 10.495.637,25 (+40,8%)** pelas 2.578 NF-e compartilhadas. Conta ainda 52 notas canceladas no `qtd_notas` (valor 0, mas qtd suja).
- **Fix:** aplicar Q-MOV(saida). Decisão: incluir NFS-e (serviços) — sim, é receita real (R$ 3,78mi). XML continua como está (`tipo_nota`/`finalidade`).

### 🔴 A2 — `getCargaTributaria` quebrada em 4 eixos
- **Linhas:** `BiService.php:245-261` (bloco EFD).
- **Causa 1 (P3 — explosão de join):** `leftJoin efd_notas_itens` faz `SUM(n.valor_total)` contar a nota 1×/item. Faturamento EFD do método = **R$ 195.189.627,95** vs canônico 25,69mi → **inflado 7,6×** (pior que os 2,4× estimados no README, pois soma itens de AMBAS as origens).
- **Causa 2 (P2/P8 — fonte errada de ICMS):** `SUM(i.valor_icms)` sem filtro de origem = **R$ 416.578,69**, lido dos itens `contribuicoes` (arquivo PIS/COFINS), não do C190 fiscal. Coincide com o canônico (415k) por sorte — frágil e conceitualmente errado; mistura entrada+saída.
- **Causa 3 (PIS/COFINS dupla-fonte):** `SUM(i.valor_pis)`/`valor_cofins` somam itens de **fiscal + contribuicoes** → PIS **R$ 94.407,64** (canônico débito 60.051,68 → +57%); COFINS **R$ 436.067,88** (canônico 277.148,01 → +57%). Mistura crédito (entrada) e débito (saída).
- **Causa 4 (ST/IPI hardcoded):** `0::numeric as icms_st` e `0 as ipi`. Aqui ambos são 0 de verdade, então mascarado — mas quebraria em EFD de indústria/ST.
- **Impacto medido:** alíquota efetiva exibida = **0,49%** (denominador 195mi). Canônica = **2,93%**. Mensagem ao contador: "empresa quase não paga tributo" — falso.
- **Fix:** trocar bloco EFD por Q-CARGA (C190 p/ ICMS/ST/IPI saída; itens `contribuicoes` p/ PIS/COFINS saída) e Q-MOV p/ faturamento. Remover join explosivo.

### 🔴 A3 — `getKpisEfd` agrega tudo errado + `notas_sem_itens` é ~100% falso-positivo
- **Linhas:** `BiService.php:549-596`.
- **Causa A (saídas/entradas dobram):** `total_saidas_valor` = R$ 36.188.758,74 (= A1, dobra). `total_entradas_valor` = R$ 16.967.277,55 (fiscal 16.937.771,84 + 9 NF-e contrib dup) — sem dedup nem `cancelada`.
- **Causa B (carga):** `carga_tributaria` = R$ 947.054,21 = `SUM(itens icms+pis+cofins)` de TODAS as origens, sem split débito/crédito. Canônico (débito saída) = R$ 752.245,72.
- **Causa C (`notas_sem_itens` — P2):** `leftJoin itens whereNull(i.id)` exclui só modelo 57. Retorna **3.726**. Mas **4.391 dessas notas têm linha em `efd_notas_consolidados` (C190)** — perfil B escritura via C190, não C170. É ruído quase total (3.722 NF-e fiscais + 4 NFS-e). Vira KPI alarmante e alimenta alerta "sem itens" (ver F7).
- **Impacto:** KPI de capa do BI inteiro mente em valor, carga e qualidade.
- **Fix:** saídas/entradas via Q-MOV; carga via Q-CARGA; `notas_sem_itens` deve considerar nota "sem itens" apenas se **não tiver C170 E não tiver C190** (ou redefinir como "notas órfãs de qualquer detalhamento"). CT-e (57) já é exceção legítima.

### 🔴 A4 — `getResumoGeral` dobra vendas/compras/notas e mistura tributos
- **Linhas:** `BiService.php:420-448`.
- **Impacto medido:** `total_vendas` = R$ 36.188.758,74 (dobra, = A1); `total_compras` = R$ 16.967.277,55 (dobra entradas); `total_notas` = **10.118** (= 6.546 fiscal + 3.572 contrib, conta as 2.578 NF-e 2×); `total_tributos` = R$ 947.054,21 (itens de tudo, misturado); `aliquota_media` = 2,62%. `total_fornecedores`/`total_clientes` por `participante_id` (sem dedup de origem, mas participante é o mesmo id → menos afetado).
- **Fix:** vendas/compras via Q-MOV; tributos via Q-CARGA; `total_notas` deduplicar por `chave_acesso` (NF-e em 2 origens = 1 nota), tolerando `chave NULL` (NFS-e, P7).

### 🟡 A5 — `getEntradasVsSaidas` dobra saídas (e entradas)
- **Linhas:** `BiService.php:325-338`. Sem `origem_arquivo`, sem `cancelada`.
- **Impacto medido:** saidas = R$ 36.188.758,74 (canônico 25,69mi); entradas = R$ 16.967.277,55 (canônico 16,94mi). Saldo e gráfico distorcidos.
- **Fix:** Q-MOV por tipo.

### 🟡 A6 — `getScoreCarteira.valor_total_base` soma todas as notas (dobra)
- **Linhas:** `BiService.php:924`, `928-933`. `SUM(valor_total)` de `efd_notas` sem origem/cancelada/operação.
- **Impacto medido:** `valor_total_base` = **R$ 53.156.036,29** (fiscal+contrib, entrada+saída, com dobra). `percentual_em_risco` = valor_em_risco / base → denominador inflado → **subestima o % em risco** (mente pra menos, perigoso num score). `participantes_ativos` = 352 (distinct `participante_id` — não afetado por P1).
- **Fix:** base via Q-MOV (decidir se base = saídas, ou saídas+entradas dedup). `valor_em_risco` idem com mesmo critério de dedup.

### 🟡 A7 — `getTributosPorTipo` / `getTributosPorTipoEfd` somam tributo de itens sem origem/split
- **Linhas:** `BiService.php:518-528` e `711-723`.
- **Impacto medido (`getTributosPorTipoEfd`):** ICMS R$ 416.578,69 (fonte errada, ~ok por sorte), PIS R$ 94.407,64 (canônico débito 60.051,68), COFINS R$ 436.067,88 (canônico 277.148,01) — PIS/COFINS inflados ~57% por somar fiscal+contrib e misturar crédito/débito. ICMS-ST/IPI ausentes no EFD.
- **Fix:** ICMS via C190; PIS/COFINS via itens `contribuicoes`; decidir se o card mostra débito (saída) ou movimento total — hoje é ambíguo.

### 🟡 A8 — `getVolumePorBlocoEfd` classifica NF-e duplicada como "serviços" e dobra volume
- **Linhas:** `BiService.php:645-667`. Bloco vem de `imp.tipo_efd` (`EFD PIS/COFINS → notas_servicos`).
- **Impacto medido:** `notas_servicos` = R$ 14.307.029,97 / 3.572 notas — mas dessas, **2.578 são NF-e de mercadoria** (modelo 55) duplicadas do fiscal, não serviços. `notas_mercadorias` = R$ 38,7mi / 5.829 (fiscal). A mesma NF-e entra em merc (fiscal) E serv (contrib). "Serviços" reais = só as 993 NFS-e (R$ 3,78mi).
- **Fix:** classificar bloco por `modelo` da nota (00→serviços, 57→transportes, demais→mercadorias), não por `tipo_efd`; deduplicar por origem.

### 🟡 A9 — `getTributarioEfd` / `getTributarioPorRegime` leem tributo de itens (frágil)
- **Linhas:** `BiService.php:993-1027` (`getTributarioEfd` usa subquery por nota — **sem explosão de join**, bom) e `1116-1154` (`getTributarioPorRegime`, subquery agrupada — também sem explosão).
- **Impacto medido (`getTributarioEfd`):** icms_deb R$ 414.824,37 / icms_cred R$ 1.754,32 / pis_deb R$ 60.051,68 / cofins_deb R$ 277.148,01 — **muito próximo do canônico** porque (a) split débito/crédito por `tipo_operacao` está certo e (b) itens fiscais carregam icms≈0 então o ICMS vem dos itens contrib. Frágil: depende de itens `contribuicoes` carregarem ICMS; deveria ler ICMS do C190. Sem filtro de `cancelada`.
- **Severidade 🟡:** números hoje quase corretos, mas por coincidência estrutural — não à prova de balas. `getTributarioPorRegime` herda o mesmo (ICMS via itens).
- **Fix:** ICMS via C190; manter split débito/crédito; adicionar `cancelada=false`.

### 🟡 A10 — `getRankingParticipantes` / `getTopParticipantesEfd` / `getTopClientes` / `getTopFornecedores`: volume por participante sem dedup de origem
- **Linhas:** `670-709`, `732-787`, `78-141`, `146-209`.
- **Causa:** `join participantes` é 1:1 (não explode), mas `SUM(n.valor_total)` sem `origem_arquivo`/`cancelada` conta a NF-e compartilhada 2× **se o participante aparecer nas duas origens**. `totalGeral` (ranking) idem → percentuais distorcidos. `getTopParticipantesEfd`/Ranking não filtram cancelada.
- **Impacto:** volume e % por participante inflados para participantes com NF-e em ambas as origens; `total_entradas`/`total_saidas` no ranking idem.
- **Fix:** aplicar dedup de origem (Q-MOV) ao agregar por participante.

### 🟡 A11 — Janela default de 12 meses zera dados de 2024
- **Linhas:** `getAliquotaEfetivaEfd:1070`, `getTributarioMensalEfd:1032`, `getFluxoMensalEfd:608`, `getFichaParticipante:1196` — todos default `$inicio = $fim->subMonths(11)`.
- **Impacto medido:** sem filtro de data, hoje (2026-06-02) a janela é jul/2025→jun/2026. A massa é jan–jul/2024 → **`getAliquotaEfetivaEfd` retorna vl_saidas=0 / tributos=0 / alíquota=0** (e os mensais ficam vazios). Em uso real o usuário passa o período, então é artefato de default — mas mascara dados e atrapalha QA/telas sem filtro.
- **Severidade 🟡:** comportamento de borda; documentar. Avaliar default = "últimos 12 meses COM dados" (derivar de `MAX(data_emissao)`), como `getFluxoMensalEfd` já faz parcialmente via `MIN`.

### 🟢 A12 — `getKpisEfd`/`getTopParticipantesEfd`/Ranking: critério "irregular" hardcoded
- **Linhas:** `562`, `700`, `778`, etc.: `UPPER(situacao) NOT IN ('02','ATIVA')`.
- **Observação:** existe ponto único `Participante::classificarSituacao`/scopes (ver `project_criterio_situacao_regular`). Está reimplementado inline e trata `NULL` corretamente (exclui), mas duplica regra. Não é número falso (situação, não valor) → 🟢. Fix oportunístico: usar scope/método do model.

---

## Log de progresso — fixes aplicados (2026-06-02)

**Helper canônico criado:** `App\Services\EfdAgregadorService` (injetado no `BiService`). Métodos:
`faturamento`, `faturamentoMensal`, `totalNotas` (Q-MOV); `cargaTributariaDebitoSaida`,
`cargaTributariaDebitoSaidaMensal`, `cargaTributariaApurada` (Q-CARGA).
**TDD:** `tests/Feature/EfdAgregadorServiceTest.php` — 6 testes / 20 assertions, verde. Cenário
sintético cobre P1 (dedup origem), P2 (ICMS via C190, não itens-fiscais-lixo), P4 (cancelada),
P5 (entrada×saída), P7 (NFS-e sem chave) e a NF-e órfã só-em-contribuicoes.
**Validação na massa real (user 1):** o service reproduz o gold — faturamento saída
R$ 25.693.321,49 (inclui a 1 NF-e órfã, +R$ 200 sobre a regra simples), ICMS débito-saída
R$ 415.046,03 (= E110), carga apurada R$ 739.071,89, alíquota 2,93% (débito) / 2,88% (apurada).

| Achado | Status | Antes → Depois (massa real) | Arquivo |
|---|---|---|---|
| **A1** `getFaturamentoPorPeriodo` | ✅ corrigido | R$ 36.188.758,74 → **R$ 25.693.321,49** (qtd 7.280 → 4.659) | `BiService.php:43` |
| **A2** `getCargaTributaria` | ✅ corrigido | fat R$ 195,2mi → **R$ 25,69mi**; alíquota **0,49% → 2,93%**; ICMS via C190; PIS/COFINS só débito-saída; ST/IPI do C190 | `BiService.php:239` |
| **A3** `getKpisEfd` | ✅ corrigido | saídas 36mi→25,69mi; carga 947k→752k; **`notas_sem_itens` 3.726 → 0** (52 eram canceladas, agora excluídas) | `BiService.php:549` |
| **A4** `getResumoGeral` | ✅ corrigido | vendas 36mi→25,69mi; notas 10.118→**7.488** (dedup chave); tributos via débito-saída | `BiService.php:402` |
| **A5** `getEntradasVsSaidas` | ✅ corrigido | saídas 36mi→25,69mi; entradas dedup | `BiService.php:290` |
| **A6** `getScoreCarteira` | ✅ corrigido | base E `valor_em_risco` na MESMA base dedup: base R$ 53,1mi → **R$ 42,63mi** (= saídas 25,69 + entradas 16,94). % em risco deixa de subestimar. | `BiService.php` |
| **A7** `getTributosPorTipo(Efd)` | ✅ corrigido | via `cargaTributariaDebitoSaida`: PIS **94k → 60.051,68**, COFINS **436k → 277.148,01**, ICMS 415.046,03 | `BiService.php` |
| **A8** `getVolumePorBlocoEfd` | ✅ corrigido | classifica por `modelo` + dedup: serviços **R$ 14,3mi/3.572 (NF-e dobrada) → R$ 3,78mi/989 (NFS-e real)**; mercadorias 38,7mi/5.782 | `BiService.php` |
| **A9** `getTributarioEfd` | ✅ corrigido | ICMS via C190 (`tributarioCreditoDebito`): icms_deb 415.046,03, icms_cred 1.754,32; PIS/COFINS via itens contrib | `BiService.php` |
| **A9b** `getTributarioPorRegime` | 🟡 pendente | **caveat de modelagem:** ICMS vive na linha `fiscal`, PIS/COFINS na linha `contribuicoes` da MESMA NF-e (rows distintas). Tributo correto por participante exige unir ICMS(C190 fiscal)+PIS/COFINS(itens contrib) por chave/participante — não é só trocar a base. Deixado intacto p/ não introduzir undercount. | `BiService.php:1072` |
| **A10** ranking/top participantes | ✅ corrigido | `notasDedup` em `getRankingParticipantes`, `getTopParticipantesEfd`, `getTopClientes`, `getTopFornecedores` (volume e % deixam de dobrar p/ participante nas 2 origens) | `BiService.php` |
| **A11** janela default 12m zera 2024 | ✅ corrigido | helper `janelaEfd` deriva janela de MIN/MAX(data_emissao). `getAliquotaEfetivaEfd` saía **tudo zero** → agora 25,69mi/752k em 8 meses. Idem `getTributarioMensalEfd`. | `BiService.php` |
| **A12** critério irregular hardcoded | 🟢 pendente | usar `Participante::classificar*` (cosmético, não é número falso) | — |
| **F9** `getFichaParticipante` | ⬜ frente F9 | notas por participante; mesma janela default + tributo via itens — tratar na F9 | `BiService.php:1114` |

**Sem regressão:** suíte `tests/Feature/Bi/` tinha 10 falhas no `BiService` original; após o refactor completo → **8 falhas pré-existentes** (7 de resolução de período no controller + 1 pin intencional `?v=`, nenhuma tocada por esta frente) e **20 passes** (inclui os 8 testes novos do `EfdAgregadorServiceTest`). Pint limpo.

**Estado F1:** núcleo + secundários corrigidos (A1–A11 ✅, exceto A9b/A12/F9). `EfdAgregadorService` virou o ponto único de agregação de EFD — métodos: `notasDedup`, `faturamento(Mensal)`, `totalNotas`, `cargaTributariaDebitoSaida(Mensal)`, `cargaTributariaApurada`, `tributarioCreditoDebito`. 8 testes / 29 assertions.

---

## Resumo executivo (impacto na massa real)

| Grandeza | BiService hoje | Canônico | Erro |
|---|---|---|---|
| Faturamento saída (`getFaturamentoPorPeriodo`) | R$ 36.188.758,74 | R$ 25.693.121,49 | **+40,8%** |
| Faturamento p/ alíquota (`getCargaTributaria`) | R$ 195.189.627,95 | R$ 25.693.121,49 | **+660%** (join) |
| Alíquota efetiva (`getCargaTributaria`) | 0,49% | 2,93% | **−83%** |
| Carga tributária (`getKpisEfd`) | R$ 947.054,21 | R$ 752.245,72 | +25,9% (mistura) |
| PIS (`getTributosPorTipoEfd`) | R$ 94.407,64 | R$ 60.051,68 | +57% |
| COFINS (`getTributosPorTipoEfd`) | R$ 436.067,88 | R$ 277.148,01 | +57% |
| Total notas (`getResumoGeral`) | 10.118 | ~7.540 (dedup chave) | +34% |
| `notas_sem_itens` (`getKpisEfd`) | 3.726 | ~0 (têm C190) | falso-positivo |
| Base do score (`getScoreCarteira`) | R$ 53.156.036,29 | (def. pendente) | dobra |

## Ordem de ataque proposta (por coerência, não urgência)
1. **Criar os helpers canônicos** `faturamentoEfd(tipo)` e `cargaTributariaEfd()` num único ponto (trait/método privado ou um `EfdAgregadorService`) — TDD provando os números acima.
2. Refatorar A1, A2, A3, A4 (núcleo: faturamento + carga) para consumir os helpers.
3. A5–A8 (volume/entradas/score/tributos por tipo).
4. A9–A10 (tributário/regime/ranking — já quase certos, blindar fonte ICMS + dedup).
5. A11 (janela default) — decisão de produto.
6. A12 — refactor oportunístico p/ `Participante::classificar*`.

**Decisões fechadas (2026-06-02):**
- **Faturamento inclui NFS-e (serviços):** ✅ sim (receita real, R$ 3,78mi). Q-MOV = `origem='fiscal' OR modelo='00'`.
- **Helpers centralizados em `EfdAgregadorService`** (novo), injetável também por F3/F6.
- **Carga tributária efetiva = tributo A RECOLHER declarado na apuração (gold), com débito-sobre-saídas como fonte granular.** Raciocínio contábil (legislação BR):
  - Em regime **não-cumulativo**, o débito bruto destacado nas saídas **não é a carga** — créditos de entrada (ICMS, PIS/COFINS) o reduzem. O ônus real recolhido ao fisco é o **"a recolher"** da apuração (E110 `icms_a_recolher` + ST + IPI; M `pis/cofins_total_recolher`), que já consolida créditos, ST, IPI, ajustes e saldo credor anterior. Esse é o número de **capa** (alíquota efetiva sobre faturamento).
  - **HIDRATOP é regime cumulativo** (`cod_inc_tributaria='2'` = exclusivamente cumulativo, Lucro Presumido; PIS 0,65% + COFINS 3% sem crédito) e tem **créditos de ICMS ínfimos** (R$ 1.754 em R$ 16,9mi de entradas). Por isso débito-saída ≈ a-recolher aqui — o que **valida** usar débito-saída como proxy granular onde a apuração não desagrega (por mês/CFOP/participante).
  - **Números canônicos (gold, a recolher):** ICMS 413.291,71 + ST 0 + IPI 0 + PIS 58.016,02 + COFINS 267.764,16 = **R$ 739.071,89** → **alíquota efetiva 2,88%**. Débito-saída (granular): R$ 752.245,72 → 2,93%. (Hoje o método mostra **0,49%**.)
  - **Período:** a apuração **ICMS** tem `periodo_inicio` (autoritativo — as notas vazam p/ meses vizinhos, ex. imp #1 tem notas de 2023-12). A apuração **contribuições NÃO tem coluna de período**, mas cada importação PIS/COFINS é **mês único e limpo** (deriva de `data_emissao` das notas). `efd_importacoes` não tem coluna de período.
- **Base do `getScoreCarteira`** = **saídas** (faturamento Q-MOV); `valor_em_risco`/base com mesmo critério de dedup. (Decisão minha; sinalizar ao usuário se quiser saídas+entradas.)
