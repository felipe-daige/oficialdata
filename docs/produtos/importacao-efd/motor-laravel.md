---
status: concluido
atualizado: 2026-08-15
owner: OficialData
tags: [produtos, importacao-efd, motor-laravel]
---

# Motor de importação EFD em Laravel (migração n8n → Laravel)

> ---
>
> ## ⚠️ Leia antes: o cutover TERMINOU
>
> **Conferido no código em 2026-08-15.** Este documento foi escrito **durante** a migração e fala o
> tempo todo em "flag `EFD_MOTOR`", "default `n8n`", "o merge não muda produção" e "pendente
> operacional: virar a flag". **Nada disso vale mais:**
>
> | O doc diz | Realidade em 2026-08-15 |
> |---|---|
> | flag `EFD_MOTOR` / `EFD_MOTOR_FISCAL` / `EFD_MOTOR_CONTRIB` | **Não existem.** Sem chave `motor` em `config/efd.php`, sem entrada no `.env` |
> | cutover condicional em `upload()` (helper `motorLaravel`) | `EfdImportacaoController::upload()` faz `ProcessarEfdImportacaoJob::dispatch(...)` **incondicional** (linha ~527). Não há ramo webhook |
> | "n8n fiscal vira fallback" | **Não há fallback.** O n8n saiu inteiro do OficialData em 2026-07-23 |
> | bugs de saída/C190/dedup/timeout em aberto | Todos resolvidos — ver o Log em [`README.md`](README.md) |
>
> **O que segue valendo:** a arquitetura em camadas (L1–L5), os índices de campo por handler
> (`fields[N] ⟺ $p[N+2]`), o oráculo `EfdAuditoriaService::auditar()`/`integridade()`, o harness
> `efd:motor-shadow` e a proveniência dos 14 bugs do code review — é a melhor fonte sobre **por que
> o motor é assim**. Leia como registro de projeto, não como estado atual.
>
> **Pendência real que sobrou:** golden/oráculo de contrib contra um SPED **PIS/COFINS real**
> (só houve validação com fiscal).
>
> ---

> **Status:** 📐 spec aprovada 2026-07-21 · **F1–F5 CÓDIGO ENTREGUE 2026-07-21/22** (L1 tokenizer + L2 fiscal+contrib drivers/handlers + L3 engine/L4 job + cutover por-tipo atrás de flag + harness). **AMBOS os tipos (EFD ICMS/IPI + EFD PIS/COFINS) rodam no motor Laravel; 114 tests verdes.** **Fiscal já PROVADO em dado real:** o oráculo completo (`auditar()`=0 divergência ERRO + integridade) roda in-test contra 2 meses reais da UTIDA (jan 1433 C100 + fev 1603) — gate de aceite F4 fiscal fechado. **Falta pro Felipe:** (1) um SPED **PIS/COFINS real** pra golden/oráculo do contrib (só temos fiscal), (2) virar `EFD_MOTOR_FISCAL`/`EFD_MOTOR_CONTRIB=laravel` em prod + `--force-recreate worker`. Default é `n8n` — **o merge não muda produção**.
>
> **F1 entregue (não commitado):** `app/Services/Efd/Sped/{SpedParser,SpedRecord,ContextWalker,Contexto}.php` + testes `tests/Feature/Efd/{SpedParserGoldenTest,SpedParserTest,ContextWalkerTest}.php`. Golden roda contra o arquivo real (copiado p/ `tests/Fixtures/sped/`, **gitignorado** — dado fiscal real; teste pula se ausente) e prova: **1433 C100** (não 1), 2167 C190 + 1 C170 todos com pai C100 (chave 44), NFC-e modelo 65 COD_PART-vazio **preservada**.
>
> **F2 entregue (não commitado):** interfaces `app/Services/Efd/Handlers/{SpedRegistroHandler,HandlerAgregador,Campos}.php` + `Driver/{SpedDriver,FiscalDriver}.php` + 8 handlers (`Handler0150/0200/C100/C170/C190/D100/D190/ApuracaoE`) + `tests/Feature/Efd/FiscalHandlersTest.php`. **33 tests / 6666 assertions, Pint limpo.** Handler = mapper puro `(SpedRecord, ?Contexto) → array` (só colunas do registro; engine F3 põe user_id/cliente_id/importacao/origem_arquivo/FK). ApuracaoE = agregador (`HandlerAgregador`: `mapear` acumula + null, `finalizar` = 1 linha; porta `code-apuracao-icms.js` 1:1). **Achado: o set-node PIS/COFINS estava off-by-one no 0150 (`CNPJ=$p[4]=COD_PAIS`); o correto é `$p[5]` — confirmado no UTIDA real + `BackfillParticipantesFiscal:130`.** Nada dispara em prod.
>
> **F3 entregue (não commitado):** `app/Services/Efd/{PersistenciaEngine,ParticipanteResolver,FinalizarImportacaoService,ProgressoEmitter}.php` + `app/Jobs/ProcessarEfdImportacaoJob.php` + `tests/Feature/Efd/ProcessarEfdImportacaoJobTest.php` (e2e). **`upload()` agora persiste `arquivo_base64`** (§10.8 — liga o guardrail de integridade e o resolver pros DOIS motores; n8n ignora). `finalizarImportacaoEfd` (endpoint n8n) refatorado pra delegar ao `FinalizarImportacaoService` (miolo único). **e2e roda o Job inteiro contra o UTIDA real: 1433 notas (1432 NFC-e modelo 65 + 1 NF-e 55), 2167 consolidados, 1 item, 1 participante, 1 apuração; integridade `ok=true` esperadas=1433; idempotente (2× não duplica).** **Achado do e2e: `EfdResumoBuilder::contarNotas` contava mercadoria só como modelo `55` → as 1432 NFC-e sumiam do resumo (total_notas virava 1, mesma classe do bug UTIDA na camada de resumo). Corrigido: mercadoria = tudo que não é transporte (57/67)/serviço (00) — buckets exaustivos.** Contrato de progresso real usa `efd_notas_progress:{user}:{tab_id}:{bloco}` (a spec §10.7 dizia `importacao_id` — errado; o frontend casa por `tab_id`).
>
> **F4 entregue (não commitado):** `config/efd.php` + flags `motor`/`motor_fiscal` (env `EFD_MOTOR`/`EFD_MOTOR_FISCAL`, default `n8n`); cutover em `EfdImportacaoController::upload()` (helper `motorLaravel($tipo)` → só ICMS/IPI roteia, PIS/COFINS nunca até F5; motor Laravel dispara `ProcessarEfdImportacaoJob` e dispensa webhook); harness `php artisan efd:motor-shadow {arquivo} --user= [--cliente=] [--commit]` (roda o motor real + oráculo `integridade()`+`auditar()`, **dry-run reverte a transação** por default = zero risco em prod, `--commit` persiste; exit 0 = APROVADO só com integridade ok E 0 divergência ERRO); testes `tests/Feature/Efd/{CutoverMotorTest,EfdMotorShadowCommandTest}.php`. **96 tests verdes na superfície EFD.** Default `n8n` → merge não muda prod. **Operacional restante (Felipe):** `efd:motor-shadow` em UTIDA+HIDRATOP reais até 0 ERRO → setar `EFD_MOTOR_FISCAL=laravel` no `.env` → `docker compose up -d --force-recreate app scheduler worker` (worker precisa dos mounts de código). Depois: PIS/COFINS = **F5**.
>
> **⚠️ CODE REVIEW (2026-07-22, `/code-review max`):** 14 bugs confirmados, vários reproduzidos em dado real de produção (imports 48/49 perderam itens; C110 orfana toda NF-e B2B; json_encode Latin-1 mata import acentuado). Prod estava com `EFD_MOTOR=laravel` ligado → **revertido pra `n8n`** no ato. **P0 (10 blockers) + P1 (barra de progresso NFC-e, BiService '67', catálogo importacao_id) CORRIGIDOS + testados** (shadow no UTIDA ORIGINAL real = 1433 notas / 0 ERRO / APROVADO; classificador canônico `app/Support/Efd/ModeloDocumento.php` como fonte única de modelo→bloco). **P2 (OOM) CORRIGIDO:** `PersistenciaEngine` reescrito p/ streaming em 3 passadas — provado em SPED sintético 6,4MB/120k registros com pico 72,9MB (antes ~410MB/OOM); índice `efd_notas(importacao_id)` adicionado (migration + prod). Detalhe e cleanup residual na memory `project-motor-efd-laravel`. **P0+P1+P2 + oráculo de contrib fechados.** O `auditar()` agora cobre A100/A170/D100 (era fiscal-only) e o `efd:motor-shadow` valida os DOIS tipos honestamente (conta por importacao_id, valida `--cliente`). **Motor segue OFF (n8n) por escolha. Fiscal validado em UTIDA jan/fev real → pronto p/ `EFD_MOTOR_FISCAL=laravel` após +2-3 shadows de perfil diferente. Contrib: código + oráculo prontos → falta só rodar `efd:motor-shadow` num SPED PIS/COFINS REAL (nenhum testado ainda).**
>
> **Decisão-mãe:** extração EFD é a última coisa no n8n. Consultas e Clearance já são 100% Laravel (cutover 2026-06-07). EFD é parse de arquivo texto determinístico + INSERT — **zero chamada externa** — logo n8n é a ferramenta errada (não testável, não versionado, OOM, duplicação por-workflow). Migrar pra Laravel, **stack única** (sem serviço/linguagem nova: o custo poliglota contraria a meta de centralizar), na **fila `database` + container `worker` que já existem**. Análise completa: conversa 2026-07-21 + [[project-utida-nfce-drop-guardrail]].

---

## 1. Contexto e gatilho

O bug UTIDA (2026-07-21) — Merge C100↔0150 do n8n dropando NFC-e sem `COD_PART` — shipou **mudo em produção porque um node de GUI não tem teste unitário**. Esse é o custo real do n8n aqui, não teórico. A receita bruta do sistema divergiu da DRE e ninguém viu.

Extração EFD no n8n custa hoje:
- **Não testável** — a classe inteira de bug (merge que dropa, índice de campo errado no Set) só aparece em produção.
- **Não versionado** — config vive no node vivo; o repo tem doc que já divergiu (`set-nodes.md` documentava `metadados.vl_iss` que o node não gravava).
- **OOM** — obrigou quebrar em subworkflows por loop (README ICMS/IPI). PHP com streaming (`fgets`) não tem isso.
- **Duplicação** — ICMS/IPI e PIS/COFINS são ~80% iguais, mantidos 2×. Toda EFD nova = duplicar.

## 2. Princípio de design: **núcleo compartilhado + driver por tipo**

A migração é desenhada desde a primeira linha para **reaproveitar tudo entre ICMS/IPI e PIS/COFINS**. A única diferença entre os dois é **qual conjunto de registros** cada um trata e **em qual tabela** cada registro cai. Todo o resto é compartilhado.

```
┌─────────────────────────────────────────────────────────────────────┐
│ COMPARTILHADO (fiscal + contribuições + toda EFD futura)             │
│                                                                       │
│  L1 SpedParser          streaming tokenizer |REG|campo|… → SpedRecord │
│  L1 ContextWalker       pai→filho (C100→C170/C190, A100→A170, …)      │
│  L3 PersistenciaEngine  batch insert chunked, dedup ON CONFLICT       │
│  L4 ProcessarEfdJob     parse→handlers→persist→participante→          │
│                         integridade→resumo→finalize (esqueleto único) │
│  L5 Harness             shadow-diff + golden tests + auditar()        │
│     ParticipanteResolver  universal (arquivo_base64, [[…]] resolver)  │
│     IntegridadeGuard      EfdAuditoriaService::integridade (FEITO)    │
│     EfdResumoBuilder      resumo_final (EXISTE)                       │
│     ProgressoEmitter      cache SSE `efd_notas_progress:*` (contrato) │
└─────────────────────────────────────────────────────────────────────┘
             ▲                                   ▲
   ┌─────────┴──────────┐              ┌─────────┴──────────┐
   │ L2 FiscalDriver    │              │ L2 ContribDriver   │  ← task futura
   │ registros:         │              │ registros:         │
   │ 0150 0200 C100     │              │ 0150 0200 0110     │
   │ C170 C190 D100     │              │ A100 A170 C100     │
   │ D190 E100…E520     │              │ C170 F600 M*       │
   │ origem='fiscal'    │              │ origem='contrib.'  │
   └────────────────────┘              └────────────────────┘
```

**Contrato de reuso:** PIS/COFINS = **1 driver novo (L2) + registrar seus handlers**. Nenhuma linha das camadas L1/L3/L4/L5 muda. É o mesmo princípio "plugar fonte = 1 classe" que já funcionou na camada de consultas.

## 3. Camadas em detalhe

### L1 — `SpedParser` (tokenizer) + `ContextWalker` — 100% compartilhado
- `SpedParser`: recebe o texto bruto, **streaming** (não carrega tudo em array de uma vez). Para cada linha `|REG|c1|c2|…|` emite `SpedRecord{reg: string, campos: array}`. Register-agnostic. Trata: encoding, fim-de-linha `\r\n|\r|\n`, a **assinatura binária PKCS#7 depois do `|9999|`** (ignorar), linha vazia. Índice de campo canônico = o do SPED (campo 1 = REG). Pure, sem dependência de DB.
- `ContextWalker`: percorre os `SpedRecord` mantendo o **pai atual** (é o "Anotador" do n8n). Ao ver C100/D100/A100 seta o contexto; ao ver C170/C190/D190/A170 anexa `pai_chave`/`pai_*`. Emite eventos `(registro, contexto_pai)` pros handlers. Compartilhado — a árvore pai-filho é a mesma estrutura nos dois tipos.

### L2 — Register handlers (por tipo, mesma interface)
- Interface `SpedRegistroHandler`: `registros(): array` (quais REG trata) + `mapear(SpedRecord $rec, ?Contexto $pai): array` (→ linha da tabela).
- Os índices de campo **já estão especificados** em `docs/n8n/extracao-efd-icms-ipi/` (set-nodes.md, insert-*.sql, queries.md) e `docs/n8n/extracao-efd-pis-cofins/set-nodes.md`. Portar pra PHP **com teste por handler**.
- `FiscalDriver` registra: `Handler0150`, `Handler0200`, `HandlerC100`, `HandlerC170`, `HandlerC190`, `HandlerD100`, `HandlerD190`, `HandlerApuracaoE` (E100→E520, agrega — porta `code-apuracao-icms.js`).
- **Regra dura (lição UTIDA):** o handler C100 **nunca dropa** por falta de `COD_PART`. `participante_id` sai `null`; o `ParticipanteResolver` resolve depois. Nota a consumidor final (NFC-e) é legítima com participante null.

### L3 — `PersistenciaEngine` — compartilhado
- Batch insert chunked por bloco, transacional. **Schema NÃO muda** — reusa tabelas/models atuais: `participantes`, `efd_catalogo_itens`, `efd_notas`, `efd_notas_itens`, `efd_notas_consolidados`, `efd_apuracoes_icms` (fiscal) / `efd_apuracoes_contribuicoes`, `efd_retencoes_fonte` (contrib.).
- Dedup: reusa `ON CONFLICT` + trigger `efd_notas_ignore_duplicate` + índices únicos **com `origem_arquivo`** na identidade (auditoria 2026-06-01). Idempotente: reimportar não duplica.
- SQL/params já especificados nas `queries.md` — porta 1:1, com `NULLIF('_NULL_')`, `(NOW() AT TIME ZONE 'UTC')`.

### L4 — `ProcessarEfdImportacaoJob` — esqueleto único
Job na fila `database` (worker existente). Recebe `importacao_id` + conteúdo bruto (o `upload()` já tem `$conteudoArquivo` em memória — sem round-trip). Fluxo fixo, driver injetado por `tipo_efd`:
```
1. persistir arquivo_base64 (pro auditar/guardrail/resolver)
2. SpedParser + ContextWalker → stream de registros
3. driver.handlers → PersistenciaEngine (emite progresso por bloco no cache SSE)
4. ParticipanteResolver (universal, arquivo_base64) — preenche participante_id
5. IntegridadeGuard (EfdAuditoriaService::integridade) — SPED × banco
6. EfdResumoBuilder → resumo_final (+ integridade) → status concluido
```
Passos 4-6 **já existem/foram feitos** (resolver é o próximo commit; integridade e resumo prontos). O Job só os orquestra.

### L5 — Harness de validação (compartilhado, vive durante o cutover)
- **Golden tests**: arquivos reais recuperados em `docs/bug-importacao-21_07_25/UTIDA-*.txt` + massa HIDRATOP. Asserta contagem exata (UTIDA jan = **1433** C100, não 1).
- **Oráculo de aceite**: `EfdAuditoriaService::auditar()` — compara SPED bruto × banco e gera `efd_divergencias`. **Parser correto ⟺ `auditar()` reporta 0 divergências ERRO** no arquivo real. Já temos o oráculo; não é fé.
- **Shadow mode**: com a flag em `n8n`, rodar o motor Laravel em paralelo (sem persistir, ou em schema/prefixo de teste) e **diffar a saída dos dois motores** no mesmo arquivo. Igualou → vira a flag.

## 4. Cutover — flag `EFD_MOTOR`

`config('efd.motor')` (env `EFD_MOTOR`, default `n8n`), granular por tipo se preciso (`EFD_MOTOR_FISCAL`, `EFD_MOTOR_CONTRIB`). Ponto único: `EfdImportacaoController::upload()` linha ~505 — hoje `Http::post($webhookUrl, …)`. Vira:
```
if (motor_laravel($tipoEfd)) {
    ProcessarEfdImportacaoJob::dispatch($importacao->id, $conteudoArquivo, $clienteId, $tabId);
} else {
    Http::post($webhookUrl, …); // n8n, legado até o tipo estar verde
}
```
Todo o pré-voo (validação, detector de cabeçalho, dedup, quota, resolução de cliente, criação do `EfdImportacao`) **permanece** — é agnóstico de motor. **n8n segue de motor até ICMS/IPI estar verde em dado real.** Depois: PIS/COFINS. Depois: deletar workflows n8n + webhooks + `config/services.php` das duas URLs.

## 5. Contrato de progresso (SSE) — inalterado
Frontend (`public/js/…` + `renderEtapasStrip`) casa etapa pelo número. O motor Laravel escreve nos **mesmos** cache keys `efd_notas_progress:{user_id}:{importacao_id}:{bloco}` e emite as mesmas fases (`inicio|processando|concluido|skip`) que o n8n emitia — só que **em processo, sem HTTP**. `DataReceiverController::receiveConsultasProgresso`/`…efd/progresso` continua existindo pro n8n durante a transição. Zero mudança de frontend.

## 6. Plano de fases (ICMS/IPI)

- [ ] **F0 — Spec** (este doc) + `config/efd.php` `motor` flag + esqueleto de interfaces (`SpedRegistroHandler`, `SpedDriver`).
- [x] **F1 — `SpedParser` + `ContextWalker`** (L1, compartilhado) + **golden test** tokenizando UTIDA jan (prova: 1433 C100, árvore pai-filho C100→C170/C190). Risco zero em prod (nada dispara). ✅ **2026-07-21** — 4 classes + 3 testes (12 passed). Fixture real em `tests/Fixtures/sped/` (gitignorado); golden pula se ausente. `campo(N)` = `$p[N]` da §10.1 (present-vazio → `''`, ausente → `null`). ContextWalker cobre C100/D100; A100/A170 marcados p/ F5.
- [x] **F2 — FiscalDriver + handlers** (L2): 0150, 0200, C100, C170, C190, D100, D190, apuração E. **1 teste por handler** contra os índices de `set-nodes.md`. C100 nunca dropa sem COD_PART. ✅ **2026-07-22** — interfaces `SpedRegistroHandler`/`HandlerAgregador` + `SpedDriver`/`FiscalDriver` + 8 handlers + `Campos` (dec/dataIso/texto/inteiro) + 13 testes (33/6666 verdes). Handler devolve só colunas do registro; engine adiciona escopo/FK. ApuracaoE agrega bloco E (porta `code-apuracao-icms.js`). **0150 CNPJ=$p[5]** (set-node PIS/COFINS estava errado — não confiar nele p/ 0150 no F5).
- [x] **F3 — PersistenciaEngine + ProcessarEfdImportacaoJob** (L3/L4) escrevendo nas tabelas reais; integra ParticipanteResolver + integridade + resumo + finalize. Teste e2e do Job contra UTIDA (banco = arquivo). ✅ **2026-07-22** — engine (bucket por tabela, notas via trigger de dedup, mapa chave→id relido, filhos ligados via `pai->chave`, agregador E), `ParticipanteResolver` (COD_PART×0150 do `arquivo_base64`, universal), `FinalizarImportacaoService` (miolo extraído do endpoint n8n), `ProgressoEmitter` (cache SSE `efd_notas_progress:{user}:{tab_id}:{bloco}`), Job L4, `upload()` grava `arquivo_base64`. e2e: 1433 notas / 2167 consolidados / integridade ok / idempotente. **Bônus (e2e revelou): `EfdResumoBuilder` não bucketava NFC-e 65 → corrigido.** **70 tests verdes** na rede de regressão. Job NÃO disparado em prod (cutover é F4). **Ao commitar/deploy: reiniciar worker** (`docker compose up -d --force-recreate worker`).
- [x] **F4 — Cutover** (código): flag `EFD_MOTOR`/`EFD_MOTOR_FISCAL` em `config/efd.php`, cutover em `upload()` (helper `motorLaravel`), harness `efd:motor-shadow` (dry-run + oráculo), testes. ✅ **2026-07-22** — 96 tests verdes; default `n8n` (merge não muda prod). **Pendente operacional (Felipe):** rodar `efd:motor-shadow` em UTIDA+HIDRATOP reais até `auditar()`=0 ERRO, virar `EFD_MOTOR_FISCAL=laravel` no `.env`, `--force-recreate app scheduler worker`. n8n fiscal vira fallback; depois deletar workflow.
- [x] **F5 — PIS/COFINS**: `ContribDriver` + handlers (A100/A170/F600/M*/0110), reusando L1/L3/L4/L5. Cutover próprio (`EFD_MOTOR_CONTRIB`). ✅ **2026-07-22** — `HandlerA100`(NFS-e modelo '00', VL_ISS=$p[21]), `HandlerA170`(item serviço), `HandlerF600`(retenção), `HandlerApuracaoM`(bloco M+0110 agregado, M200/M600 $p[2..13]→pis_*/cofins_*), `ContribDriver`. **Reuso real:** `Handler0150`(só origem_tipo), `Handler0200`, `HandlerC100`, `HandlerC170` idênticos — índices batem 1:1. **L3 precisou GENERALIZAR (não "zero linha" como a spec previa):** NFS-e não tem chave → linkagem composta `modelo|numero|serie|cod_part`; e o índice único nfse inclui `participante_id` → engine resolve COD_PART→participante ANTES do insert (senão 2 emitentes de mesmo número colidem = perda tipo-UTIDA) e usa `insertOrIgnore` nas notas. ContextWalker ganhou A100/A170. **e2e sintético (17 asserts): 2 NFS-e + 1 NF-e + retenção + apuração PIS 7166,99/COFINS 33078,20; 2 NFS-e de mesmo número/emitentes distintos coexistem; idempotente.** ISS de NFS-e sai correto de nascença ([[project-iss-carga-tributaria-bi]]). Não persiste C190/D190/D100 (a EFD Contribuições não tem). Falta: golden com SPED PIS/COFINS real (Felipe).

## 7. Reuso entre fiscal e PIS/COFINS (o que NÃO se reescreve)
`SpedParser`, `SpedRecord`, `Campos`, `ProcessarEfdImportacaoJob`, `FinalizarImportacaoService`, `IntegridadeGuard` (`EfdAuditoriaService`), `EfdResumoBuilder`, `ProgressoEmitter`, `efd:motor-shadow`, flag de cutover — **zero mudança**. Handlers `Handler0150` (só `origem_tipo`), `Handler0200`, `HandlerC100`, `HandlerC170` — **reusados idênticos** (índices batem 1:1). Handler A100 captura **VL_ISS** correto de nascença (`$p[21]`; ver [[project-iss-carga-tributaria-bi]]).

> **Correção (F5 entregue): a previsão original "PIS/COFINS = só L2, zero linha do núcleo" estava ERRADA.** NFS-e (A100) não tem `chave_acesso`, então L1 e L3 **precisaram generalizar** (não reescrever): `ContextWalker`+`Contexto` ganharam A100/A170 e `codPart`; `PersistenciaEngine` ganhou linkagem composta (`chave` OU `modelo|numero|serie|cod_part`) e passou a resolver `participante_id` ANTES do insert (o índice único de NFS-e inclui `participante_id` — resolver depois colidiria 2 emitentes de mesmo número). São ~2 pontos de generalização no núcleo, feitos de forma agnóstica (o fiscal continua idêntico + ganhou participante_id inline). A lição: o núcleo compartilhado aguenta um tipo novo, mas "zero linha" só vale quando os dois tipos compartilham as MESMAS invariantes — chave sempre presente não era universal.

## 8. Decisões em aberto
- **Streaming vs batch de progresso**: emitir progresso por bloco (como n8n) ou por N registros? Provável: por bloco, espelhando o contrato atual.
- **Onde guarda o conteúdo pro Job**: passar `$conteudoArquivo` no payload do Job (simples, mas incha o job serializado em SPED grande) vs persistir `arquivo_base64` no `upload()` e o Job ler do banco. **Tender ao 2º** (o guardrail/resolver já dependem de `arquivo_base64`; centraliza a fonte).
- **Apuração E multi-UF / IPI indústria**: já deferidos no n8n (README ICMS/IPI); portar o mesmo escopo, manter os mesmos gatilhos.
- **Reconciliação automática**: rodar `auditar()` completo (gera divergências) no finalize, ou só o `integridade()` leve? Leve no caminho quente; `auditar()` sob demanda/scheduler.

## 10. IMPLEMENTAÇÃO — executável pela próxima sessão (auto-suficiente)

> Esta seção é o guia de build. Escopo: **EFD ICMS/IPI (fiscal)**. Não precisa de contexto de sessão anterior — só ler este doc + os arquivos-fonte apontados. **Ambiente/regras** em `CLAUDE.md`. Testes SEMPRE no container de teste: `docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest <dir>'`; Pint idem. **NUNCA criar migration** (schema já existe). **Reiniciar worker** após editar o Job (`docker compose up -d --force-recreate worker` — ver [[feedback-worker-e-container-recreate]]). Artisan como `-u www-data -e HOME=/tmp`.

### 10.1 Regra de ouro do parse (porta os Set-nodes n8n mecanicamente)
No SPED bruto, `explode('|', $linha)` dá: `$p[0]=''` (antes do 1º `|`), **`$p[1]=REG`**, `$p[2]=` primeiro campo. Os Set-nodes n8n usam `fields[N]` onde `fields[0]` = primeiro campo = `$p[2]`. **Portanto `fields[N]` do n8n ⟺ `$p[N+2]` no PHP.** Toda regra `X = fields[N]` de `set-nodes.md` porta pra `$rec->campo(N+2)`. Decimais SPED usam `,` → trocar por `.` antes de `::numeric`. Datas SPED = `DDMMAAAA` → ISO `AAAA-MM-DD`.

### 10.2 Árvore de arquivos a criar
```
app/Services/Efd/Sped/
  SpedParser.php            L1 tokenizer streaming  (compartilhado)
  SpedRecord.php            DTO {reg, campos[]}     + helper campo(int):?string
  ContextWalker.php         L1 pai→filho            (compartilhado)
  Contexto.php              DTO do pai atual (chave, numero, serie, modelo, tipo_operacao)
app/Services/Efd/Driver/
  SpedDriver.php            interface (registros(), handlers(), origemArquivo())
  FiscalDriver.php          L2 ICMS/IPI
app/Services/Efd/Handlers/
  SpedRegistroHandler.php   interface: registros():array; mapear(SpedRecord,?Contexto):?array; tabela():string
  Handler0150.php Handler0200.php HandlerC100.php HandlerC170.php
  HandlerC190.php HandlerD100.php HandlerD190.php HandlerApuracaoE.php
app/Services/Efd/
  PersistenciaEngine.php    L3 batch insert chunked + dedup ON CONFLICT
  ParticipanteResolver.php  universal: arquivo_base64 → chave→cod_part→doc→participante_id
app/Jobs/
  ProcessarEfdImportacaoJob.php   L4 esqueleto único
config/efd.php               + 'motor' => env('EFD_MOTOR','n8n')
tests/Feature/Efd/           golden + handler + e2e
tests/Fixtures/sped/         copiar docs/bug-importacao-21_07_25/UTIDA-jan2026-somente-dados.txt
```

### 10.3 L1 — contratos
- `SpedParser::stream(string $conteudo): iterable<SpedRecord>` — `preg_split` por `\r\n|\r|\n`; pula linha vazia e linha que não começa com `|`; **para no `|9999|`** (o resto é assinatura PKCS#7 binária — não parsear). `SpedRecord{reg:string, campos:array}` com `campo(int $i):?string` (trim; '' vira null? NÃO — manter '' pra distinguir de ausente; normalização é do handler).
- `ContextWalker`: consome o stream; ao ver `C100/D100` seta `Contexto` (chave=$p[9]/$p[10], numero, serie, modelo, tipo_operacao); ao ver filho (`C170/C190/D190`) emite `(SpedRecord, Contexto)`; registros de bloco 0/E emitem `(rec, null)`. É o "Anotador".

### 10.4 L2 — mapa por registro (tabela-alvo + fonte-da-verdade + gotcha)
Colunas exatas nos INSERTs de `docs/n8n/extracao-efd-icms-ipi/queries.md`; params (índices+jsonb) nos `insert-*-params.js`. Layout de campo bruto pelos que TÊM set-node em `set-nodes.md` (aplicar regra 10.1); os SEM set-node (C190/D100/D190) têm o layout embaixo.

| REG | Tabela | Fonte params | Layout bruto / gotcha |
|---|---|---|---|
| **0150** | `participantes` | queries.md §0150 (pis-cofins) | `$p[2]=COD_PART,[3]=NOME,[5]=CNPJ,[6]=CPF,[7]=IE,[8]=COD_MUN`. `ON CONFLICT(user_id,documento) DO NOTHING`. `documento`=CNPJ||CPF (só dígitos). |
| **0200** | `efd_catalogo_itens` | queries.md §0200 + `insert-0200-params.js` | `COD_ITEM` **literal**, nunca `parseInt` (zeros à esquerda). |
| **C100** | `efd_notas` | queries.md §C100 + `insert-c100-params.js` | `$p[2]=IND_OPER,[3]=IND_EMIT,[4]=COD_PART,[5]=COD_MOD,[6]=COD_SIT,[7]=SER,[8]=NUM_DOC,[9]=CHV_NFE,[10]=DT_DOC,[11]=DT_E_S,[12]=VL_DOC,[14]=VL_DESC`. **NUNCA dropa por COD_PART vazio** (=NFC-e consumidor final → participante null; bug UTIDA). `cancelada`= COD_SIT∈{02,03,04,05}. metadados grava `cod_sit`+`cod_part`. origem='fiscal'. `ON CONFLICT DO NOTHING` (dedup por trigger+índice único que INCLUI origem_arquivo). |
| **C170** | `efd_notas_itens` | `insert-c170-params.js` + set-nodes.md §C170 | ICMS tipado (cst/aliq/valor); PIS/COFINS tipado; resto (IPI/ST/bc) em `metadados` jsonb. Pai via `Contexto.chave`. |
| **C190** | `efd_notas_consolidados` | `insert-c190-params.js` | **sem set-node** → layout: `$p[2]=CST_ICMS,[3]=CFOP,[4]=ALIQ_ICMS,[5]=VL_OPR,[6]=VL_BC_ICMS,[7]=VL_ICMS,[8]=VL_BC_ICMS_ST,[9]=VL_ICMS_ST,[10]=VL_RED_BC,[11]=VL_IPI,[12]=COD_OBS`. UNIQUE(efd_nota_id,cst_icms,cfop,aliquota_icms). É o analítico de saída (pode não ter C170). |
| **D100** | `efd_notas` (modelo 57) | `insert-d100-params.js` | **sem set-node** → CT-e: `$p[2]=IND_OPER,[3]=IND_EMIT,[4]=COD_PART,[5]=COD_MOD,[6]=COD_SIT,[7]=SER,[8]=SUB,[9]=NUM_DOC,[10]=CHV_CTE,[11]=DT_DOC,[15]=VL_DOC`. cancelada=COD_SIT=='02'. **Confirmar índices de VL_DOC contra o arquivo real** (validar via golden). |
| **D190** | `efd_notas_consolidados` | `code-auditor-d190.js` p/ referência | **sem set-node** → analítico CT-e (sem ST): `$p[2]=CST_ICMS,[3]=CFOP,[4]=ALIQ_ICMS,[5]=VL_OPR,[6]=VL_BC_ICMS,[7]=VL_ICMS,[8]=VL_RED_BC,[9]=COD_OBS`. Vai na MESMA tabela do C190 (não em itens). |
| **E100→E520** | `efd_apuracoes_icms` | **porta `code-apuracao-icms.js` 1:1** | agrega o bloco inteiro em 1 linha/importacao (UNIQUE importacao_id). Multi-UF ST e IPI-indústria ficam deferidos como no n8n (em `dados_brutos` jsonb). |

Colunas exatas dos INSERTs (de queries.md) — copiar a ordem:
- `efd_notas_itens`: `efd_nota_id,user_id,numero_item,codigo_item,descricao,quantidade,unidade_medida,valor_unitario,valor_total,cfop,cst_icms,aliquota_icms,valor_icms,cst_pis,aliquota_pis,valor_pis,cst_cofins,aliquota_cofins,valor_cofins,metadados,created_at,updated_at`
- `efd_notas_consolidados`: `efd_nota_id,user_id,cst_icms,cfop,aliquota_icms,valor_operacao,valor_bc_icms,valor_icms,valor_bc_icms_st,valor_icms_st,valor_reducao_bc,valor_ipi,cod_obs,created_at,updated_at`
- `efd_apuracoes_icms`: lista completa em queries.md linhas 190-202.

### 10.5 L3 — `PersistenciaEngine`
- Insere por bloco, chunk ~1000, dentro de transação por importação. Usa `_NULL_`+`NULLIF` OU passa null direto (Laravel query builder aceita null — preferir null nativo a sentinela). `(NOW() AT TIME ZONE 'UTC')` → usar `now()` (app em UTC).
- Dedup: reusa o trigger/índice único de `efd_notas` (já inclui `origem_arquivo`). Insert idempotente. Reimportar não duplica.
- **Emite progresso** por bloco no cache (10.7).

### 10.6 L4 — `ProcessarEfdImportacaoJob` + cutover
Assinatura: `dispatch(int $importacaoId)`. Lê `arquivo_base64` do `EfdImportacao` (persistir no `upload()` — ver 10.8). Fluxo:
```
1. $conteudo = decode(arquivo_base64)
2. foreach SpedParser->stream via ContextWalker → agrupa linhas por handler
3. PersistenciaEngine->gravar(driver, registros)  (progresso por bloco)
4. app(ParticipanteResolver)->resolver($imp)       (universal)
5. app(EfdAuditoriaService)->integridade($imp)      (JÁ EXISTE — guardrail)
6. app(EfdResumoBuilder)->build($imp) + integridade → update status='concluido'
```
Passos 5-6 já implementados (`EfdAuditoriaService::integridade` feito; `finalizarImportacaoEfd` mostra o padrão — extrair o miolo pra um `FinalizarImportacaoService` compartilhado entre o Job e o endpoint n8n legado).

**Cutover** em `EfdImportacaoController::upload()` (~linha 505, hoje `Http::post($webhookUrl,…)`):
```php
$laravel = config('efd.motor') === 'laravel'
    || ($tipoEfd === 'EFD ICMS/IPI' && config('efd.motor_fiscal') === 'laravel');
if ($laravel) {
    ProcessarEfdImportacaoJob::dispatch($importacao->id);
    return response()->json(['success' => true, 'importacao_id' => $importacao->id, 'motor' => 'laravel']);
}
// senão: Http::post(...) n8n (legado)
```
Pré-voo (validação/detector/dedup/quota/cliente/create EfdImportacao) fica **intacto** — é agnóstico de motor.

### 10.7 Progresso SSE — mesmo contrato
Cache key `efd_notas_progress:{user_id}:{importacao_id}:{bloco}`, fases `inicio|processando|concluido|skip`. Escrever DIRETO no cache (sem HTTP). Frontend (`renderEtapasStrip`) não muda. Ver contrato em `CLAUDE.md` (seção Extração EFD).

### 10.8 Persistir `arquivo_base64` no upload
Hoje `upload()` NÃO grava `arquivo_base64` (só manda o arquivo pro n8n). O motor Laravel precisa dele (Job + resolver + integridade). No `EfdImportacao::create` do `upload()`, adicionar `'arquivo_base64' => json_encode($conteudoArquivo)` (o `EfdAuditoriaService::lerSpedBruto` faz `json_decode`). Vale pros dois motores — o n8n ignora.

### 10.9 Plano de teste (gate por fase)
- **Golden** (`tests/Fixtures/sped/UTIDA-jan2026-somente-dados.txt`): `SpedParser` conta **1433 C100** (não 1). ContextWalker: toda C170/C190 tem pai. Modelo 65 (NFC-e) com COD_PART vazio **presente**.
- **Handler tests**: 1 por handler, entrada = linha SPED sintética, saída = row esperada (índices certos). Cobrir C100 COD_PART vazio → participante null, nunca drop.
- **E2E do Job**: roda `ProcessarEfdImportacaoJob` contra o golden num `EfdImportacao` de teste → `efd_notas` count = C100+D100 do arquivo; `integridade().ok === true`.
- **Oráculo de aceite (F4)**: `app(EfdAuditoriaService)->auditar($imp)` → **0 divergências severidade ERRO**. Rodar contra UTIDA jan/fev + 2-3 HIDRATOP reais. Esse é o critério pra virar a flag.
- **Shadow (F4)**: com flag `n8n`, rodar o Job em `EfdImportacao` espelho e diffar `efd_notas`/itens/consolidados/apuração contra a saída n8n do mesmo arquivo.

### 10.10 Checklist de gotchas (não repetir os erros do n8n)
- [ ] C100/D100 **nunca dropa** por COD_PART/participante ausente.
- [ ] `cod_part` **STRING** — nunca `parseInt` (`019075128507` ≠ `19075128507`).
- [ ] `COD_ITEM` (0200/C170) literal, zeros à esquerda.
- [ ] dedup `efd_notas` inclui `origem_arquivo` (mesma NF-e vem em fiscal E contribuições).
- [ ] decimais `,`→`.`; datas `DDMMAAAA`→ISO.
- [ ] parar no `|9999|` (assinatura PKCS#7 binária depois).
- [ ] C190/D190 são analíticos → `efd_notas_consolidados`, NÃO `efd_notas_itens`.
- [ ] saída pode ter só C190 sem C170 (perfil B) — não iterar só C170.
- [ ] cancelada: C100 COD_SIT∈{02,03,04,05}, D100 =='02'.

### 10.11 Ordem de execução (fases 6.F1→F4)
1. **F1** SpedParser+SpedRecord+ContextWalker+Contexto + golden test. Pint+Pest verdes. Nada dispara em prod.
2. **F2** interfaces (SpedDriver/SpedRegistroHandler) + FiscalDriver + 8 handlers + teste por handler.
3. **F3** PersistenciaEngine + ParticipanteResolver (generalizar `BackfillParticipantesFiscal::parseArquivo` pra ler `arquivo_base64`) + `FinalizarImportacaoService` (extrair de `finalizarImportacaoEfd`) + Job + e2e. Persistir `arquivo_base64` no upload (10.8). Reiniciar worker.
4. **F4** `config/efd.php` flag + cutover no controller + harness shadow-diff + rodar oráculo `auditar()` em arquivos reais. Virar `EFD_MOTOR_FISCAL=laravel` em prod só com 0 ERRO. n8n fiscal vira fallback; depois deletar.
5. **F5 (task nova)** ContribDriver (A100/A170/F600/M*/0110) reusando L1/L3/L4/L5. Handler A100 já captura VL_ISS certo (`$p[21]`=campo 21; ver [[project-iss-carga-tributaria-bi]]).

### 10.12 Estado ao pegar a task
- Guardrail `EfdAuditoriaService::integridade()` + wire no finalize: **FEITO, testado** (`tests/Feature/EfdIntegridadeFinalizeTest.php`), **não commitado**.
- ISS no BI (`EfdAgregadorService`): **FEITO, testado, não commitado** — independente desta task.
- Fix interino n8n `docs/n8n/extracao-efd-icms-ipi/code-link-participante-c100.js`: deploy do Felipe pra UTIDA importar enquanto o motor Laravel não está pronto.
- Arquivos reais pra golden/oráculo: `docs/bug-importacao-21_07_25/UTIDA-*.txt` (gitignored — copiar pra `tests/Fixtures/sped/`).

## 9. Referências
- Bug/auditoria que disparou tudo: `docs/bug-importacao-21_07_25/` + [[project-utida-nfce-drop-guardrail]]
- Specs de campo (porta pra PHP): `docs/n8n/extracao-efd-icms-ipi/` (set-nodes, queries, insert-*, code-apuracao-icms) e `docs/n8n/extracao-efd-pis-cofins/`
- Finalização atual: `docs/importacao-efd/finalizacao-via-laravel.md`
- Pipeline/reestruturação histórica: `docs/importacao-efd/REESTRUTURACAO-PIPELINE-2026-05-17.md`
