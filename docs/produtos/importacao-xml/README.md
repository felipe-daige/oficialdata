---
status: congelado
atualizado: 2026-12-10
owner: —
tags: [produtos, importacao-xml]
---

# Importação de XML

> 🔴 **Área apagada em 10/12/2026** (reforma da navegação, entrega 3): rotas, telas, código e tabelas
> saíram da plataforma. Este documento ficou como registro histórico; não descreve nada que exista.
> Dump dos dados no servidor: `/root/backup-fiscal-20261210/fiscal.dump`.


> **Status:** NF-e no Laravel entregue — `/app/importacao/xml` usa a view operacional, o controller salva os XMLs no storage compartilhado e despacha `ProcessarXmlImportacaoJob`, que usa `NfeXmlParser` + `XmlNotaImporter` para persistir `xml_notas` e `xml_notas_itens`. A task de vínculo **Cliente × Participante da contraparte** está **fechada (2026-06-11)**: revisão Claude + TDD focado concluídos, suíte XML **60 verdes**, e o risco de sobrescrita do `cliente_id` resolvido (fill-only — commit `72c3810`).
> **✅ Lote multi-cliente — CONSTRUÍDO (2026-06-11), não mergeado/pushado** (branch `feat/xml-decidir-depois-auto-cliente`, 114 testes XML verdes). ZIP/avulso com NF-e de **clientes diferentes** resolve o dono por-nota; header "Vários (N)" derivado; atribuição por grupo no detalhe. O **modo forçado** (escolher 1 cliente) também trata lote misto: o cliente vira âncora, as demais notas resolvem no auto, header honra o escolhido (Vários só com >1 dono real) e notas de empresas não cadastradas viram alerta + card de grupos. Specs: [`../../_arquivo/superpowers/specs/2026-06-11-importacao-xml-lote-multi-cliente-design.md`](../../_arquivo/superpowers/specs/2026-06-11-importacao-xml-lote-multi-cliente-design.md) · [`../../_arquivo/superpowers/specs/2026-06-11-xml-modo-forcado-lote-misto-design.md`](../../_arquivo/superpowers/specs/2026-06-11-xml-modo-forcado-lote-misto-design.md). Falta: e2e manual + push. CT-e e NFS-e continuam adiados até sample/decisão de produto.
> **Owner:** —
> **Backlog:** `docs/backlog.md` → "Importação XML NF-e — revisão final/TDD"

> Diretório reservado a esta feature. Este README é o **panorama**. Detalhes históricos e decisões de arquitetura ficam em `.md` dedicados:
> - **[`modelagem.md`](modelagem.md)** — schema-alvo do acervo (cabeçalho refatorado + `xml_nfe_detalhes` + filhas), **Plano B** vigente (NF-e agora, CT-e/NFS-e adiados com checklist) e decisões em aberto.
> - **[`pipeline-n8n.md`](../../_arquivo/n8n/pipeline-n8n.md)** — referência histórica/Plano B; não é o caminho operacional da NF-e atual.

## Contexto

Módulo de importação de XML nasce com escopo operacional de **NF-e modelo 55**. O fluxo foi movido para o Laravel: não depende mais de `WEBHOOK_IMPORTACAO_XML_URL` nem de parser n8n para NF-e. O Laravel valida o upload, grava os arquivos em `storage/app/private/xml-imports/{importacao_id}`, despacha o job de processamento, publica progresso no cache SSE existente e persiste cabeçalho + itens tipados.

O corte atual da feature é a regra de ownership da nota: quando um lado da NF-e é resolvido como **Cliente**, o outro lado é sempre a **contraparte** e deve ser tratado como `Participante` associado a esse cliente. Essa regra cobre cliente selecionado no upload, cliente criado pelo lado emit/dest, empresa própria detectada automaticamente, fluxo "decidir depois" e auto-vínculo quando exatamente um lado dominante já é `Cliente`.

CT-e e NFS-e permanecem fora do MVP desta frente. Os checklists de desbloqueio continuam em [`modelagem.md`](modelagem.md).

## Estado atual — o que existe

### Rotas web (autenticadas, prefixo `/app/importacao/xml`)

| Verbo | Path | Método | Função |
|---|---|---|---|
| GET | `/` | `index` | View operacional `xml.blade.php` |
| GET | `/{id}` | `show` | Detalhes da importação + lista paginada de participantes |
| POST | `/{id}/definir-cliente` | `definirCliente` | Fluxo "decidir depois": define emitente ou destinatário como cliente e reclassifica o lote |
| POST | `/validar` | `validar` | Conta XMLs em ZIP; detecta tipo do XML solto |
| POST | `/importar` | `importar` | Cria `XmlImportacao`, grava XMLs no storage e despacha `ProcessarXmlImportacaoJob` |
| GET | `/progresso/stream` | `streamProgresso` | SSE consumindo `progresso:{user_id}:{tab_id}` |
| GET | `/importacao/{id}/participantes` | `getParticipantes` | Detalhes JSON dos participantes da importação |
| POST | `/importacao/{id}/salvar-cnpjs` | `salvarCnpjsNovos` | Persiste CNPJs revisados pelo usuário e religa FKs em `xml_notas` |

> `indexDev` permanece no controller como legado de desenvolvimento, mas a rota pública já usa `index()` com a view operacional.

### Progresso

O fluxo NF-e atual não usa webhook n8n. `ProcessarXmlImportacaoJob` grava o progresso diretamente no cache `progresso:{user_id}:{tab_id}`, lido pelo SSE em `/app/importacao/xml/progresso/stream`.

> **Endpoint legado removido (cutover n8n, commit 940f805).** O `POST /api/importacao/xml/progress` e o `DataReceiverController::receiveXmlImportacaoProgress` (+ `updateXmlImportacaoFromProgress`) **não existem mais** — foram removidos quando o n8n passou a fazer só extração EFD. Os contadores finais (`xmls_processados`, `participante_ids`, etc.) hoje são gravados pelo próprio `ProcessarXmlImportacaoJob` no `xml_importacoes` ao concluir. Ver memory `project_n8n_escopo_atual`.

### Modelo de dados

#### `xml_importacoes` (header da importação)

Migration: `2026_01_25_000001_create_importacoes_xml_table.php` (renomeada para `xml_importacoes` em `2026_02_04_000001_rename_tables_padronizacao.php`).

Colunas-chave:
- `user_id`, `cliente_id` — escopo
- `tipo_documento` — `NFE` / `NFSE` / `CTE`
- `modo_envio` — `zip` / `xml`
- `total_arquivos`, `total_xmls`, `tamanho_total_bytes`
- `xmls_processados`, `xmls_novos`, `xmls_duplicados_processados`, `xmls_com_erro`
- `participantes_novos`, `participantes_atualizados`, `participantes_ignorados`
- `valor_total` — soma das notas (`numeric(15,2)`)
- `status` — `pendente` → `processando` → `concluido` | `erro`
- `participante_ids` (jsonb array) — IDs canônicos preenchidos pelo job Laravel atual ou por callbacks legados; **fonte preferida** sobre `participantes.importacao_xml_id`
- `erros_detalhados` (jsonb), `erro_mensagem` (text)
- `iniciado_em`, `concluido_em`, `tempo_processamento_segundos`

Indexes: `(user_id, status)`, `created_at`.

#### `xml_notas` (cabeçalho da nota — bipartite NF-e/CT-e)

Detalhes em [`../clearance/`](../clearance/README.md). Convenção bipartite documentada em CLAUDE.md ("Convenção CT-e em `xml_notas`"):
- Para NF-e: `emit_*` = emitente, `dest_*` = destinatário
- Para CT-e: `emit_*` = transportadora, `dest_*` = destinatário do transporte; remetente/expedidor/recebedor/tomador ficam em `payload` jsonb
- Coluna de chave de acesso chama-se `nfe_id` (legado do rename `notas_fiscais → xml_notas`)
- Snapshot SEFAZ vive nas próprias colunas (`situacao_sefaz`, `verificado_sefaz_em`, `consulta_lote_id`)

Idempotência operacional: unique `(user_id, chave_acesso)`. A tabela `xml_chaves_processadas` (que existia para isso) foi **removida** em `2026_02_04_000002_drop_xml_chaves_processadas.php`.

#### `xml_notas_itens` (itens declarados, tipados)

Schema, model e service unificado entregues — ver [Conversão XML tipada](../catalogo-itens/conversao-xml-tipada.md). Na importação NF-e atual, `XmlNotaImporter` popula `xml_notas_itens` diretamente no job Laravel. ⚠️ **`xml:backfill-itens` não existe** (conferido no `artisan list` em 2026-08-15): não há ferramenta de replay, e as notas XML anteriores ao parser seguem sem itens tipados.

#### `participantes` (FK `importacao_xml_id` legado + canônico via `xml_importacoes.participante_ids`)

Existe **caminho duplo** para listar participantes da importação:
- **Preferido:** `XmlImportacao::participante_ids[]` (jsonb), preenchido pelo job Laravel atual ou por callbacks legados.
- **Fallback:** `Participante::where('importacao_xml_id', $id)`. Usado quando `participante_ids` está vazio. `extrairParticipanteIdsDasNotas()` consolida os IDs únicos de `xml_notas.emit_participante_id` ∪ `xml_notas.dest_participante_id` e backfilla `participante_ids` no registro.

### Resolução cliente × participante (Laravel, 2026-06-11)

Quando um lado da NF-e é resolvido como **cliente** (cliente selecionado no upload, cliente criado pelo lado, cliente existente detectado automaticamente, ou empresa própria), o outro lado é sempre tratado como **participante da contraparte**:

- O participante é buscado por `(user_id, documento)`; se já existir, é reutilizado.
- Se não existir, é criado a partir dos dados básicos do XML (`razao_social`, UF, município/IE quando disponíveis).
- O participante fica associado ao cliente resolvido via `participantes.cliente_id` (**fill-only**: só preenche se vazio, nunca sobrescreve) e ao lado correto da nota via `emit_participante_id` ou `dest_participante_id`.
- O lado dono/cliente nunca permanece como participante; em reclassificação posterior, participantes provisórios do lado dono são removidos quando ficam órfãos.
- A importação em modo **decidir depois** tenta auto-vincular no detalhe quando exatamente um lado dominante já é `Cliente`; casos com nenhum ou dois lados clientes mantêm o picker manual.

Essa regra não atualiza campos cadastrais de consulta (`situacao_cadastral`, `regime_tributario`, `ultima_consulta_em`), que continuam sob responsabilidade do n8n.

**Status de fechamento (2026-06-11): FECHADO.** Revisão Claude + TDD concluídos. O vínculo `participantes.cliente_id` é **fill-only** (`if ($clienteId && empty($participante->cliente_id))` no `XmlNotaImporter`; `if (empty($participante->cliente_id))` no `DefinirClienteXmlService`): se a mesma contraparte aparece em notas de clientes diferentes, o vínculo do **primeiro** é preservado (first-writer-wins). N-N real (contraparte ligada a vários clientes) seria pivot — fora de escopo. Commit `72c3810`, suíte XML **60 verdes**.

## Fluxos

### 1. Validar (`POST /app/importacao/xml/validar`)

Pré-checagem antes do upload real. Aceita um arquivo só (não array — diferente do `importar`). Decide entre `validarZip` e `validarXml` pelo nome.

**ZIP:**
1. Detecta Apple Finder Bookmark (Mac/Lixeira) → erro com hint
2. Tenta `ZipArchive::open` (PHP nativo)
3. Fallback: `unzip -t` + `unzip -l` via `Process::run` (suporta mais formatos que ZipArchive)
4. Fallback: magic bytes `PK\x03\x04` etc. → aceita com `total_xmls=-1` (a contagem final vem do processamento)
5. Conta `.xml` excluindo `__MACOSX/`

**XML:**
1. `DOMDocument::loadXML` com `libxml_use_internal_errors`
2. `detectarTipoDocumento` por root element + xpath:
   - `nfeproc|nfe|enviarnfe` ou tag `<infNFe>` → NFE
   - `cteproc|cte|enviarcte` ou tag `<infCte>` → CTE
   - root contém `nfse|infnfse` ou tags `<InfNfse>|<Nfse>` → NFSE

**Limites:** 50MB por arquivo individual em `validar`.

### 2. Importar (`POST /app/importacao/xml/importar`)

Aceita 1..100 arquivos no array `arquivos[]` (cada um com `nome`, `tipo`, `conteudo_base64`). **Limite total: 200MB.**

Fluxo:
1. Cria `XmlImportacao` com `status=pendente` e contadores zerados
2. Resolve a perspectiva do dono por uma das opções do formulário:
   - `cliente_id`: cliente já cadastrado, dono forçado pelo CNPJ do cliente.
   - `criar_cliente_lado=emit|dest`: o lado escolhido vira Cliente; a contraparte vira Participante.
   - `decidir_depois=true`: importa sem dono e reclassifica no detalhe.
3. Extrai XMLs avulsos ou arquivos `.xml` dentro do ZIP para `storage/app/private/xml-imports/{importacao_id}`.
4. Se houver exatamente 1 XML e a chave já existir no acervo, remove a importação recém-criada e retorna redirect para a nota existente.
5. Atualiza `status=processando` e despacha `ProcessarXmlImportacaoJob`.
6. O job parseia cada NF-e, grava/ignora por dedup, persiste `xml_notas` + `xml_notas_itens`, atualiza `participante_ids`, contadores e cache SSE.

`tab_id` é gerado pelo cliente (UUID v4) — chave de correlação para o canal SSE.

### 3. Progresso SSE (`GET /app/importacao/xml/progresso/stream?tab_id=...`)

- Cache key: `progresso:{user_id}:{tab_id}` (compartilhada com SPED)
- Polling: `Cache::get` a cada 1s, máximo 600 tentativas (10min)
- Hash MD5 do payload para suprimir duplicatas (envia apenas em mudança)
- Encerra ao receber `status=concluido|erro` (limpa cache via `Cache::forget`)
- Fim por timeout: emite `data: { status: timeout, progresso: 0, mensagem: ... }`
- Headers SSE: `text/event-stream`, `X-Accel-Buffering: no`

### 4. Participantes (`GET /app/importacao/xml/importacao/{id}/participantes`)

Resolve o caminho dual (`participante_ids` preferido, fallback para `importacao_xml_id`). Retorna detalhes JSON com flags `participantes_novos`/`participantes_atualizados`.

### 5. Salvar CNPJs novos (`POST /app/importacao/xml/importacao/{id}/salvar-cnpjs`)

Fluxo de revisão pós-importação. Frontend manda lista de CNPJs descobertos com decisão (`salvar_como: participante|cliente`) e enriquecimento (razão social, UF, etc.).

Por CNPJ:
1. Se `salvar_como=cliente`, `Cliente::firstOrCreate` por `(user_id, documento)` com `tipo_pessoa=PJ`
2. `Participante::updateOrCreate` por `(user_id, documento)` ligando `cliente_id`, `importacao_xml_id` e `origem_tipo`
3. Religa `xml_notas` cujo `emit_cnpj`/`dest_cnpj` casa com o CNPJ e tem `*_participante_id IS NULL`
4. Adiciona o `participante_id` ao array `xml_importacoes.participante_ids`

Tudo em transaction. Erros por CNPJ não abortam o batch.

### 6. UI da importação (view operacional `xml.blade.php`)

Tela completa (~2436 linhas), servida por `/app/importacao/xml`.

Capacidades:
- Drag-and-drop ou seleção manual de arquivos
- Validação prévia chamando `/validar` por arquivo
- Preview com lista, tipo detectado, total de XMLs
- Submit para `/importar`
- Painel de progresso lendo SSE
- Após concluído: oferece revisão de CNPJs novos e botão "salvar como participante/cliente"
- No detalhe, quando a importação veio em modo "decidir depois", mostra picker manual ou banner de "Cliente vinculado automaticamente" se exatamente um lado dominante já era `Cliente`.
- No detalhe, "Nova importação" fica numa barra responsiva abaixo do cabeçalho; quando o lote
  pode ser removido, "Excluir importação" aparece numa faixa permanente separada. Tipo e status
  permanecem no cabeçalho.

## Configuração

### `.env`

```env
INFOSIMPLES_API_TOKEN=...      # se enriquecimento estiver ativo
```

NF-e não usa webhook n8n. A fila usa `QUEUE_CONNECTION=database` e o worker precisa estar ativo para processar `ProcessarXmlImportacaoJob`.

### Smoke do `docker-entrypoint.sh`

Para smoke operacional, conferir worker/fila e acompanhar `/app/importacao/xml/progresso/stream?tab_id=...` durante uma importação real.

## Arquitetura atual — NF-e Laravel

Desenho canônico: [`../../_arquivo/superpowers/specs/2026-06-09-importacao-xml-nfe-laravel-design.md`](../../_arquivo/superpowers/specs/2026-06-09-importacao-xml-nfe-laravel-design.md) e plano de implementação em [`../../_arquivo/superpowers/plans/2026-06-09-importacao-xml-nfe-laravel.md`](../../_arquivo/superpowers/plans/2026-06-09-importacao-xml-nfe-laravel.md).

Resumo:

```text
POST /app/importacao/xml/importar
  -> XmlImportacaoController grava XMLs no storage
  -> ProcessarXmlImportacaoJob
  -> NfeXmlParser parseia NF-e
  -> XmlNotaImporter persiste xml_notas + xml_notas_itens
  -> Cache SSE progresso:{user_id}:{tab_id}
```

O desenho n8n em [`pipeline-n8n.md`](../../_arquivo/n8n/pipeline-n8n.md) fica como referência histórica/Plano B para integrações futuras, não como caminho operacional da NF-e atual.

## Fechamento atual — revisão Claude/TDD

Pendência única da task Cliente × Participante:

- [ ] revisão de código por Claude nos arquivos alterados;
- [ ] TDD final cobrindo os cenários de ownership e contraparte;
- [ ] suíte focada verde:
  - `docker exec oficialdata-app-1 ./vendor/bin/pest tests/Feature/XmlNotaImporterTest.php tests/Feature/DefinirClienteXmlTest.php`
  - `docker exec oficialdata-app-1 ./vendor/bin/pest tests/Feature/ProcessarXmlImportacaoJobTest.php`

Cenários mínimos da revisão:

- cliente selecionado no upload como emitente/destinatário;
- documento do cliente selecionado ausente na NF-e;
- criar cliente pelo lado emit/dest;
- empresa própria detectada automaticamente;
- ambos os lados clientes, com empresa própria vencendo quando aplicável;
- ambos os lados clientes comuns mantendo comportamento explícito em teste;
- "decidir depois" manual e auto-vinculado;
- idempotência ao reabrir detalhe e ao rodar `execute()` mais de uma vez;
- dedup por chave e por participante existente;
- `XmlImportacao.participante_ids` contendo só contrapartes depois da reclassificação;
- preservação de campos cadastrais de consulta do `Participante` (`situacao_cadastral`, `regime_tributario`, `ultima_consulta_em`).

## Pendências fora desta task

- CT-e e NFS-e continuam adiados até sample real e decisão de produto.
- Throttle de upload por usuário continua desejável; hoje há limite de tamanho/quantidade.
- Reprocessar importação antiga sem re-upload continua fora do escopo.
- Importação por download direto da SEFAZ continua fora do escopo e atrás das decisões de clearance/busca avulsa.

## Testes

### Cobertura existente

- `tests/Unit/NfeXmlParserTest.php` — parser NF-e.
- `tests/Feature/XmlNotaImporterTest.php` — persistência, dedup, classificação e vínculo.
- `tests/Feature/ProcessarXmlImportacaoJobTest.php` — job, progresso e contadores.
- `tests/Feature/XmlImportarControllerTest.php` / `XmlImportarDedupRedirectTest.php` — controller e redirect de duplicado.
- `tests/Feature/DefinirClienteXmlTest.php` — decidir depois e auto-vínculo.
- `tests/Feature/BackfillXmlItensCommandTest.php` — replay/backfill de itens.
- `tests/Feature/XmlNotaItemModelTest.php` — schema/model de `xml_notas_itens`.

Último resultado informado da task Cliente × Participante: **25 testes, 78 assertions** em `XmlNotaImporterTest.php` + `DefinirClienteXmlTest.php`.

### Validação manual pós-review

- Upload avulso de NF-e como `modo_envio=xml`.
- ZIP de NF-e com mistura de novas e duplicadas.
- Importação com cliente selecionado, criar cliente pelo lado e decidir depois.
- Reabrir `/app/importacao/xml/{id}` após auto-vínculo e confirmar que não duplica participantes.
- Conferir `xml_notas`, `xml_notas_itens`, `participantes.cliente_id`, `XmlImportacao.cliente_id` e `XmlImportacao.participante_ids`.

## Decisões já tomadas

- **NF-e roda no Laravel.** O controller grava XMLs no storage e despacha `ProcessarXmlImportacaoJob`; não há envio para n8n no fluxo atual.
- **`xml_chaves_processadas` removida** (2026-02-04). Idempotência delegada ao unique `(user_id, chave_acesso)` em `xml_notas`.
- **Snapshot SEFAZ não vive em `nfe_consultas`/`cte_consultas`** (2026-04-27, removidas). Vive nas próprias colunas de `xml_notas`. Importação não preenche essas colunas — quem preenche é o clearance.
- **Caminho dual para participantes da importação** (jsonb `participante_ids` + FK legado em `participantes`). Backfill automático no fallback. Não simplificar removendo a FK enquanto houver importações antigas sem `participante_ids`.
- **`index()` usa a view real.** `indexDev` permanece como legado, mas não é o caminho operacional.
- **Cliente × Participante:** lado resolvido como cliente não fica como participante; contraparte é `Participante` reutilizado/criado e associado em `participantes.cliente_id`.
- **GET auto-vincula em caso não ambíguo.** Em "decidir depois", a tela de detalhe chama `autoDefinirSeClienteExistente()` quando exatamente um lado dominante já é `Cliente`; nenhum ou dois lados clientes mantêm picker.
- **Validação de ZIP em 3 níveis** (ZipArchive → unzip CLI → magic bytes). Decisão pra cobrir Apple Archive Utility no Mac (frequente nos testes com clientes contábeis).

## Decisões em aberto

- **Risco de sobrescrever `participantes.cliente_id`.** A implementação atual associa contraparte existente ao cliente resolvido; a revisão Claude deve confirmar se há alguma borda comercial em participante compartilhado entre clientes.
- **Limites do `/importar`.** Manter 200MB / 100 arquivos como duro, ou tornar configurável por plano comercial?
- **CT-e/NFS-e.** Aguardam sample real e decisão de produto.

## Log de progresso

- 2026-08-31 — Ações do detalhe reorganizadas no componente compartilhado
  `<x-proximos-passos>`, com alvos de toque canônicos e exclusão separada.
- 2026-05-04 — doc criado a partir de inventário do estado real daquela data (controller, callback API, view, schema, gaps). Naquele momento a `index` ainda estava mascarada por placeholder e `indexDev` renderizava a UI operacional.
- 2026-06-09 — NF-e religada para Laravel: `NfeXmlParser`, `XmlNotaImporter`, `ProcessarXmlImportacaoJob`, controller e view operacional. n8n deixa de ser caminho da importação NF-e.
- 2026-06-11 — Regra Cliente × Participante implementada: cliente selecionado/criado/detectado como dono, contraparte como participante associado, `decidir depois` manual e auto-vínculo no detalhe. Pendente revisão Claude + TDD final focado.
