---
status: concluido
atualizado: 2026-05-17
owner: app/Laravel
tags: [produtos, notas-fiscais, dashboard, auditoria-2026-05-17]
---

# Auditoria do Dashboard de Notas Fiscais — 2026-05-17

> **Status:** **em execução** — 3 achados: DN-1 e DN-2 fechados; DN-3 (IPI ausente, herda do #6 do BI) documentado, depende da resolução do #6.
> **Owner:** app/Laravel
> **Escopo:** revisão de `DashboardNotasFiscaisController` (6 abas) + `NotasFiscaisAlertService` + `DashboardDataService`, após a auditoria do BI Fiscal ([`../../bi/auditoria-pos-extracao-2026-05-16.md`](../../bi/auditoria-pos-extracao-2026-05-16.md)).
>
> **Diretriz** (memória `feedback_auditoria_estilo_documentado`): cada achado com causa, impacto medido em massa real e severidade; regras de negócio com fonte no comentário do código; TDD obrigatório.

## Contexto

`/app/notas/dashboard` — `DashboardNotasFiscaisController`. 6 abas (Visão Geral, CFOP, Participantes, Tributário, Alertas, Compliance) carregadas via JSON endpoint. Diferente do BI Fiscal, **o Dashboard de Notas lê exclusivamente `efd_notas`/`efd_notas_itens`** — não cruza com `xml_notas`. Logo, os achados #2 (dedup XML+EFD) do BI **não se replicam aqui**.

Massa de validação: `user 1`, 6.324 notas EFD, 349 participantes (303 com `situacao_cadastral` após 2 consultas Validação em 2026-05-17).

## Achado DN-1 — `detectarDuplicadas` gera falso positivo 🟡 ✅ FECHADO 2026-05-17

`app/Services/NotasFiscaisAlertService.php:64` (`detectarDuplicadas`) agrupa notas por `(numero, serie, participante_id, modelo)` — **ignorando `chave_acesso`**.

**Por que está errado:** `chave_acesso` é o identificador único do DF-e (NF-e/CT-e). Cada emitente tem sua própria numeração sequencial — é normal e esperado que dois emitentes diferentes emitam notas com o mesmo número. Duas notas com chaves de acesso distintas **nunca são duplicatas**.

O agrupamento também ignora `tipo_operacao`: uma entrada e uma saída com o mesmo número colidem.

**Caso real no `user 1`** (a única "duplicata" reportada pela aba Alertas):

| id | importação | operação | emissão | valor | CNPJ emitente (da chave) |
|---|---|---|---|---|---|
| 17341 | 52 | entrada | 2024-07-09 | R$ 10.000 | `09538958000105` (RZ Agrícola) |
| 18637 | 55 | saída | 2024-03-26 | R$ 446 | `97551165000193` (empresa própria) |

Ambas: modelo 55, número 26352, série 1, `participante_id = 474` (RZ Agrícola Caarapó — fornecedor numa, destinatário noutra). **Chaves de acesso totalmente diferentes** → são 2 documentos legítimos e distintos (uma compra + uma venda para o mesmo parceiro). O detector marcou como "Notas duplicadas — severidade alta".

**Impacto:** alerta falso de severidade **alta** assusta o usuário sem motivo. Mina a confiança em toda a aba de alertas.

**Fix aplicado** (`app/Services/NotasFiscaisAlertService.php`):
- Nova constante `DUP_KEY_SQL` — chave de deduplicação `COALESCE(chave_acesso, numero|serie|participante_id|modelo|tipo_operacao)`. `chave_acesso` quando existe; fallback por tupla (incluindo `tipo_operacao`, antes ausente) só para NFS-e sem chave.
- `detectarDuplicadas` passou a agrupar por `DUP_KEY_SQL` nas duas queries (grupos + total). Docblock cita o motivo (numeração própria por emitente).
- Mesmo princípio do `docKey` aplicado no n8n na auditoria de extração EFD.

**Validação:**
- Cobertura: novo teste `tests/Feature/Alertas/NotasFiscaisAlertDuplicadasTest.php` — 2 cenários: (1) 2 NF-e com chaves distintas + mesmo número NÃO são duplicata; (2) 2 NFS-e modelo 00 sem chave com a mesma tupla SÃO duplicata.
- Massa real `user 1`: alerta `notas_duplicadas` **eliminado** (era "1 grupo / alta", agora ausente). Resumo de alertas caiu de `{alta:4,media:1}` para `{alta:3,media:1}`.
- Regressão: suíte `tests/Feature/Alertas/` verde (15/15). Durante o fix, descobertos 2 testes pré-existentes quebrados em `AlertaCentralServiceTest` (setup usava `'cnpj'` em vez de `'documento'` — `Participante` só tem `documento` no fillable). Corrigido o setup (2 linhas, zero risco) para deixar a suíte verde — bit rot, sem relação com o fix do detector.

## Achado DN-2 — critério "ativo" inconsistente com o BI 🟢 ✅ FECHADO 2026-05-17

Dois pontos do Dashboard tratavam situação cadastral com `!= 'ATIVA'` **estrito**:
- `DashboardNotasFiscaisController::compliance` linha 493: `$irregular = $situacao && $situacao !== 'ATIVA';`
- `NotasFiscaisAlertService` linhas 424-426: `whereNotNull(...)->where('!=', '')->where('!=', 'ATIVA')`

O BI usava `UPPER(situacao_cadastral) NOT IN ('02', 'ATIVA')` — tratava o código RFB `02` e era case-insensitive. Os três pontos divergiam.

**Fix aplicado — ponto único de verdade no model `Participante`:**

Descoberta ao consolidar: o critério tem **3 estados**, não 2. Analisando todos os consumidores (`BiService.notas_em_risco`, `getTopParticipantesEfd.irregular`, `compliance`, `NotasFiscaisAlertService`), `null`/vazio é universalmente tratado como **desconhecido** — ausência de informação NUNCA conta como irregular (participante pode só não ter sido consultado).

Criado em `app/Models/Participante.php`:
- Constantes `SITUACAO_REGULAR` / `SITUACAO_IRREGULAR` / `SITUACAO_DESCONHECIDA` + `SITUACOES_REGULARES = ['ATIVA', '02']`.
- `classificarSituacao(?string): string` — normaliza (upper/trim) e classifica nos 3 estados.
- `situacaoEhRegular()` / `situacaoEhIrregular()` — helpers booleanos. `situacaoEhIrregular(null)` é `false` (desconhecida ≠ irregular).
- Scopes Eloquent `scopeSituacaoRegular` / `scopeSituacaoIrregular`.
- Accessor `$participante->situacao_regular`.

Migrados:
- `NotasFiscaisAlertService` → usa o scope `->situacaoIrregular()`.
- `DashboardNotasFiscaisController::compliance` → usa `Participante::situacaoEhIrregular()` e `situacaoEhRegular()`.
- `BiService` já produzia o resultado correto (SQL equivalente) — não foi reescrito (5 queries `whereRaw` com JOIN; risco sem ganho de comportamento). `Participante::SITUACOES_REGULARES` é o ponto de verdade documental; o SQL do BI espelha.

**Validação:**
- Cobertura: `tests/Unit/Models/ParticipanteSituacaoRegularTest.php` — 9 testes / 15 assertions cobrindo os 3 estados, case-insensitivity, trim e código `02`.
- Massa real `user 1`: compliance KPIs **inalterados** (349 / 303 consultados / 299 regulares / 4 irregulares / R$ 7.400) — esperado, pois não há `'02'` no banco hoje. Fix é defensivo + consistência.
- Regressão: `tests/Feature/Alertas/` + helper = 24/24 verde.

## Achado DN-3 — aba Tributário ignora IPI 🟡

`DashboardNotasFiscaisController::tributario` soma apenas `valor_icms + valor_pis + valor_cofins` dos itens. **Mesma raiz do achado #6 do BI**: `efd_notas_itens` não tem coluna `valor_ipi` (confirmado — coluna inexistente). IPI escriturado no C170 não é extraído nem exibido.

Não é fix isolado de Dashboard — depende da resolução do #6 (migration + n8n + reimport). Ver [`../../bi/auditoria-pos-extracao-2026-05-16.md`](../../bi/auditoria-pos-extracao-2026-05-16.md) §6. Registrado aqui para não duplicar esforço.

## Confirmado OK — não reabrir

- **Aba Visão Geral** classifica o breakdown por `modelo` do documento (não por `tipo_efd`) — **não tem o bug #1 do BI**. `participantes_unicos` tem nome honesto (≠ `participantes_ativos` do BI, achado #7).
- **Filtro `tipo_efd`** usa mapping correto para `origem_arquivo` (`EFD ICMS/IPI → fiscal`, `EFD PIS/COFINS → contribuicoes`) — `aplicarFiltros` e `NotasFiscaisAlertService` idem.
- **Aba Compliance** — KPIs corretos validados na massa real: total 349, consultados 303 (86,8%), regulares 299, irregulares 4, exposição R$ 7.400, não consultados 46. Coerente com `BiService::getFornecedoresIrregulares`.
- **Não cruza XML+EFD** — sem risco de dupla contagem.
- **"Notas com valor zerado" (4)** — legítimo: retornos de conserto / bonificação (CFOP 2915 etc.), já documentado como baixo risco na auditoria de extração EFD.

## Log de progresso
- 2026-05-17 — auditoria iniciada. 3 achados: DN-1 (falso positivo de duplicatas — em ataque), DN-2 (critério "ativo" inconsistente, defensivo), DN-3 (IPI ausente, herda do #6 do BI). Abas Visão Geral, CFOP, Compliance e filtros confirmados OK.
- 2026-05-17 — DN-1 fechado: `detectarDuplicadas` passou a deduplicar por `chave_acesso` (constante `DUP_KEY_SQL`), com fallback por tupla só para NFS-e sem chave. Teste Pest novo (`NotasFiscaisAlertDuplicadasTest`, 2 cenários). Falso positivo eliminado no `user 1` (alerta `notas_duplicadas` desapareceu). Bônus: 2 testes pré-existentes quebrados em `AlertaCentralServiceTest` (`cnpj` → `documento`) corrigidos. Suíte `tests/Feature/Alertas/` 15/15 verde.
- 2026-05-17 — DN-2 fechado: criado ponto único de verdade do critério "situação regular" no model `Participante` (constantes + `classificarSituacao` 3-estados + helpers + scopes + accessor). `NotasFiscaisAlertService` e `DashboardNotasFiscaisController::compliance` migrados. `BiService` já estava correto — referência documental. 9 testes unit novos. Compliance KPIs do `user 1` inalterados (fix defensivo). Suíte 24/24 verde.
