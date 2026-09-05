---
status: concluido
atualizado: 2026-05-17
owner: app/Laravel
tags: [produtos, bi, auditoria-pos-extracao-2026-05-16]
---

# Auditoria do BI Fiscal pós-extração EFD — 2026-05-16

> **Status:** **em execução** — 4/8 fechados (#1 volume_blocos + #3b devoluções + #2 dedup contagens + #4 validado com massa real), 1 adiado por medição (#5), 1 com fix delegado a outra frente (#8 → roadmap do escopo cliente), 2 restantes para decisão de produto (#6 IPI schema, #7 semântica participantes_ativos). #2 tem decisão pendente para valores monetários.
> **Owner:** app/Laravel
> **Escopo:** revisão dos métodos do `App\Services\BiService` após o fechamento da auditoria de extração EFD em [`../../_arquivo/specs-concluidas/importacao-efd/inconsistencias-extracao-2026-05-15.md`](../../_arquivo/specs-concluidas/importacao-efd/inconsistencias-extracao-2026-05-15.md). Pergunta-mãe: o BI estava enviesado pelos bugs da extração?
>
> **Diretriz de execução** (memória): cada achado documentado com causa, impacto medido em massa real e severidade explícita; ordem de ataque por consistência (não por urgência isolada); regras de negócio (CFOPs, mappings) com fonte CONFAZ/SPED comentada no código; TDD obrigatório mesmo em fix de 1 linha. Ver `feedback_auditoria_estilo_documentado`.

## Resposta curta

**Não, mas tinha um bug próprio análogo, escondido pela mesma confusão "fiscal vs contribuições".**

- `BiService` **nunca leu** `efd_importacoes.resumo_final`, `efd_importacoes.total_notas`, nem `efd_notas.origem_arquivo`. Toda métrica é query direta em `efd_notas` / `efd_notas_itens` / `efd_participantes`. Logo os bugs BUG-1/2/3 da extração não afetaram o BI.
- **Porém** o método `getVolumePorBlocoEfd` classificava notas pelo **tipo da escrituração** (`imp.tipo_efd`) em vez de pelo **modelo do documento** — exatamente a mesma lógica errada que os bugs do n8n usavam. Resultado: NF-e modelo 55 escrituradas em EFD PIS/COFINS caíam no balde "serviços".

## Achado #1 — `getVolumePorBlocoEfd` classifica por `tipo_efd` em vez de `modelo` 🔴

**Severidade:** crítica. Engana o usuário em quantidade, valor e composição do faturamento.

**Causa:**
```php
// ANTES
$blocoExpr = "CASE WHEN imp.tipo_efd = 'EFD PIS/COFINS' THEN 'notas_servicos'
                   WHEN n.modelo = '57' THEN 'notas_transportes'
                   ELSE 'notas_mercadorias' END";
```
EFD PIS/COFINS contém **A100 (NFS-e, modelo 00, serviço)** e também **C100 (NF-e, modelo 55, mercadoria)** — porque PIS/COFINS incide em ambos. A expressão tratava qualquer linha de EFD PIS/COFINS como "serviço", incluindo as C100.

**Fix aplicado** (`app/Services/BiService.php:647`):
```php
$blocoExpr = "CASE WHEN n.modelo = '00' THEN 'notas_servicos'
                   WHEN n.modelo = '57' THEN 'notas_transportes'
                   ELSE 'notas_mercadorias' END";
```
Aproveitou para remover o `join('efd_importacoes as imp', ...)` que ficou morto.

**Impacto medido no `user 1` (14 EFDs jan–jul/2024):**

| Bloco | Antes | Depois | Δ |
|---|---|---|---|
| `notas_servicos` | 3.568 notas / R$ 7.172.104,01 | **989 / R$ 3.781.887,01** | −2.579 notas / −R$ 3.390.217,00 |
| `notas_mercadorias` | 2.102 / R$ 10.528.677,00 | **4.681 / R$ 13.918.894,00** | +2.579 / +R$ 3.390.217,00 |
| `notas_transportes` | 654 / R$ 123.532,28 | 654 / R$ 123.532,28 | — |

As 2.579 NF-e modelo 55 escrituradas em EFD PIS/COFINS foram redirecionadas do bucket errado para o correto, mantendo o total preservado (6.324 = 6.324).

**Cobertura:** novo teste Pest `volume_blocos classifies notes by modelo, not by tipo_efd da escrituracao` em `tests/Feature/Bi/BiEndpointsTest.php`. Cenário de 2 importações (1 PIS/COFINS com modelo 00 + modelo 55; 1 ICMS/IPI com modelo 55 + modelo 57) — espera 1/2/1 nos 3 buckets.

## Achados pendentes — documentados, não fixados

### Achado #2 — `getResumoGeral` soma cega de XML+EFD sem deduplicar 🟡 ✅ FECHADO 2026-05-16 (contagens) / ⏳ PARCIAL (valores monetários)

`app/Services/BiService.php` somava `xml_notas` + `efd_notas` em `total_notas`, `total_fornecedores`, `total_clientes` sem checar interseção. Quando a mesma nota está em ambos os acervos, contava 2×.

**Regra de dedup acordada** (documentada nas docstrings do código):
- **Notas:** mesma `chave_acesso` em XML e EFD → conta 1× (subtrai duplicatas).
- **Fornecedores:** mesmo CNPJ em `xml_notas.emit_documento` e em `participantes.documento` ligado a `efd_notas.tipo_operacao = 'entrada'` → conta 1×.
- **Clientes:** mesmo CNPJ em `xml_notas.dest_documento` e em `participantes.documento` ligado a `efd_notas.tipo_operacao = 'saida'` → conta 1×.
- **Notas sem chave** (NFS-e modelo 00, CT-e sem chave) → contam separadamente em cada origem (não há identificador para cruzar).

**Fix aplicado** (`app/Services/BiService.php:getResumoGeral`):
- 3 queries adicionais que **contam as duplicatas** e subtraem do total cego (não reescreveu o agregado existente).
- Razão da escolha: preserva o código atual de soma rápida e adiciona só a correção mínima. Performance: 3 contagens extras por request — aceitável porque `getResumoGeral` roda em request curto.

**Validação:**
- Cobertura: 2 testes Pest novos em `tests/Feature/Bi/BiEndpointsTest.php`:
  1. `resumo deduplica notas XML+EFD com mesma chave_acesso` — 2 XML + 2 EFD, 1 chave compartilhada → espera total = 3.
  2. `resumo deduplica fornecedores XML+EFD com mesmo CNPJ` — 2 XML fornecedores + 2 EFD fornecedores, 1 CNPJ compartilhado → espera total = 3.
- Massa real (`user 1`): XML = 0 → dedup sem efeito (esperado). Números preservados: `total_notas = 6324`, `fornecedores = 257`, `clientes = 117`. Fix vira ativo no momento que importar XML.

**Pendente (⏳):** **valores monetários** (`total_vendas`, `total_compras`, `total_tributos`) continuam em soma cega. Requer decisão de negócio: quando há overlap por `chave_acesso`, **qual lado vence** — XML ou EFD?
- Recomendação preliminar: **EFD vence** (é a escrituração oficial entregue ao Fisco, source of truth tributário; XML pode ter sido cancelado/alterado depois).
- Atacar quando: (a) houver decisão formal do produto, e (b) houver massa de teste com XML+EFD coexistindo, para validar o valor real.

### Achado #3 — `getResumoGeral` não conta devoluções EFD 🟡 ✅ FECHADO 2026-05-16

`total_devolucoes` lia só `xml_notas.finalidade = 4`. EFD não tem flag equivalente — a devolução se reconhece por CFOP. CFOPs canônicos CONFAZ (Ajuste SINIEF 07/2001 e alterações):

- `*201` — devolução de venda/compra (intra, inter, exterior: 1201/2201/3201/5201/6201/7201)
- `*202` — devolução de compra/venda (1202/2202/3202/5202/6202/7202)
- `*410` — devolução de venda/remessa em consignação
- `*411` — devolução de venda em consignação para industrialização
- `*553` — devolução de retorno em demonstração/comodato

**Fix aplicado** (`app/Services/BiService.php`):
- Nova constante de classe `BiService::CFOPS_DEVOLUCAO` com a lista canônica documentada (agrupada por finalidade com fonte CONFAZ no docblock).
- `getResumoGeral` agora soma `SUM(n.valor_total)` das notas EFD com `whereExists` em pelo menos 1 item cujo CFOP esteja na constante.
- Granularidade por **nota** (não por item) — alinha com a semântica do XML (`finalidade = 4` é flag de documento).

**Impacto medido no `user 1`:**

| KPI | Antes | Depois |
|---|---|---|
| `total_devolucoes` | R$ 0,00 (só XML, que está vazio) | **R$ 21.016,00** |

9 notas EFD distintas reconhecidas em 18 itens distribuídos entre CFOPs `1411` e `2202`.

**Cobertura:** novo teste Pest `resumo soma devolucoes EFD por CFOP canonico (CONFAZ) ao XML` em `tests/Feature/Bi/BiEndpointsTest.php`. Cenário: 2 notas EFD com CFOPs de devolução (5201 e 1411) + 1 nota com CFOP normal (5102) — espera somar só as 2 primeiras. Helper `criarItemEfd($nota, $cfop, $valor)` adicionado para futuros testes que precisem de item.

**Decisão isolada (#3a) — IPI no EFD:** virou achado #6 (gap de schema/extração) — `efd_notas_itens` nem tem coluna `valor_ipi`. Ver §6.

### Achado #4 — `getKpisEfd.notas_em_risco` 🟢 ✅ VALIDADO 2026-05-17

`app/Services/BiService.php:557` filtra `UPPER(p.situacao_cadastral) NOT IN ('02','ATIVA') AND p.situacao_cadastral IS NOT NULL`. Inicialmente no `user 1` retornava 0 porque os 349 participantes EFD nunca haviam sido consultados (`situacao_cadastral = null`).

**Validação com massa real (2026-05-17):** após 2 consultas Validação (lotes #62 e #63), 303/349 participantes (87%) tiveram `situacao_cadastral` populada — 299 `ATIVA` + 4 `BAIXADA` + 46 ainda nulos. O KPI saiu de 0 → **7 notas em risco**, distribuídas em 4 fornecedores BAIXADA:

| CNPJ | Razão | Notas | Valor |
|---|---|---|---|
| 01632885000104 | COMATRAL EQUIPAMENTOS AGRICOLAS LTDA | 3 | R$ 189,00 |
| 44441729000179 | SANTA TEREZINHA SERVICOS DE MANUTENCOES DE MAQUINAS AGRICOLAS LTDA | 2 | R$ 1.950,00 |
| 51617582000190 | FORTE ADESIVOS COMERCIO DE EMBALAGENS LTDA | 1 | R$ 4.281,00 |
| 51109199000121 | FORZA MANUTENCOES LTDA | 1 | R$ 980,00 |

`getFornecedoresIrregulares` retorna os mesmos 4 — coerente.

**Conclusão:** KPI **funciona corretamente** quando há `situacao_cadastral` populada. Sem necessidade de fix no service. Sugestão de UX (não atacar agora): exibir "0 de N consultados" no card quando ninguém foi consultado, para distinguir "sem risco" de "sem informação".

### Achado #5 — `getTributarioPorRegime` subquery sem filtro `user_id` 🟢 ⏸️ ADIADO 2026-05-16

`app/Services/BiService.php:1153` faz `(SELECT … FROM efd_notas_itens GROUP BY efd_nota_id)` sem `WHERE n.user_id`. Funciona porque o `JOIN` externo restringe, mas em tese força agregação de toda a `efd_notas_itens`.

**Medição com EXPLAIN ANALYZE no banco real (`user 1` = único user com EFDs hoje):**

| Versão | Tempo | Custo estimado | Buffers |
|---|---|---|---|
| Atual (subquery global) | 21,0 ms | 1.476,89 | 919 hits |
| Proposta (subquery filtrada por `user_id`) | **25,0 ms** | 1.956,04 | 1.209 hits |

A proposta é **mais lenta** porque adiciona um JOIN extra (`efd_notas_itens i2 JOIN efd_notas n2`) que só compensa quando há muitos users disputando a mesma tabela. Com 1 user, a heurística do Postgres já materializa a subquery uma vez e usa hash join no externo — eficiente.

**Decisão:** **adiar** até existir massa multi-user. Atacar agora é premature optimization. Quando o produto tiver múltiplos users com EFDs, refazer a medição: a expectativa é o ganho aparecer assim que `efd_notas_itens` global tiver 2-3× mais linhas que a fatia do user.

**Lição:** marcar achados de perf como "🟢 medir antes de fixar" em vez de "🟢 fix futuro óbvio".

### Achado #7 — `participantes_ativos` no `getKpisEfd` tem nome enganoso 🟡 NOVO 2026-05-17

`app/Services/BiService.php:554` define o KPI como:
```php
DB::raw('COUNT(DISTINCT participante_id) as participantes_ativos'),
```

**Problema:** retorna **todos os participantes que aparecem em notas**, não os com situação ATIVA. No `user 1` retorna 349, mas só 299 são ATIVA de fato (50 não-ativos: 4 BAIXADA + 46 nulos).

**Impacto:** qualquer card/relatório que se baseia em "participantes ativos" superestima a base ativa. Composto com o achado #4 (notas em risco), a UX dá uma falsa sensação de saúde — "349 ativos, 7 em risco" sugere 342 saudáveis, quando o real é 299 saudáveis + 4 BAIXADA visíveis + 46 desconhecidos.

**Decisão pendente:** duas opções (decisão de produto):
1. **Renomear** para `participantes_com_movimentacao` (preserva contagem total, alinha nome com semântica).
2. **Reescrever query** para `COUNT(DISTINCT participante_id) FILTER (WHERE p.situacao_cadastral IN ('02', 'ATIVA'))` — exige JOIN com `participantes` que hoje não tem; mais correto semanticamente, mas muda o número.

Recomendação: (1) é menos disruptivo (preserva todos consumers do KPI); a UI pode mostrar 2 cards complementares ("X com movimentação" + "Y ativos consultados / Z em risco").

**Atualização 2026-05-17:** a infraestrutura para a opção (2) já existe — o critério "situação regular" foi consolidado em `Participante` (`situacaoEhRegular`, scope `situacaoRegular`, ver `project_criterio_situacao_regular`). Se for renomear/recalcular o KPI, usar o ponto único. O fix em si segue pendente de decisão de produto.

### Achado #8 — `consulta_lotes.status = "finalizado"` ≠ canonical EFD 🟢 NOVO 2026-05-17

Inconsistência terminológica descoberta ao auditar massa de consultas: `consulta_lotes` usa `status = "finalizado"`, enquanto EFD usa `"concluido"` (e ainda `pendente`/`processando`/`erro`). Bugs ocultos prováveis: qualquer JOIN/filtro cross-feature que assuma o vocabulário EFD falha em consultas.

**Cobertura pelo agente paralelo:** o roadmap em [`../consulta-cnpj/fix-consulta-escopo-cliente-2026-05-17.md`](../../_arquivo/specs-concluidas/fix-consulta-escopo-cliente-2026-05-17.md) já pede alinhamento de status com EFD. Achado registrado aqui para fechar o ciclo, fix vem de lá.

### Achado #6 — Gap de schema: `efd_notas_itens` não tem coluna `valor_ipi` 🟡

**Descoberto em 2026-05-16 ao investigar #3.** A tabela `efd_notas_itens` armazena apenas `valor_icms`, `valor_pis`, `valor_cofins` — **IPI não está no schema** e portanto não está sendo extraído pelo n8n. O registro SPED C170 traz `VL_IPI`, `COD_CST_IPI`, `VL_BC_IPI` e `ALIQ_IPI`, todos perdidos hoje.

**Impacto:**
- BI subestima carga tributária (`getKpisEfd.carga_tributaria` e `getTributosPorTipoEfd`) — só soma ICMS+PIS+COFINS.
- Resumo Fiscal, alertas e relatórios de tributos não veem o IPI escriturado.
- Empresas com forte movimentação industrial (regimes de IPI) não conseguem auditar IPI via BI.

**Correção exige (não atacar agora):**
1. **Migration central** `2026_01_30_000002_create_notas_sped_table.php` — adicionar `valor_ipi decimal(15,4)`, `cst_ipi varchar(3)`, `aliquota_ipi decimal(5,2)`, `bc_ipi decimal(15,2)`. Aplicar via `ALTER TABLE` em prod (tabela já existe — ver [[feedback_editar_migration_aplicar_delta_prod]]).
2. **n8n — Code node Fiscal e Contribuições** — parse dos campos IPI do C170 e mapeamento pra novas colunas.
3. **BI Service** — somar IPI em `getResumoGeral.total_tributos`, `getTributosPorTipoEfd`, `getCargaTributaria`.
4. **Reimport** do acervo do `user 1` (segue padrão de fechamento da auditoria de extração).

**Decisão pendente:** atacar agora ou priorizar #2 (dedup XML+EFD) primeiro? Recomendação: depois de #2 e #5, porque é o de maior esforço (3 frentes: schema + n8n + BI + reimport).

## Plano de ataque ordenado

Ordenado por **consistência arquitetural** (não por urgência isolada). Critério: fix que torna o sistema mais coerente vem antes de feature que adiciona capacidade.

| Ordem | Achado | Por que essa posição |
|---|---|---|
| 1 (✅) | **#1** — `getVolumePorBlocoEfd` classifica por modelo | Quebrava a leitura mais visível do produto (3.568 vs 989 serviços). Sem isso nada do resto faz sentido. |
| 2 (✅) | **#3b** — Devoluções EFD via CFOP em `getResumoGeral` | Quick win com efeito mensurável (9 notas, R$ 21k). Mantém o KPI `total_devolucoes` honesto. Sem dívida de schema. |
| 3 (⏸️) | **#5** — Subquery `getTributarioPorRegime` sem `user_id` | **Adiado após medição EXPLAIN ANALYZE**: proposta é mais lenta (25ms vs 21ms) com 1 user. Reabrir só com massa multi-user. |
| 3 (✅ parcial) | **#2** — Dedup XML+EFD em `getResumoGeral` | Contagens (notas, fornecedores, clientes) deduplicadas. Valores monetários ainda em soma cega — esperando decisão de regra "XML vence ou EFD vence em overlap". |
| 5 | **#6** — Schema gap de IPI em `efd_notas_itens` | Maior esforço: migration + n8n + BI + reimport. Só atacar quando o resto estiver consistente, para não misturar frentes. |
| 6 | **#4** — UX `notas_em_risco` sempre 0 | Depende do usuário ter consultado CNPJs. Tratável depois que houver dados de `situacao_cadastral` no banco. |

## Confirmado OK — não reabrir

- Entradas + saídas EFD batem com o total (`2764 + 3560 = 6324`).
- Nenhuma NFS-e modelo 00 sem itens — exclusão `modelo != '57'` em `notas_sem_itens` está correta.
- `BiService` **não usa** `resumo_final`, `total_notas` (coluna), `notas_extraidas` nem `origem_arquivo` em nenhum método. Bugs BUG-1/2/3 da extração não passaram pelo BI.
- `getTributarioEfd`, `getTributarioMensalEfd`, `getAliquotaEfetivaEfd`, `getTributosPorTipoEfd` somam corretamente por `efd_notas_itens` joined com `efd_notas` filtrado por `user_id`.

## Log de progresso
- 2026-05-16 — auditoria concluída + fix crítico do `getVolumePorBlocoEfd` aplicado. Teste Pest novo coberindo o cenário canônico (EFD PIS/COFINS com C100+A100 mistos). Suíte BI tocada: 1 fail pré-existente (Bug 2 Task 2 — `bi.js` querystring); meu fix verde. Validação contra banco real do `user 1`: redistribui 2.579 notas (R$ 3,4M) de `notas_servicos` para `notas_mercadorias`, totais preservados.
- 2026-05-16 — fix #3b devoluções EFD em `getResumoGeral`. Nova constante `BiService::CFOPS_DEVOLUCAO` com lista canônica CONFAZ documentada por finalidade (Ajuste SINIEF 07/2001). Soma adicionada via `whereExists` em `efd_notas`. Teste Pest cobre cenário de 3 notas (2 com CFOP de devolução, 1 normal). Validação contra banco real do `user 1`: `total_devolucoes` passou de R$ 0,00 para R$ 21.016,00 (9 notas EFD reconhecidas). Achado #3a (IPI no EFD) virou achado #6 — `efd_notas_itens` não tem coluna `valor_ipi`; vira dívida de schema/n8n, não fix de BI.
- 2026-05-16 — #5 adiado após medição EXPLAIN ANALYZE: subquery filtrada por `user_id` na verdade fica **mais lenta** (25ms vs 21ms) com 1 user — o JOIN extra não compensa. Reabrir só com massa multi-user. Lição registrada no doc.
- 2026-05-16 — fix #2 (parcial) dedup XML+EFD em contagens. Regra documentada: notas dedupadas por `chave_acesso`, fornecedores/clientes por `documento` cruzando `xml_notas.emit/dest` com `participantes.documento` via `efd_notas.tipo_operacao`. 3 queries de "contar duplicatas" subtraem do total cego — preserva código atual de soma rápida. 2 testes Pest cobrem cenários. Massa real `user 1` (XML=0) inalterada — fix é defensivo. Valores monetários (vendas/compras/tributos) ficaram fora: requer decisão "XML vence ou EFD vence" antes de implementar.
- 2026-05-17 — #4 validado com massa real após 2 consultas Validação (303/349 participantes com `situacao_cadastral` populada, custo R$ 348). KPI `notas_em_risco` saiu de 0 → 7 (4 fornecedores BAIXADA, R$ 7.400 de exposure). `getFornecedoresIrregulares` consistente. Fix não precisou ser aplicado — comportamento já estava correto, faltava só dado. Sugestão de UX (não atacar): exibir "0 de N consultados" para distinguir "sem risco" de "sem informação".
- 2026-05-17 — descobertos durante a validação: #7 (`participantes_ativos` retorna participantes com movimentação, não os ATIVA — engana) e #8 (`consulta_lotes.status = "finalizado"` diverge do canonical EFD `concluido`). #7 documentado com 2 decisões de produto possíveis. #8 vai ser corrigido pelo agente paralelo do roadmap de escopo cliente — apenas registrado aqui para fechar o ciclo.
