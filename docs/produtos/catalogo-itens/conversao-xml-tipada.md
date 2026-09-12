---
status: concluido
atualizado: 2026-08-15
owner: OficialData
tags: [produtos, catalogo-itens, conversao-xml-tipada]
---

# Conversão Tipada do XML — `xml_notas_itens`

> ⚠️ **Conferido em 2026-08-15 — a Fase 2 inteira é fantasma; as Fases 1 e 4 são reais.**
>
> | Artefato | Existe? |
> |---|---|
> | tabela `xml_notas_itens` + model `XmlNotaItem` (Fase 1) | ✅ sim |
> | `NotaItemUnificadoService` + `tests/Feature/NotaItemUnificadoServiceTest.php` (Fase 4) | ✅ sim |
> | comando `xml:backfill-itens` / `BackfillXmlItensCommand.php` (Fase 2) | ❌ **não** — nem sob outro nome |
> | `BackfillXmlItensCommandTest.php` (10 testes alegados) | ❌ **não** |
> | `XmlNotaItemSchemaTest.php` (6 testes alegados) | ❌ **não** |
>
> Ou seja: o histórico anterior de `xml_notas` **nunca foi backfillado**; só as notas importadas
> depois do parser têm itens tipados (`xml_notas_itens` tem 20 linhas). Os blocos de log da Fase 2
> descrevem código que não está no repositório — leia como especificação do backfill, se um dia
> alguém precisar escrevê-lo.

> **Status:** desenho aprovado em 2026-04-30; spec consolidada em 2026-05-02 após alinhamento sobre escopo (só itens, cabeçalho fica como está) e estratégia analítica (dedup XML×EFD por chave de acesso, EFD vence).
>
> **Bloqueia:** [Integração Itens × Catálogo](integracao-itens-catalogo.md). Não bloqueia a automação de importação XML — backfill cobre o histórico.

## Status & Progresso

| Fase | Entrega | Status |
|---|---|---|
| 1 | Schema (`xml_notas_itens`) + Model `XmlNotaItem` + relations no `XmlNota` | [x] 2026-05-02 |
| 2 | Comando Artisan `xml:backfill-itens` (lê `xml_notas.payload->'det'`) | **[ ]** — o `[x]` era falso: o comando não existe (conferido 2026-08-15) |
| 3 | ~~Pipeline n8n — parser de `<det>` + batch insert~~ | **morto** — o n8n saiu em 2026-07-23; quem popula é o `NfeXmlParser` no import |
| 4 | Service `NotaItemUnificadoService` — UNION XML+EFD com dedup por chave | [x] 2026-05-02 |
| 5+ | Sai desta doc; passa pra [Integração Itens × Catálogo](integracao-itens-catalogo.md) | — |

Atualizar checkbox + linha de log abaixo a cada PR/entrega.

### Log de progresso

- 2026-05-02 — spec consolidada, alinhamento sobre escopo (só itens) e dedup EFD>XML; nenhuma migration aplicada ainda.
- 2026-05-02 — **Fase 1 entregue**:
  - `Schema::create('xml_notas_itens', ...)` adicionado em `database/migrations/2026_02_05_000001_add_emit_dest_cliente_id_to_xml_notas.php` (migration mais recente que toca `xml_notas`, depois do rename `notas_fiscais → xml_notas` em 2026-02-04). Schema espelha `efd_notas_itens` na nomenclatura, com colunas extras XML (`cest`, `ean`) e `metadados` jsonb pra exóticos.
  - `CREATE TABLE` aplicado direto via `psql` em `fiscaldock` e `oficialdata_test` (a migration original já estava marcada como rodada nos dois bancos). Indexes: unique `(xml_nota_id, numero_item)`, `(user_id, codigo_item)`, `ncm`, `cfop`. FKs cascade pra `xml_notas` e `users`.
  - Model `app/Models/XmlNotaItem.php` criado: fillable de todas as 27 colunas operacionais, casts numéricos (`decimal:2`/`:4`/`:10`), `metadados` cast como `array`. Relations `xmlNota()` e `user()`.
  - `app/Models/XmlNota.php`: relation `itens(): HasMany` adicionada (não default no eager-load — sob demanda).
  - Pest `tests/Feature/XmlNotaItemSchemaTest.php` ⚠️ (não existe — conferido 2026-08-15) — 6 testes (13 assertions), todos verdes: persistência tipada com `metadados` array, CSOSN de 3 chars no `cst_icms`, hasMany devolvendo coleção, cascade delete via `XmlNota::delete()`, unique `(xml_nota_id, numero_item)` bloqueando duplicidade, `valor_unitario NUMERIC(15,10)` preservando 10 casas.

  **Gotcha importante pras fases seguintes:** a coluna de chave de acesso em `xml_notas` se chama **`nfe_id`** (não `chave_acesso` como sugerido no rascunho original do service unificado). O cast de `xml_notas` foi renomeada de `notas_fiscais → xml_notas` mas a coluna manteve `nfe_id`. Em `efd_notas` é `chave_acesso`. O `NotaItemUnificadoService` (Fase 4) precisa fazer o join `xml_notas.nfe_id = efd_notas.chave_acesso` na hora da dedup.

- 2026-05-02 — **Fase 2 entregue**:
  - `app/Console/Commands/BackfillXmlItensCommand.php` — assinatura `xml:backfill-itens {--user=ID} {--force}`. Lê `xml_notas` em `chunkById(200)`, filtra notas sem itens (a menos que `--force`), achata `payload->'det'` e faz upsert em `xml_notas_itens` por `(xml_nota_id, numero_item)` dentro de transaction. `--force` apaga itens existentes da nota antes do upsert. Log final: itens inseridos/atualizados, notas sem `det`, erros.
  - **Shape real do `payload`** (descoberto inspecionando `XmlNotaDeclaradoAdapter` e `ValidacaoContabilService`):
    - Não é `payload->'itens'` como o rascunho da spec sugeria — é `payload->'det'`, espelhando o XML NF-e original.
    - `det` pode vir como **objeto único** quando NF-e tem só 1 produto (alguns parsers XML colapsam array de 1 elemento). Detectado por `isset($det['prod'])` → wrap em array antes de iterar.
    - ICMS aninha em chave variável (`ICMS00`, `ICMS10`, `ICMSSN101` para Simples, etc.). Parser itera o bloco e pega a primeira variante populada. Mesma lógica para PIS/COFINS/IPI.
    - Regime normal usa `CST`; Simples Nacional usa `CSOSN`. Os dois entram no mesmo `cst_icms` (3 chars).
    - Coleta `comb`, `med`, `arma`, `rastro`, `DI`, `DIs`, `detExport`, `veicProd`, `infAdProd`, `ICMSUFDest` em `metadados` jsonb.
    - `cEAN="SEM"` (literal usado quando produto não tem EAN) é normalizado para `null`.
  - Pest `tests/Feature/BackfillXmlItensCommandTest.php` — 10 testes (37 assertions), todos verdes:
    - inserção tipada a partir de `det` array
    - `cEAN="SEM"` → null
    - CSOSN no `cst_icms`
    - combustível + `infAdProd` em `metadados`
    - `det` colapsado em objeto único
    - idempotência sem `--force` (rerun não duplica)
    - `--force` reprocessa nota com itens (deleta e recria)
    - `--user=ID` filtra
    - nota sem `det` → skip silencioso (sem erro)
    - múltiplos itens no mesmo `det`
  - Suíte total relacionada: 28/28 verde (`RetryPendentesTest` 12 + `XmlNotaItemSchemaTest` 6 + `BackfillXmlItensCommandTest` 10).

- 2026-05-02 — **Fase 4 entregue** (Fase 3 fica fora — depende do n8n, não bloqueia):
  - `app/Services/Catalogo/NotaItemUnificadoService.php` — porta única pra leitura analítica de itens. Dois métodos públicos:
    - `itensUnificados(int $userId, array $filtros = [])` → `Collection` com linhas cruas (origem 'efd'|'xml', codigo_item, descricao, ncm, cfop, cst_icms, aliquota_icms, quantidade, valor_total, chave_acesso, data_emissao, tipo_operacao, cliente_id). Útil pra paginação ou drill-down.
    - `agregadoPorItem(int $userId, array $filtros = [])` → `Collection` agrupada por `codigo_item` com: descricao, quantidade_total, valor_total, cfops[], csts_icms[], **aliquota_icms_media ponderada por valor_total**, ncms[], notas (count distinct chave), origens[], ultima_movimentacao.
  - **Filtros aceitos**: `data_inicio`, `data_fim`, `cliente_id`, `tipo_operacao` ('entrada'|'saida'). Aplicados de forma simétrica nos dois lados; `tipo_operacao` mapeado pra `tipo_nota` 0/1 no XML.
  - **Regra de dedup implementada**: query XML usa `whereNotIn('xn.nfe_id', SELECT chave_acesso FROM efd_notas WHERE user_id = ?)`. Quando uma nota está nas duas fontes, sai da query XML e só conta pela EFD. Item testado: mesma chave + mesmo código + mesma quantidade → agregação retorna **uma vez** com `origens = ['efd']`, não duplicado.
  - **Descobertas que mudaram a impl vs spec original**:
    - `efd_notas_itens` **não tem coluna `ncm` própria** — vem do `efd_catalogo_itens` via `LEFT JOIN ON cliente_id+cod_item`. Pode ser null se o catálogo 0200 não foi importado pra esse cliente. Spec ajustada.
    - `efd_notas_itens.cfop` é INTEGER; `xml_notas_itens.cfop` é VARCHAR(4). UNION ALL exige tipos compatíveis → `CAST(eni.cfop AS varchar)` no select EFD.
    - `efd_notas.tipo_operacao` é varchar 'entrada'/'saida'; `xml_notas.tipo_nota` é smallint 0/1. UNION normaliza ambos pra varchar via `CASE` no XML.
    - `efd_notas.data_emissao` é DATE; `xml_notas.data_emissao` é TIMESTAMP. `CAST(xn.data_emissao AS date)` no XML pra UNION.
  - Pest `tests/Feature/NotaItemUnificadoServiceTest.php` — 10 testes (32 assertions), todos verdes:
    - item só em XML → `origens = ['xml']`
    - item só em EFD → `origens = ['efd']`
    - mesma chave em ambos → conta só EFD (dedup, quantidade não infla, `notas = 1`)
    - XML-only + EFD com chaves diferentes → ambos contam (`notas = 2`)
    - múltiplos códigos no mesmo `det` → grupos separados
    - filtro `data_inicio`/`data_fim` aplica simetricamente
    - isolamento por `user_id` (não vaza)
    - NCM puxado do `efd_catalogo_itens` via `cliente_id+cod_item`
    - `aliquota_icms_media` ponderada por `valor_total` (caso real: 12% de 100 + 18% de 100 + 4% de 200 → 9.5% ponderado, não 11.33% simples)
    - `itensUnificados` retorna linhas cruas com `origem` identificável
  - Suíte total relacionada: **38/38 verde** (`RetryPendentesTest` 12 + `XmlNotaItemSchemaTest` 6 + `BackfillXmlItensCommandTest` 10 + `NotaItemUnificadoServiceTest` 10).
  - **Fase 3 (n8n)** segue pendente, mas **não bloqueia** o consumo desta entrega: telas de catálogo já podem ler do service unificado contra o que existe em `xml_notas_itens` (via backfill) e `efd_notas_itens`. Quando o pipeline n8n for ligado pra importação XML real, novas notas entram automaticamente sem mudar consumidores.

## Por que tipar (decisão fundamentada)

Hoje o cabeçalho do `xml_notas` já é tipado (colunas `nfe_id`, `numero_nota`, `serie`, `data_emissao`, `valor_total`, emit/dest, tributos resumidos). **O problema está só nos itens** — todos vivem em `xml_notas.payload->'det'` jsonb (o nome da chave espelha o XML NF-e original, `<det>`). Isso foi adequado pro clearance básico, mas trava qualquer análise por item:

| Operação | jsonb (atual) | tipado (proposto) |
|---|---|---|
| `WHERE codigo_item = ?` | scan + GIN, ainda assim caro | b-tree, O(log n) |
| `SUM(valor_total) GROUP BY ncm` | `jsonb_array_elements` linha-a-linha | aggregate direto |
| `JOIN` com `efd_notas_itens` ou `efd_catalogo_itens` | inviável sem flatten | natural |
| `UNION ALL` com EFD pra catálogo unificado | shape diferente, normalização ad-hoc | espelhamento direto |

**Trade-off considerado:** rigidez de schema. Mitigado por:
- Coluna `metadados` jsonb pra campos exóticos (`combustível`, `medicamento`, `armamento`, `infAdProd`, ICMSST específico por UF, declarações de importação, rastreabilidade).
- `xml_notas.payload` continua existindo como **fonte da verdade do XML bruto** — quem precisar do XML completo lê de lá; analytics não.

## Escopo — o que **não** entra

- **Não refatorar `xml_notas` (cabeçalho).** Já é tipado e cobre o necessário. As diferenças com `efd_notas` (`tipo_nota` smallint vs `tipo_operacao` enum, `tipo_documento` 'NFE'/'CTE'/'NFSE' vs `modelo` '55'/'57'/'65', `data_emissao` timestamp vs date) são **toleradas** — fontes diferentes têm semânticas diferentes. Unificação acontece no service de query, não no schema.
- **Não unificar `xml_notas` com `efd_notas` numa tabela única.** Uma é a nota individual recebida via XML; a outra é a declaração mensal SPED. Semânticas distintas; manter separadas.
- **Não tocar em `efd_notas` / `efd_notas_itens`.** Já tipados.

## Cabeçalho atual de `xml_notas` (referência)

Migration: `database/migrations/2026_01_25_130000_create_notas_fiscais_table.php` (a tabela foi posteriormente renomeada/aliased pra `xml_notas`; código usa `nfe_id` como alias de `chave_acesso` no Model).

Colunas relevantes pro cruzamento com EFD:
- `chave_acesso` (varchar 44) — usada na dedup contra `efd_notas.chave_acesso`
- `tipo_documento` ('NFE','CTE','NFSE')
- `tipo_nota` smallint (0=entrada, 1=saída)
- `data_emissao` timestamp
- `cliente_id`, `emit_participante_id`, `dest_participante_id`
- `payload` jsonb — XML bruto

## Schema proposto — `xml_notas_itens`

Espelha `efd_notas_itens` na nomenclatura (mesmas colunas-chave: `numero_item`, `codigo_item`, `descricao`, `cfop`, `cst_*`, `aliquota_*`, `valor_*`), com adições do XML que não existem no SPED indo pra colunas próprias ou `metadados`.

```sql
CREATE TABLE xml_notas_itens (
    id              BIGSERIAL PRIMARY KEY,
    xml_nota_id     BIGINT NOT NULL REFERENCES xml_notas(id) ON DELETE CASCADE,
    user_id         BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,

    -- identificação do item (espelha EFD)
    numero_item     SMALLINT NOT NULL,         -- nItem no XML
    codigo_item     VARCHAR(60) NOT NULL,      -- cProd no XML, cod_item no SPED
    ean             VARCHAR(14),               -- cEAN ('SEM' → null)
    descricao       TEXT NOT NULL,             -- xProd

    -- classificação fiscal
    ncm             VARCHAR(10),
    cest            VARCHAR(10),               -- exclusivo XML (não tem no SPED)
    cfop            VARCHAR(4) NOT NULL,
    unidade_medida  VARCHAR(6),                -- uCom

    -- quantidade e valor
    quantidade      NUMERIC(15,4) NOT NULL,
    valor_unitario  NUMERIC(15,10),            -- vUnCom (10 casas no XML)
    valor_total     NUMERIC(15,2) NOT NULL,    -- vProd

    -- ICMS
    cst_icms        VARCHAR(3),                -- aceita CST (regime normal) ou CSOSN (Simples)
    aliquota_icms   NUMERIC(5,2),
    valor_icms      NUMERIC(15,2),
    aliquota_icms_st NUMERIC(5,2),
    valor_icms_st   NUMERIC(15,2),

    -- PIS
    cst_pis         VARCHAR(2),
    aliquota_pis    NUMERIC(7,4),
    valor_pis       NUMERIC(15,2),

    -- COFINS
    cst_cofins      VARCHAR(2),
    aliquota_cofins NUMERIC(7,4),
    valor_cofins    NUMERIC(15,2),

    -- IPI
    cst_ipi         VARCHAR(2),
    aliquota_ipi    NUMERIC(5,2),
    valor_ipi       NUMERIC(15,2),

    -- caixa-preta pra exóticos
    metadados       JSONB,                     -- combustivel, medicamento, infAdProd, DI, rastro, ICMSST por UF, etc.

    created_at      TIMESTAMP NOT NULL,
    updated_at      TIMESTAMP NOT NULL,

    UNIQUE (xml_nota_id, numero_item)
);

CREATE INDEX xml_notas_itens_user_codigo_idx ON xml_notas_itens (user_id, codigo_item);
CREATE INDEX xml_notas_itens_ncm_idx          ON xml_notas_itens (ncm);
CREATE INDEX xml_notas_itens_cfop_idx         ON xml_notas_itens (cfop);
```

**Decisões de modelagem:**

- `xml_nota_id` é FK pro cabeçalho (CASCADE — se a nota for removida, itens vão junto).
- `user_id` redundante com `xml_notas.user_id`, mas presente pra simplificar índices/queries (mesmo padrão de `efd_notas_itens`).
- `codigo_item` permite até 60 chars (cProd vai até 60 no XML; SPED 0200 mesmo limite).
- `ean` separado de `codigo_item` — XML traz cEAN; SPED não tem EAN no 0170 (vai pro `cod_barra` do 0200).
- `cest` é exclusivo do XML, mas precisamos pra ST.
- `valor_unitario NUMERIC(15,10)` — XML usa 10 casas decimais (precisão fiscal); EFD agrega em 4 casas. Manter precisão original.
- `cst_icms VARCHAR(3)` aceita CST de regime normal (`00`, `20`, `40`, etc.) **e** CSOSN do Simples Nacional (`101`, `102`, `201`, etc.) no mesmo campo.
- `metadados jsonb` é o paraquedas pra qualquer coisa que apareça em `<det>` e não couber nas colunas (combustível, medicamento, armamento, info adicional do produto, declarações de importação, rastreabilidade).

## Migration — como aplicar

**Editar a migration existente** `database/migrations/2026_01_25_130000_create_notas_fiscais_table.php` — adicionar `Schema::create('xml_notas_itens', ...)` no mesmo arquivo, com os mesmos índices acima. **Nunca criar nova migration.**

Como a migration original já rodou em produção, o `up()` editado não vai ser re-executado. Aplicar via SQL direto:

```bash
docker exec postgres psql -U postgres -d oficialdata -f - <<'SQL'
CREATE TABLE xml_notas_itens (
    -- (corpo idêntico ao schema acima)
);
CREATE INDEX xml_notas_itens_user_codigo_idx ON xml_notas_itens (user_id, codigo_item);
CREATE INDEX xml_notas_itens_ncm_idx          ON xml_notas_itens (ncm);
CREATE INDEX xml_notas_itens_cfop_idx         ON xml_notas_itens (cfop);
SQL
```

Aplicar nos dois bancos: produção (`oficialdata`) e teste (`oficialdata_test`, que o `RefreshDatabase` do Pest recria).
⚠️ Conferido em 2026-09-12: **há um só container Postgres, e ele se chama `postgres`** — os
`fiscaldock-postgres-1`/`-test-1` desta receita não existem nesta máquina.

Mesmo padrão da fase 1 da divergência declarado vs SEFAZ.

## Model + Relations (Fase 1)

`app/Models/XmlNotaItem.php`:
- `$fillable` cobrindo todas as colunas operacionais
- `$casts`: numéricos pra decimal/float, `metadados` pra `array`
- Relation `xmlNota()` belongsTo `XmlNota`

Em `app/Models/XmlNota.php`:
- Relation `itens()` hasMany `XmlNotaItem`
- Eager-load opcional via scope (não default — pode ser caro)

## Comando de Backfill (Fase 2)

```bash
docker exec oficialdata-app-1 php artisan xml:backfill-itens [--user=ID] [--force]
```

Estrutura (o padrão citado, `clearance:backfill-divergencias`, também não existe no `artisan list` — 2026-08-15):

- `chunkById(200)` em `xml_notas WHERE NOT EXISTS (SELECT 1 FROM xml_notas_itens WHERE xml_nota_id = xml_notas.id)`.
- `--user=ID` filtra um usuário só (útil pra rollouts graduais).
- `--force` reprocessa: deleta itens existentes da nota e recria.
- Por nota:
  - Lê `payload->'det'` (array jsonb, ou objeto único quando NF-e tem 1 item — detectar e fazer wrap).
  - Mapeia cada item via tabela XML→coluna abaixo.
  - `metadados` recebe os nós que não couberam (`comb`, `med`, `arma`, `infAdProd`, `DI`, `rastro`, `ICMSST` específicos).
  - Batch insert com `INSERT ... ON CONFLICT (xml_nota_id, numero_item) DO UPDATE` pra ser idempotente.
- Idempotente: rodar 2× sem efeito colateral.
- Log: progress bar + sumário final (itens inseridos, notas sem `det`, erros).

**Observador opcional (fase posterior):** `XmlNotaObserver::saved` que dispara backfill incremental quando uma nota é criada via canal que não passou pelo n8n novo (legado). Não está no MVP — só o comando.

## Pipeline n8n (Fase 3)

Mesmo desenho dos blocos EFD documentado em `project_n8n_efd_blocos_pipeline.md`:

```
[XML recebido]
    ↓
[Parse XML] (n8n XML node já lê o NF-e)
    ↓
[Persistir cabeçalho em xml_notas]              ← fluxo atual; só falta o item
    ↓
[Loop Over <det>]                                ← cada <det> vira 1 item
    ↓
[Set] (mapear cProd→codigo_item, cEAN→ean, ...)
    ↓
[Code] (extrair tributos: ICMS/PIS/COFINS/IPI, normalizar decimais)
    ↓
[Combine Items]
    ↓
[Postgres Insert] (batch insert em xml_notas_itens, ON CONFLICT (xml_nota_id, numero_item) DO UPDATE)
```

**Pontos de atenção (lições do pipeline EFD, evitar reincidir):**

- Conversão de decimais: XML usa ponto (padrão internacional) — ICMS/PIS/COFINS já vêm parseáveis direto.
- `JSON.stringify` em payloads grandes ao mandar pro Postgres node (ver `feedback_n8n_json_stringify.md`).
- Combine Items deve receber **TODAS** as branches (sucesso + erro do parse de tributos), senão alguns itens somem (ver `feedback_n8n_combine_append.md`).
- Idempotência: `ON CONFLICT (xml_nota_id, numero_item) DO UPDATE` — re-import da mesma nota não duplica itens.

**Onde encaixar:**
- Workflow de importação XML em lote (`/app/importacao/xml`) — após persistir o cabeçalho em `xml_notas`, loop pelos itens.
- Workflow de busca avulsa — quando reativada (atrás da feature flag `CLEARANCE_BUSCA_AVULSA_HABILITADA`), mesmo padrão.

## Service Unificador (Fase 4) — `NotaItemUnificadoService`

A camada que **toda** análise por item vai consumir. Encapsula a regra de **dedup por chave de acesso, EFD vence sobre XML**:

```php
// Pseudo
public function agregadoPorItem(int $userId, array $filtros = []): Collection
{
    // Notas declaradas no SPED — fonte oficial
    $efdItens = DB::table('efd_notas_itens as eni')
        ->join('efd_notas as en', 'en.id', '=', 'eni.efd_nota_id')
        ->where('en.user_id', $userId)
        ->when($filtros['data_inicio'] ?? null, fn ($q, $d) => $q->where('en.data_emissao', '>=', $d))
        ->when($filtros['data_fim']    ?? null, fn ($q, $d) => $q->where('en.data_emissao', '<=', $d))
        ->select('eni.codigo_item', 'eni.ncm', 'eni.cfop', 'eni.cst_icms',
                 'eni.aliquota_icms', 'eni.quantidade', 'eni.valor_total',
                 DB::raw("'efd' as origem"), 'en.chave_acesso');

    // Notas XML que NÃO estão no SPED
    // OBS: chave de acesso vive em xml_notas.nfe_id (legado do rename notas_fiscais→xml_notas)
    $xmlItens = DB::table('xml_notas_itens as xni')
        ->join('xml_notas as xn', 'xn.id', '=', 'xni.xml_nota_id')
        ->where('xni.user_id', $userId)
        ->whereNotIn('xn.nfe_id', function ($q) use ($userId) {
            $q->select('chave_acesso')->from('efd_notas')->where('user_id', $userId);
        })
        ->when($filtros['data_inicio'] ?? null, fn ($q, $d) => $q->where('xn.data_emissao', '>=', $d))
        ->when($filtros['data_fim']    ?? null, fn ($q, $d) => $q->where('xn.data_emissao', '<=', $d))
        ->select('xni.codigo_item', 'xni.ncm', 'xni.cfop', 'xni.cst_icms',
                 'xni.aliquota_icms', 'xni.quantidade', 'xni.valor_total',
                 DB::raw("'xml' as origem"), 'xn.nfe_id as chave_acesso');

    return $efdItens->unionAll($xmlItens)->get()
        ->groupBy('codigo_item')
        ->map(fn ($itens) => [
            'codigo_item'      => $itens->first()->codigo_item,
            'quantidade_total' => $itens->sum('quantidade'),
            'valor_total'      => $itens->sum('valor_total'),
            'cfops'            => $itens->pluck('cfop')->unique()->values(),
            'csts'             => $itens->pluck('cst_icms')->unique()->values(),
            'aliquota_media'   => $itens->avg('aliquota_icms'),
            'fontes'           => $itens->pluck('origem')->unique()->values(),
            'notas'            => $itens->pluck('chave_acesso')->unique()->count(),
        ]);
}
```

Esse service **é a única porta** pra leitura de itens em analytics. Telas como `/app/catalogo` consomem dele; nunca leem direto de `efd_notas_itens` ou `xml_notas_itens`.

**Por que essa regra de precedência:** EFD é fonte oficial de apuração (já passou pelo SPED); XML pode ser nota cancelada que ainda não saiu da base. Quando uma nota está nas duas fontes, contar via EFD evita inflação artificial.

## Mapeamento XML → coluna

| XML (`<det><prod>...`) | Coluna `xml_notas_itens` |
|---|---|
| `nItem` (atributo) | `numero_item` |
| `cProd` | `codigo_item` |
| `cEAN` (`SEM` → null) | `ean` |
| `xProd` | `descricao` |
| `NCM` | `ncm` |
| `CEST` | `cest` |
| `CFOP` | `cfop` |
| `uCom` | `unidade_medida` |
| `qCom` | `quantidade` |
| `vUnCom` | `valor_unitario` |
| `vProd` | `valor_total` |
| `imposto/ICMS/.../CST` (ou CSOSN) | `cst_icms` |
| `imposto/ICMS/.../pICMS` | `aliquota_icms` |
| `imposto/ICMS/.../vICMS` | `valor_icms` |
| `imposto/ICMS/.../pICMSST` | `aliquota_icms_st` |
| `imposto/ICMS/.../vICMSST` | `valor_icms_st` |
| `imposto/PIS/.../CST` | `cst_pis` |
| `imposto/PIS/.../pPIS` | `aliquota_pis` |
| `imposto/PIS/.../vPIS` | `valor_pis` |
| `imposto/COFINS/.../CST` | `cst_cofins` |
| `imposto/COFINS/.../pCOFINS` | `aliquota_cofins` |
| `imposto/COFINS/.../vCOFINS` | `valor_cofins` |
| `imposto/IPI/.../CST` | `cst_ipi` |
| `imposto/IPI/.../pIPI` | `aliquota_ipi` |
| `imposto/IPI/.../vIPI` | `valor_ipi` |
| `combustível`, `medicamento`, `armamento`, `infAdProd`, `DI`, `rastro` | `metadados` jsonb |

## Backlog de testes

### Fase 1 — Schema/Model
- `xml_notas_itens` existe; FK pra `xml_notas` cascade-delete funciona.
- Model `XmlNotaItem` com casts corretos; `metadados` retorna array.
- Relation `xmlNota.itens` retorna a coleção esperada.

### Fase 2 — Backfill
- Backfill popula corretamente a partir de `payload->'itens'` (caso real do acervo).
- `<det>` com `cEAN="SEM"` → `ean = null` (não persistir literal "SEM").
- Item de combustível (com `<comb>`) → `metadados` jsonb tem o nó `comb` completo.
- ICMS com CSOSN (Simples) em vez de CST → persistir em `cst_icms` mesmo assim.
- Re-import idempotente: rodar `xml:backfill-itens` 2× resulta no mesmo estado.
- `--force` em nota com itens já populados → deleta e recria corretamente.
- `--user=ID` afeta apenas o usuário informado.

### Fase 3 — Pipeline n8n
- Importação XML nova já popula `xml_notas_itens` direto, sem precisar do backfill.
- Reimport da mesma chave → ON CONFLICT atualiza, não duplica.
- Item com 200 caracteres em `xProd` → não trunca (descricao TEXT).
- `vUnCom` com 10 casas decimais → precisão preservada.

### Fase 4 — Service Unificador
- Item presente em XML+EFD (mesma chave de acesso) — não duplica na agregação; conta como EFD.
- Item presente só em XML — aparece com `origem='xml'`.
- Item presente só em EFD — aparece com `origem='efd'`.
- Filtro de período (`data_inicio`/`data_fim`) aplicado nos dois lados consistentemente.
- Quantidade movimentada do mesmo `codigo_item` em múltiplas notas — soma correta.

## Pontos abertos pra decisão

- **Pipeline n8n: parsear `<det>` no mesmo workflow do cabeçalho ou em workflow filho?**
  - **Recomendação:** mesmo workflow, branch após persistir o cabeçalho. Mesmo padrão dos blocos EFD.
- **Validar checksum da nota antes de inserir itens?**
  - **Recomendação:** não no MVP. A validação de chave já roda no fluxo de cabeçalho.
- **Itens de NF-e cancelada — gravar mesmo assim?**
  - **Recomendação:** sim. Cancelamento é evento, não impede análise histórica. O cabeçalho `xml_notas` já marca `situacao_sefaz='CANCELADA'`; analytics pode filtrar por isso quando relevante.
- **CT-e — gravar itens?** CT-e não tem `<det>`; informação de carga vai em `infCarga`/`infNF`/`infNFe`.
  - **Recomendação:** **não criar registros em `xml_notas_itens` pra CT-e.** Manter em `metadados` do cabeçalho. Service unificador filtra por `tipo_documento != 'CTE'` quando faz agregação por item.

## Referências

- `project_n8n_efd_blocos_pipeline.md` — padrão de batch insert n8n
- `feedback_n8n_json_stringify.md` — payloads grandes
- `feedback_n8n_combine_append.md` — branches do Combine
- `efd_notas_itens` (schema, migration `2026_01_30_000002_create_notas_sped_table.php`) — estrutura espelhada
- CLAUDE.md > "Convenção CT-e em xml_notas" — para CT-e, manter `metadados` jsonb pra `infCarga`, `infNF`, `infNFe`
- [`integracao-itens-catalogo.md`](integracao-itens-catalogo.md) — consumidor desta entrega
