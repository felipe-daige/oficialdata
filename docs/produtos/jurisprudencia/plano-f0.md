---
status: concluido
atualizado: 2026-09-27
owner: OficialData
tags: [jurisprudencia, plano, f0, pgvector, node, infra]
---

# Jurisprudência F0 — plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Pôr de pé o nó `juris` — Postgres 16 + pgvector com o schema da spec, uma API HTTP autenticada
(`/vivo`, `/saude`, `/buscar` com contrato validado e resultado vazio), o armazém de bruto em disco — e
o cliente Laravel que fala com ela.

**Architecture:** Serviço Node 22 (ESM, sem framework, `node:http` + `pg`) em `docker/juris/`, com
compose próprio (projeto `oficialdata-juris`) ligado à rede externa `postgres-internal`, para o
`oficialdata-app-1` alcançá-lo por `http://juris-api:8080`. Na F0 o nó roda **provisoriamente na VPS de
produção, com teto de CPU e RAM**; a mudança para a máquina dedicada é só trocar o host do compose e a
`JURIS_BASE_URL`. O schema é **um arquivo SQL idempotente** aplicado no boot. O Laravel ganha
`config/juris.php`, `App\Services\Juris\JurisClient` e o comando `juris:saude`.

**Tech Stack:** Node 22 · `pg` 8.13.1 · `node:test` · `pgvector/pgvector:pg16` (pgvector 0.8.x) ·
Laravel 12 + Pest · Docker Compose v2.

**Spec:** [`README.md`](README.md) (seções *Modelo de dados*, *Arquitetura*, *Fases*). Medição que
sustenta o dimensionamento: [`medicao-2026-09.md`](medicao-2026-09.md).

## Global Constraints

- 🔴 **A working tree É produção:** `app/`, `config/`, `routes/` são bind-mount. Salvar arquivo = deploy.
  Nada nesta F0 pode ser chamado por fluxo de cliente — só pelo comando `juris:saude`.
- 🔴 **Nunca gravar dado em `/tmp` do host** — é tmpfs de 8 GB (RAM da produção). Volumes do juris são
  volumes Docker nomeados.
- 🔴 **Editar `.env` só anexando com `>>`** (preserva dono `root:www-data`, modo 640 e o inode). Nunca
  com Edit/Write.
- 🔴 **Depois de mexer em `config/*.php`:** `config:cache` como `www-data` em `oficialdata-app-1`,
  `oficialdata-worker-1..3` e `oficialdata-scheduler-1`, seguido de `queue:restart` e conferência de
  PID do worker (`docker top oficialdata-worker-1 -eo pid,etimes,cmd`). **Nunca** `config:cache` no
  `oficialdata-app-test-1`.
- Teto provisório na VPS: `juris-db` ≤ 1 CPU e 3 GB; `juris-api` ≤ 0,5 CPU e 256 MB.
- Node 22, ESM (`"type": "module"`), dependência única de runtime: `pg` 8.13.1.
- Domínio em português (nomes de função, variável, mensagem); framework em inglês. PHP em PSR-12 (Pint).
- Slug de tribunal: `/^[a-z][a-z0-9]{1,11}$/`. Partições iniciais: `stj stf tjsp tjrj tjmg tjrs tjpr`.
- Embedding: `halfvec(1024)` (spec). O índice HNSW **não** é criado na F0 — só depois da carga da F1
  (medição: build paralelo estoura `/dev/shm` pequeno; em tabela vazia não há o que medir).
- Commits: sessões concorrentes compartilham o stage. Sempre `git add <meus paths>` + `git commit -o
  <meus paths>`; nunca `git add -A`, nunca `reset --hard`. Mensagem termina com
  `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Testes de banco do Node **só** no banco `juris_test`; o helper recusa qualquer outro nome.

## Review Focus

1. **`JURIS_API_TOKEN` vazio ou curto** → o processo não sobe (erro claro no boot), e `tokenValido`
   com token vazio recusa tudo, inclusive `Bearer ` vazio. Testado na Task 1.
2. **Corpo acima de 64 KB ou JSON quebrado em `/buscar`** → 413 / 400 com mensagem, servidor continua
   de pé. Testado na Task 4.
3. **Banco fora do ar** → `/saude` responde 503 `{db:false}` em poucos segundos (não pendura), e o
   `JurisClient` devolve esse corpo em vez de estourar. Testado nas Tasks 4 e 6.
4. **Slug de tribunal malicioso** (`"stj'); drop table x;--"`) em `garantirParticao` → recusado antes
   de tocar o SQL, porque o nome vira identificador interpolado. Testado na Task 2.
5. **Filtros vazios vindos do PHP** — `[]` em PHP serializa como lista JSON, que o contrato recusa → o
   `JurisClient` manda `{}`. Testado na Task 6.
6. **Chave de bruto com `..`** → recusada, nunca escreve fora da raiz. Testado na Task 3.

## Mapa de arquivos

| Arquivo | Responsabilidade |
|---|---|
| `docker/juris/package.json`, `package-lock.json` | Manifesto Node (ESM, `pg`) |
| `docker/juris/docker-compose.yml` | Projeto `oficialdata-juris`: `juris-db` + `juris-api` |
| `docker/juris/Dockerfile` | Imagem da API |
| `docker/juris/.env` *(não versionado)* | `JURIS_DB_SENHA`, `JURIS_API_TOKEN` |
| `docker/juris/sql/schema.sql` | Schema idempotente (spec § Modelo de dados) |
| `docker/juris/src/config.js` | Lê e valida env |
| `docker/juris/src/auth.js` | `tokenValido` (tempo constante) |
| `docker/juris/src/db.js` | `criarPool` |
| `docker/juris/src/schema.js` | `aplicarSchema`, `garantirParticao`, `particoes`, `TRIBUNAIS_INICIAIS` |
| `docker/juris/src/armazem-bruto.js` | `chaveBruto`, `criarArmazemDisco` |
| `docker/juris/src/busca.js` | `validarBusca` (contrato de `/buscar`) |
| `docker/juris/src/servidor-app.js` | `criarServidor` (rotas; testável sem porta fixa) |
| `docker/juris/src/servidor.js` | Boot: config → schema → partições → listen |
| `docker/juris/testes/*.test.js` | `node:test` |
| `config/juris.php` | `base_url`, `token`, `timeout` |
| `app/Services/Juris/JurisClient.php`, `JurisIndisponivel.php` | Cliente HTTP do nó |
| `app/Console/Commands/JurisSaude.php` | `php artisan juris:saude` |
| `tests/Feature/Juris/JurisClientTest.php` | Pest |

**Comando de teste do Node** (usado em várias tasks; roda num container descartável na rede do banco):

```bash
cd /var/www/html/docker/juris && docker run --rm --network postgres-internal \
  -v "$PWD":/app -w /app \
  -e JURIS_DB_URL_TESTE="postgres://juris:$(grep '^JURIS_DB_SENHA=' .env | cut -d= -f2)@juris-db:5432/juris_test" \
  node:22-bookworm-slim sh -c 'npm ci --silent --no-audit --no-fund && node --test --test-concurrency=1 "testes/*.test.js"'
```

`--test-concurrency=1` é obrigatório: cada arquivo zera o schema do `juris_test`, e em paralelo um
apagaria o do outro.

---

### Task 1: Esqueleto do serviço, banco de pé, config e autenticação

**Files:**
- Create: `docker/juris/package.json`, `docker/juris/docker-compose.yml`, `docker/juris/.env`
- Create: `docker/juris/src/config.js`, `docker/juris/src/auth.js`
- Test: `docker/juris/testes/config-auth.test.js`
- Modify: `.gitignore` (anexar `/docker/juris/node_modules`)

**Interfaces:**
- Produces: `lerConfig(env = process.env) → { dbUrl, token, porta, brutoDir }` (lança `Error` com o
  nome da variável quando falta ou quando o token tem < 32 caracteres);
  `tokenValido(cabecalho: string|undefined, token: string) → boolean`.

- [x] **Step 1: Criar `docker/juris/package.json`**

```json
{
  "name": "oficialdata-juris",
  "version": "0.1.0",
  "private": true,
  "type": "module",
  "description": "Nó de jurisprudência da OficialData — banco juris, coleta, indexação e API de busca. Spec: docs/produtos/jurisprudencia/README.md",
  "main": "src/servidor.js",
  "scripts": {
    "start": "node src/servidor.js",
    "test": "node --test --test-concurrency=1 \"testes/*.test.js\""
  },
  "engines": { "node": ">=22" },
  "dependencies": { "pg": "8.13.1" }
}
```

- [x] **Step 2: Gerar o lock e ignorar `node_modules`**

```bash
cd /var/www/html/docker/juris && docker run --rm -v "$PWD":/app -w /app node:22-bookworm-slim \
  npm install --package-lock-only --silent --no-audit --no-fund
cd /var/www/html && git diff --quiet .gitignore || echo "ATENÇÃO: .gitignore já tem mudança alheia — commitar só a minha linha"
printf '\n# Nó de jurisprudência: dependências instaladas pelo container de teste\n/docker/juris/node_modules\n' >> .gitignore
git check-ignore -v docker/juris/node_modules/x docker/juris/.env
```

Expected: `package-lock.json` criado; as duas linhas do `check-ignore` apontam regras do `.gitignore`.

- [x] **Step 3: Criar `docker/juris/.env` com segredos gerados (hex, seguro em URL)**

```bash
cd /var/www/html/docker/juris && umask 077 && {
  echo "JURIS_DB_SENHA=$(openssl rand -hex 24)"
  echo "JURIS_API_TOKEN=$(openssl rand -hex 32)"
} > .env && chmod 600 .env && wc -l .env
```

Expected: `2 .env`.

- [x] **Step 4: Criar `docker/juris/docker-compose.yml` (só o banco nesta task)**

```yaml
# Nó de jurisprudência — spec: docs/produtos/jurisprudencia/README.md
#
# Projeto PRÓPRIO (não entra no docker-compose.yml da raiz): o destino é uma máquina dedicada, e a
# VPS de produção só hospeda isto provisoriamente na F0, com teto de CPU e RAM. Mudar de máquina =
# subir este arquivo lá e trocar JURIS_BASE_URL no .env do app.
#
# Sobe com:  cd docker/juris && docker compose up -d
name: oficialdata-juris

services:
  juris-db:
    image: pgvector/pgvector:pg16
    restart: unless-stopped
    # O HNSW paralelo usa memória compartilhada; 64 MB (padrão) estoura — medido em 2026-09-26.
    shm_size: 1g
    environment:
      POSTGRES_DB: juris
      POSTGRES_USER: juris
      POSTGRES_PASSWORD: ${JURIS_DB_SENHA:?defina JURIS_DB_SENHA em docker/juris/.env}
      TZ: America/Sao_Paulo
    command: ["postgres", "-c", "shared_buffers=${JURIS_DB_SHARED_BUFFERS:-768MB}", "-c", "max_wal_size=4GB"]
    volumes:
      - juris-db:/var/lib/postgresql/data
    networks:
      - postgres-internal
    deploy:
      resources:
        limits:
          cpus: "${JURIS_DB_CPUS:-1}"
          memory: ${JURIS_DB_MEM:-3g}

volumes:
  juris-db: {}

networks:
  postgres-internal:
    external: true
```

- [x] **Step 5: Subir o banco e criar o banco de teste**

```bash
cd /var/www/html/docker/juris && docker compose up -d juris-db && sleep 8
docker exec oficialdata-juris-juris-db-1 psql -U juris -d juris -c "select version()" -t
docker exec oficialdata-juris-juris-db-1 createdb -U juris juris_test && echo criado
```

Expected: linha `PostgreSQL 16.x` e `criado`.

- [x] **Step 6: Escrever o teste que falha — `docker/juris/testes/config-auth.test.js`**

```js
import assert from 'node:assert/strict';
import { test } from 'node:test';

import { lerConfig } from '../src/config.js';
import { tokenValido } from '../src/auth.js';

const TOKEN = 'a'.repeat(64);
const base = { JURIS_DB_URL: 'postgres://u:s@h:5432/juris', JURIS_API_TOKEN: TOKEN };

test('lerConfig lê as variáveis e aplica os padrões', () => {
  assert.deepEqual(lerConfig(base), {
    dbUrl: 'postgres://u:s@h:5432/juris',
    token: TOKEN,
    porta: 8080,
    brutoDir: '/dados/bruto',
  });
});

test('lerConfig recusa variável obrigatória ausente, dizendo qual', () => {
  assert.throws(() => lerConfig({ JURIS_API_TOKEN: TOKEN }), /JURIS_DB_URL/);
  assert.throws(() => lerConfig({ JURIS_DB_URL: base.JURIS_DB_URL, JURIS_API_TOKEN: '   ' }), /JURIS_API_TOKEN/);
});

test('lerConfig recusa token curto: token fraco não pode subir', () => {
  assert.throws(() => lerConfig({ ...base, JURIS_API_TOKEN: 'curto' }), /32/);
});

test('tokenValido aceita só o Bearer exato', () => {
  assert.equal(tokenValido(`Bearer ${TOKEN}`, TOKEN), true);
  assert.equal(tokenValido(`Bearer ${TOKEN}x`, TOKEN), false);
  assert.equal(tokenValido(TOKEN, TOKEN), false);
  assert.equal(tokenValido(undefined, TOKEN), false);
});

test('tokenValido com token configurado vazio recusa tudo, inclusive Bearer vazio', () => {
  assert.equal(tokenValido('Bearer ', ''), false);
  assert.equal(tokenValido('Bearer x', ''), false);
});
```

- [x] **Step 7: Rodar e ver falhar**

Run: o **comando de teste do Node** (topo do plano).
Expected: FAIL — `Cannot find module '/app/src/config.js'`.

- [x] **Step 8: Implementar `docker/juris/src/config.js`**

```js
/**
 * Configuração do nó de jurisprudência, lida do ambiente uma vez no boot.
 * Falta de variável obrigatória derruba o boot com o NOME dela — melhor não subir do que subir aberto.
 */
const TOKEN_MINIMO = 32;

export const lerConfig = (env = process.env) => {
  const obrigatoria = (nome) => {
    const valor = (env[nome] ?? '').trim();
    if (!valor) throw new Error(`${nome} não definida`);
    return valor;
  };

  const token = obrigatoria('JURIS_API_TOKEN');
  if (token.length < TOKEN_MINIMO) {
    throw new Error(`JURIS_API_TOKEN precisa de pelo menos ${TOKEN_MINIMO} caracteres`);
  }

  return {
    dbUrl: obrigatoria('JURIS_DB_URL'),
    token,
    porta: Number(env.JURIS_PORTA ?? 8080),
    brutoDir: (env.JURIS_BRUTO_DIR ?? '/dados/bruto').trim(),
  };
};
```

- [x] **Step 9: Implementar `docker/juris/src/auth.js`**

```js
import { timingSafeEqual } from 'node:crypto';

/**
 * `Authorization: Bearer <token>` em tempo constante. Rede interna é topologia, não autenticação.
 * Token configurado vazio recusa tudo — nunca "sem token = aberto".
 */
export const tokenValido = (cabecalho, token) => {
  if (!token) return false;
  const achado = /^Bearer (.+)$/.exec(cabecalho ?? '');
  if (!achado) return false;
  const recebido = Buffer.from(achado[1]);
  const esperado = Buffer.from(token);
  return recebido.length === esperado.length && timingSafeEqual(recebido, esperado);
};
```

- [x] **Step 10: Rodar e ver passar**

Run: o **comando de teste do Node**.
Expected: `# pass 5`, `# fail 0`.

- [x] **Step 11: Commit**

```bash
cd /var/www/html
git add docker/juris/package.json docker/juris/package-lock.json docker/juris/docker-compose.yml \
  docker/juris/src/config.js docker/juris/src/auth.js docker/juris/testes/config-auth.test.js
git diff --quiet HEAD -- .gitignore || git diff HEAD -- .gitignore | grep '^[+-][^+-]'   # deve mostrar SÓ as 2 linhas do juris
git add .gitignore
git commit -o docker/juris .gitignore -m "feat(juris): esqueleto do nó, banco pgvector e autenticação

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

Se o `grep` mostrar linha alheia no `.gitignore`, **não** usar `commit -o .gitignore`: commitar pelo
índice temporário (memória `feedback_commit_parcial_indice_temporario`). `git add -p` é interativo e
não funciona neste ambiente.

---

### Task 2: Schema idempotente e partições por tribunal

**Files:**
- Create: `docker/juris/sql/schema.sql`, `docker/juris/src/db.js`, `docker/juris/src/schema.js`
- Test: `docker/juris/testes/_banco.js`, `docker/juris/testes/schema.test.js`

**Interfaces:**
- Consumes: nada das tasks anteriores.
- Produces: `criarPool(url: string) → pg.Pool` (timeout de conexão 3 s);
  `aplicarSchema(pool) → Promise`; `garantirParticao(pool, tribunal: string) → Promise` (lança
  `Error('tribunal inválido: …')`); `particoes(pool) → Promise<string[]>` (slugs, em ordem);
  `TRIBUNAIS_INICIAIS: string[]`; helper de teste `poolTeste() → Promise<pg.Pool>` (zera o schema de
  `juris_test`).

- [x] **Step 1: Escrever o helper `docker/juris/testes/_banco.js`**

```js
import { criarPool } from '../src/db.js';

/**
 * Pool do banco de TESTE, com o schema zerado. Recusa qualquer banco que não seja `juris_test` —
 * o DROP abaixo no banco `juris` apagaria o acervo coletado.
 */
export const poolTeste = async () => {
  const url = process.env.JURIS_DB_URL_TESTE ?? '';
  if (!/\/juris_test(\?|$)/.test(url)) {
    throw new Error('JURIS_DB_URL_TESTE ausente ou fora do banco juris_test — recuso rodar');
  }
  const pool = criarPool(url);
  await pool.query('DROP SCHEMA IF EXISTS public CASCADE; CREATE SCHEMA public;');
  return pool;
};
```

- [x] **Step 2: Escrever o teste que falha — `docker/juris/testes/schema.test.js`**

```js
import assert from 'node:assert/strict';
import { test } from 'node:test';

import { aplicarSchema, garantirParticao, particoes, TRIBUNAIS_INICIAIS } from '../src/schema.js';
import { poolTeste } from './_banco.js';

const decisao = (tribunal, idOrigem) => [
  `INSERT INTO decisoes (tribunal, id_origem, tipo, hash_conteudo, versao_parser)
   VALUES ($1, $2, 'acordao', 'h', 1) RETURNING id`,
  [tribunal, idOrigem],
];

test('schema aplica duas vezes sem erro e cria as quatro tabelas com pgvector', async () => {
  const pool = await poolTeste();
  try {
    await aplicarSchema(pool);
    await aplicarSchema(pool);
    const { rows } = await pool.query(
      "SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY 1",
    );
    assert.deepEqual(rows.map((r) => r.tablename), ['analises', 'coletas', 'decisoes', 'trechos']);
    const ext = await pool.query("SELECT extversion FROM pg_extension WHERE extname = 'vector'");
    assert.equal(ext.rowCount, 1);
  } finally {
    await pool.end();
  }
});

test('partição por tribunal: idempotente, listada e obrigatória para gravar', async () => {
  const pool = await poolTeste();
  try {
    await aplicarSchema(pool);
    await garantirParticao(pool, 'stj');
    await garantirParticao(pool, 'stj');
    assert.deepEqual(await particoes(pool), ['stj']);
    await pool.query(...decisao('stj', '289103092'));
    await assert.rejects(pool.query(...decisao('tjzz', '1')), /no partition/);
  } finally {
    await pool.end();
  }
});

test('mesma decisão (tribunal + id_origem) não entra duas vezes', async () => {
  const pool = await poolTeste();
  try {
    await aplicarSchema(pool);
    await garantirParticao(pool, 'tjsp');
    await pool.query(...decisao('tjsp', '18952343'));
    await assert.rejects(pool.query(...decisao('tjsp', '18952343')), (e) => e.code === '23505');
  } finally {
    await pool.end();
  }
});

test('trecho aceita vetor halfvec(1024) e o full-text é gerado sozinho', async () => {
  const pool = await poolTeste();
  try {
    await aplicarSchema(pool);
    await garantirParticao(pool, 'stj');
    const { rows: [{ id }] } = await pool.query(...decisao('stj', '1'));
    const vetor = `[${Array(1024).fill(0.01).join(',')}]`;
    await pool.query(
      `INSERT INTO trechos (tribunal, decisao_id, ordem, tipo, texto, embedding, modelo_embedding)
       VALUES ('stj', $1, 0, 'ementa', 'Dano moral por cancelamento de voo', $2, 'text-embedding-3-small')`,
      [id, vetor],
    );
    const { rows } = await pool.query(
      "SELECT count(*)::int AS n FROM trechos WHERE tsv @@ to_tsquery('portuguese', 'cancelamento & voo')",
    );
    assert.equal(rows[0].n, 1);
  } finally {
    await pool.end();
  }
});

test('slug malicioso é recusado antes de virar SQL', async () => {
  const pool = await poolTeste();
  try {
    await aplicarSchema(pool);
    for (const ruim of ["stj'); DROP TABLE decisoes;--", 'STJ', 's', '1tj', 'tj-sp', '']) {
      await assert.rejects(garantirParticao(pool, ruim), /tribunal inválido/);
    }
    assert.deepEqual(await particoes(pool), []);
  } finally {
    await pool.end();
  }
});

test('os sete tribunais iniciais são slugs válidos', () => {
  assert.deepEqual(TRIBUNAIS_INICIAIS, ['stj', 'stf', 'tjsp', 'tjrj', 'tjmg', 'tjrs', 'tjpr']);
});
```

- [x] **Step 3: Rodar e ver falhar**

Run: o **comando de teste do Node**.
Expected: FAIL — `Cannot find module '/app/src/db.js'`.

- [x] **Step 4: Implementar `docker/juris/src/db.js`** (o `pg` já está no `package.json` e o comando de teste roda `npm ci`)

```js
import pg from 'pg';

/**
 * Pool do banco `juris`. O timeout de conexão curto é de propósito: `/saude` com banco fora do ar
 * tem de responder 503 em segundos, não pendurar o chamador.
 */
export const criarPool = (url) =>
  new pg.Pool({ connectionString: url, max: 5, connectionTimeoutMillis: 3000 });
```

- [x] **Step 5: Criar `docker/juris/sql/schema.sql`**

```sql
-- Schema do banco `juris` — spec: docs/produtos/jurisprudencia/README.md § Modelo de dados.
-- IDEMPOTENTE: aplicado a cada boot da API. Mudança de schema = editar ESTE arquivo (sem migration
-- numerada), sempre com IF NOT EXISTS / ADD COLUMN IF NOT EXISTS.
-- Banco próprio, fora do `oficialdata`: aqui os instantes são timestamptz.

CREATE EXTENSION IF NOT EXISTS vector;

-- Uma linha por decisão publicada. Particionada por tribunal: tribunal novo = partição nova
-- (garantirParticao), e reindexar um tribunal não toca os outros.
CREATE TABLE IF NOT EXISTS decisoes (
    id               bigint GENERATED ALWAYS AS IDENTITY,
    tribunal         text        NOT NULL,
    id_origem        text        NOT NULL,   -- STJ: SeqDocumento · TJSP: cdAcordao · TJRS: cod_ementa
    tipo             text        NOT NULL CHECK (tipo IN ('acordao', 'monocratica')),
    numero_cnj       char(20),               -- 20 dígitos; ponte com o acervo da OficialData (uso C)
    classe           text,
    orgao_julgador   text,
    relator          text,
    data_julgamento  date,
    data_publicacao  date,
    ementa           text,
    inteiro_teor     text,                   -- texto extraído; o PDF não é guardado
    url_origem       text,
    hash_conteudo    text        NOT NULL,   -- recoleta idempotente
    versao_parser    integer     NOT NULL,
    coletado_em      timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (tribunal, id),
    UNIQUE (tribunal, id_origem)
) PARTITION BY LIST (tribunal);

CREATE INDEX IF NOT EXISTS decisoes_numero_cnj ON decisoes (numero_cnj);
CREATE INDEX IF NOT EXISTS decisoes_publicacao ON decisoes (tribunal, data_publicacao);

-- Análise do GPT (1:1 com a decisão). STJ/STF: todas; TJs: sob demanda.
CREATE TABLE IF NOT EXISTS analises (
    tribunal             text        NOT NULL,
    decisao_id           bigint      NOT NULL,
    julgou_merito        boolean     NOT NULL,
    resultado            text        NOT NULL CHECK (resultado IN
                             ('provido', 'desprovido', 'parcial', 'nao_conhecido', 'concedido', 'denegado')),
    teses                jsonb       NOT NULL DEFAULT '[]',
    ramo                 text,
    temas                text[]      NOT NULL DEFAULT '{}',
    leis_citadas         jsonb       NOT NULL DEFAULT '[]',
    precedentes_citados  jsonb       NOT NULL DEFAULT '[]',
    modelo               text        NOT NULL,
    versao               integer     NOT NULL,
    analisado_em         timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (tribunal, decisao_id),
    FOREIGN KEY (tribunal, decisao_id) REFERENCES decisoes (tribunal, id) ON DELETE CASCADE
);

-- Unidade da busca. STJ/STF: ementa + voto em trechos; TJs: só a ementa (voto sob demanda).
-- O índice HNSW NÃO é criado aqui: nasce depois da carga da F1 (ver plano-f0.md).
CREATE TABLE IF NOT EXISTS trechos (
    id                bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    tribunal          text     NOT NULL,
    decisao_id        bigint   NOT NULL,
    ordem             integer  NOT NULL,
    tipo              text     NOT NULL CHECK (tipo IN ('ementa', 'voto')),
    texto             text     NOT NULL,
    tsv               tsvector GENERATED ALWAYS AS (to_tsvector('portuguese', texto)) STORED,
    embedding         halfvec(1024),
    modelo_embedding  text,
    UNIQUE (tribunal, decisao_id, tipo, ordem),
    FOREIGN KEY (tribunal, decisao_id) REFERENCES decisoes (tribunal, id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS trechos_tsv ON trechos USING gin (tsv);
CREATE INDEX IF NOT EXISTS trechos_decisao ON trechos (tribunal, decisao_id);

-- Prova de completude: o portal diz quanto há na janela; comparamos com o que gravamos.
CREATE TABLE IF NOT EXISTS coletas (
    id               bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    tribunal         text    NOT NULL,
    janela_de        date    NOT NULL,
    janela_ate       date    NOT NULL,
    modo             text    NOT NULL CHECK (modo IN ('diario', 'retroativo')),
    total_no_portal  integer,
    total_gravado    integer NOT NULL DEFAULT 0,
    status           text    NOT NULL DEFAULT 'pendente'
                         CHECK (status IN ('pendente', 'rodando', 'ok', 'divergente', 'erro')),
    erro             text,
    iniciado_em      timestamptz,
    terminado_em     timestamptz,
    UNIQUE (tribunal, janela_de, janela_ate, modo),
    CHECK (janela_de <= janela_ate)
);
```

- [x] **Step 6: Implementar `docker/juris/src/schema.js`**

```js
import { readFile } from 'node:fs/promises';

const ARQUIVO_SCHEMA = new URL('../sql/schema.sql', import.meta.url);

/** Os sete tribunais da fase inicial da spec. */
export const TRIBUNAIS_INICIAIS = ['stj', 'stf', 'tjsp', 'tjrj', 'tjmg', 'tjrs', 'tjpr'];

// O slug vira NOME de tabela interpolado (identificador não aceita parâmetro $1), então a lista
// branca é a única defesa contra injeção aqui.
const SLUG = /^[a-z][a-z0-9]{1,11}$/;

export const aplicarSchema = async (pool) => {
  await pool.query(await readFile(ARQUIVO_SCHEMA, 'utf8'));
};

export const garantirParticao = async (pool, tribunal) => {
  if (typeof tribunal !== 'string' || !SLUG.test(tribunal)) {
    throw new Error(`tribunal inválido: ${JSON.stringify(tribunal)}`);
  }
  await pool.query(
    `CREATE TABLE IF NOT EXISTS decisoes_${tribunal} PARTITION OF decisoes FOR VALUES IN ('${tribunal}')`,
  );
};

export const particoes = async (pool) => {
  const { rows } = await pool.query(`
    SELECT filha.relname AS nome
      FROM pg_inherits h
      JOIN pg_class filha ON filha.oid = h.inhrelid
      JOIN pg_class pai   ON pai.oid   = h.inhparent
     WHERE pai.relname = 'decisoes'
     ORDER BY 1`);
  return rows.map((r) => r.nome.replace(/^decisoes_/, ''));
};
```

- [x] **Step 7: Rodar e ver passar**

Run: o **comando de teste do Node**.
Expected: `# pass 11`, `# fail 0` (5 da Task 1 + 6 desta).

- [x] **Step 8: Commit**

```bash
cd /var/www/html
git add docker/juris/sql docker/juris/src/db.js docker/juris/src/schema.js docker/juris/testes/_banco.js docker/juris/testes/schema.test.js
git commit -o docker/juris -m "feat(juris): schema idempotente com partição por tribunal

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 3: Armazém de bruto em disco

**Files:**
- Create: `docker/juris/src/armazem-bruto.js`
- Test: `docker/juris/testes/armazem-bruto.test.js`

**Interfaces:**
- Produces: `chaveBruto(tribunal: string, dataPublicacao: 'AAAA-MM-DD', idOrigem: string) → string`
  (`'stj/2025/01/289103092'`); `criarArmazemDisco(raiz: string) → { guardar(chave, conteudo: string):
  Promise<string /* caminho */>, ler(chave): Promise<string> }`. Ambos lançam `Error('chave de bruto
  inválida: …')`. O backend B2 (Fora da F0) implementará a mesma interface `{ guardar, ler }`.

- [x] **Step 1: Escrever o teste que falha — `docker/juris/testes/armazem-bruto.test.js`**

```js
import assert from 'node:assert/strict';
import { mkdtemp, readdir, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { test } from 'node:test';

import { chaveBruto, criarArmazemDisco } from '../src/armazem-bruto.js';

test('chaveBruto monta tribunal/ano/mês/id', () => {
  assert.equal(chaveBruto('stj', '2025-01-03', '289103092'), 'stj/2025/01/289103092');
});

test('chaveBruto recusa data fora de AAAA-MM-DD e id com barra', () => {
  assert.throws(() => chaveBruto('stj', '03/01/2025', '1'), /inválida/);
  assert.throws(() => chaveBruto('stj', '2025-01-03', 'a/b'), /inválida/);
});

test('guarda compactado e lê de volta idêntico, acentos inclusos', async () => {
  const raiz = await mkdtemp(path.join(tmpdir(), 'bruto-'));
  try {
    const armazem = criarArmazemDisco(raiz);
    const texto = 'ACÓRDÃO — Vistos, relatados e discutidos… negar provimento.';
    const caminho = await armazem.guardar('stj/2025/01/289103092', texto);
    assert.ok(caminho.endsWith('stj/2025/01/289103092.gz'));
    assert.equal(await armazem.ler('stj/2025/01/289103092'), texto);
  } finally {
    await rm(raiz, { recursive: true, force: true });
  }
});

test('chave com .. nunca escreve fora da raiz', async () => {
  const raiz = await mkdtemp(path.join(tmpdir(), 'bruto-'));
  try {
    const armazem = criarArmazemDisco(raiz);
    for (const ruim of ['stj/2025/01/..', '../2025/01/x', 'stj/2025/01/../../x', '/etc/2025/01/x']) {
      await assert.rejects(armazem.guardar(ruim, 'x'), /inválida/);
    }
    assert.deepEqual(await readdir(raiz), []);
  } finally {
    await rm(raiz, { recursive: true, force: true });
  }
});
```

(O `tmpdir()` aqui é o `/tmp` **do container de teste**, não o do host — o container é descartável.)

- [x] **Step 2: Rodar e ver falhar**

Run: o **comando de teste do Node**.
Expected: FAIL — `Cannot find module '/app/src/armazem-bruto.js'`.

- [x] **Step 3: Implementar `docker/juris/src/armazem-bruto.js`**

```js
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { gunzipSync, gzipSync } from 'node:zlib';

/**
 * Bruto de cada decisão, como veio do tribunal, compactado. Serve para reprocessar sem voltar à
 * origem e para provar a origem se o link morrer. Hoje em disco (volume `juris-bruto`); o backend B2
 * entra com a mesma interface { guardar, ler } quando as chaves existirem.
 */
const CHAVE = /^[a-z][a-z0-9]{1,11}\/\d{4}\/\d{2}\/[A-Za-z0-9._-]+$/;
const DATA = /^(\d{4})-(\d{2})-\d{2}$/;

const validar = (chave) => {
  if (typeof chave !== 'string' || !CHAVE.test(chave) || chave.split('/').some((p) => p === '..' || p === '.')) {
    throw new Error(`chave de bruto inválida: ${JSON.stringify(chave)}`);
  }
};

export const chaveBruto = (tribunal, dataPublicacao, idOrigem) => {
  const data = DATA.exec(dataPublicacao ?? '');
  if (!data) throw new Error(`chave de bruto inválida: data ${JSON.stringify(dataPublicacao)}`);
  const chave = `${tribunal}/${data[1]}/${data[2]}/${idOrigem}`;
  validar(chave);
  return chave;
};

export const criarArmazemDisco = (raiz) => ({
  async guardar(chave, conteudo) {
    validar(chave);
    const caminho = path.join(raiz, `${chave}.gz`);
    await mkdir(path.dirname(caminho), { recursive: true });
    await writeFile(caminho, gzipSync(Buffer.from(conteudo, 'utf8')));
    return caminho;
  },
  async ler(chave) {
    validar(chave);
    return gunzipSync(await readFile(path.join(raiz, `${chave}.gz`))).toString('utf8');
  },
});
```

- [x] **Step 4: Rodar e ver passar**

Run: o **comando de teste do Node**.
Expected: `# pass 15`, `# fail 0`.

- [x] **Step 5: Commit**

```bash
cd /var/www/html
git add docker/juris/src/armazem-bruto.js docker/juris/testes/armazem-bruto.test.js
git commit -o docker/juris -m "feat(juris): armazém de bruto em disco, compactado

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 4: API HTTP — `/vivo`, `/saude`, `/buscar`

**Files:**
- Create: `docker/juris/src/busca.js`, `docker/juris/src/servidor-app.js`
- Test: `docker/juris/testes/busca.test.js`, `docker/juris/testes/servidor.test.js`

**Interfaces:**
- Consumes: `tokenValido` (Task 1); `criarPool`, `aplicarSchema`, `garantirParticao`, `particoes`
  (Task 2); `poolTeste` (Task 2).
- Produces:
  - `validarBusca(corpo) → { consulta: { texto, tribunais, de, ate, julgouMerito, limite } } | { erro: string }`
  - `criarServidor({ pool, token }) → http.Server` com:
    - `GET /vivo` → 200 `{ ok: true }` **sem** token (healthcheck do Docker)
    - `GET /saude` → 200 `{ ok: true, db: true, pgvector, schema, particoes }` ou 503 `{ ok: false, db: false, erro }`
    - `POST /buscar` → 200 `{ resultados: [], total: 0, consulta, motor: 'f0-vazio' }` · 400 `{ erro }` · 413 `{ erro }`
    - sem token válido → 401 `{ erro }` · rota desconhecida → 404 `{ erro }`

- [x] **Step 1: Escrever o teste que falha — `docker/juris/testes/busca.test.js`**

```js
import assert from 'node:assert/strict';
import { test } from 'node:test';

import { validarBusca } from '../src/busca.js';

test('corpo mínimo ganha os padrões: mérito ligado, limite 20', () => {
  assert.deepEqual(validarBusca({ texto: '  dano moral voo  ' }), {
    consulta: { texto: 'dano moral voo', tribunais: [], de: null, ate: null, julgouMerito: true, limite: 20 },
  });
});

test('filtros completos passam intactos', () => {
  const { consulta } = validarBusca({
    texto: 'x',
    filtros: { tribunais: ['stj', 'tjsp'], de: '2024-01-01', ate: '2024-12-31', julgou_merito: false },
    limite: 50,
  });
  assert.deepEqual(consulta, {
    texto: 'x', tribunais: ['stj', 'tjsp'], de: '2024-01-01', ate: '2024-12-31', julgouMerito: false, limite: 50,
  });
});

test('modo filtros: texto vazio é permitido', () => {
  assert.equal(validarBusca({ filtros: { tribunais: ['stj'] } }).consulta.texto, '');
});

test('entradas inválidas devolvem erro legível, nunca exceção', () => {
  const casos = [
    [null, /objeto/],
    [[], /objeto/],
    [{ texto: 42 }, /texto/],
    [{ texto: 'a'.repeat(20001) }, /20000/],
    [{ filtros: [] }, /filtros/],
    [{ filtros: { tribunais: ["stj'--"] } }, /tribunais/],
    [{ filtros: { de: '01/01/2024' } }, /AAAA-MM-DD/],
    [{ filtros: { de: '2024-12-31', ate: '2024-01-01' } }, /maior/],
    [{ filtros: { julgou_merito: 'sim' } }, /booleano/],
    [{ limite: 0 }, /1 a 50/],
    [{ limite: 51 }, /1 a 50/],
    [{ limite: 2.5 }, /1 a 50/],
  ];
  for (const [corpo, msg] of casos) {
    const r = validarBusca(corpo);
    assert.match(r.erro ?? '', msg, JSON.stringify(corpo)?.slice(0, 60));
  }
});
```

- [x] **Step 2: Escrever o teste que falha — `docker/juris/testes/servidor.test.js`**

```js
import assert from 'node:assert/strict';
import { test } from 'node:test';

import { criarPool } from '../src/db.js';
import { aplicarSchema, garantirParticao } from '../src/schema.js';
import { criarServidor } from '../src/servidor-app.js';
import { poolTeste } from './_banco.js';

const TOKEN = 'b'.repeat(64);
const AUTH = { authorization: `Bearer ${TOKEN}` };

const comServidor = async (pool, fn) => {
  const srv = criarServidor({ pool, token: TOKEN });
  await new Promise((ok) => srv.listen(0, '127.0.0.1', ok));
  try {
    await fn(`http://127.0.0.1:${srv.address().port}`);
  } finally {
    await new Promise((ok) => srv.close(ok));
  }
};

test('/vivo responde sem token; o resto exige token', async () => {
  const pool = await poolTeste();
  try {
    await comServidor(pool, async (base) => {
      assert.equal((await fetch(`${base}/vivo`)).status, 200);
      assert.equal((await fetch(`${base}/saude`)).status, 401);
      assert.equal((await fetch(`${base}/buscar`, { method: 'POST', body: '{}' })).status, 401);
      assert.equal((await fetch(`${base}/saude`, { headers: { authorization: 'Bearer errado' } })).status, 401);
    });
  } finally {
    await pool.end();
  }
});

test('/saude com banco de pé: pgvector, schema e partições', async () => {
  const pool = await poolTeste();
  try {
    await aplicarSchema(pool);
    await garantirParticao(pool, 'stj');
    await comServidor(pool, async (base) => {
      const r = await fetch(`${base}/saude`, { headers: AUTH });
      assert.equal(r.status, 200);
      const corpo = await r.json();
      assert.equal(corpo.ok, true);
      assert.equal(corpo.db, true);
      assert.match(corpo.pgvector, /^0\.8\./);
      assert.equal(corpo.schema, true);
      assert.deepEqual(corpo.particoes, ['stj']);
    });
  } finally {
    await pool.end();
  }
});

test('/saude com banco fora do ar: 503 em segundos, servidor de pé', async () => {
  const morto = criarPool('postgres://juris:x@127.0.0.1:1/juris_test');
  try {
    await comServidor(morto, async (base) => {
      const inicio = Date.now();
      const r = await fetch(`${base}/saude`, { headers: AUTH });
      assert.equal(r.status, 503);
      assert.equal((await r.json()).db, false);
      assert.ok(Date.now() - inicio < 5000, 'não pode pendurar');
      assert.equal((await fetch(`${base}/vivo`)).status, 200);
    });
  } finally {
    await morto.end();
  }
});

test('/buscar: contrato válido devolve vazio com a consulta normalizada', async () => {
  const pool = await poolTeste();
  try {
    await comServidor(pool, async (base) => {
      const r = await fetch(`${base}/buscar`, {
        method: 'POST', headers: AUTH, body: JSON.stringify({ texto: 'dano moral', filtros: { tribunais: ['stj'] } }),
      });
      assert.equal(r.status, 200);
      assert.deepEqual(await r.json(), {
        resultados: [], total: 0, motor: 'f0-vazio',
        consulta: { texto: 'dano moral', tribunais: ['stj'], de: null, ate: null, julgouMerito: true, limite: 20 },
      });
    });
  } finally {
    await pool.end();
  }
});

test('/buscar: JSON quebrado 400, corpo gigante 413, contrato inválido 400 — e segue respondendo', async () => {
  const pool = await poolTeste();
  try {
    await comServidor(pool, async (base) => {
      const post = (body) => fetch(`${base}/buscar`, { method: 'POST', headers: AUTH, body });
      const quebrado = await post('{"texto":');
      assert.equal(quebrado.status, 400);
      assert.match((await quebrado.json()).erro, /JSON/);
      const gigante = await post(JSON.stringify({ texto: 'x'.repeat(70 * 1024) }));
      assert.equal(gigante.status, 413);
      const invalido = await post(JSON.stringify({ limite: 99 }));
      assert.equal(invalido.status, 400);
      assert.match((await invalido.json()).erro, /1 a 50/);
      assert.equal((await fetch(`${base}/vivo`)).status, 200);
    });
  } finally {
    await pool.end();
  }
});

test('rota desconhecida com token: 404', async () => {
  const pool = await poolTeste();
  try {
    await comServidor(pool, async (base) => {
      assert.equal((await fetch(`${base}/nada`, { headers: AUTH })).status, 404);
    });
  } finally {
    await pool.end();
  }
});
```

- [x] **Step 3: Rodar e ver falhar**

Run: o **comando de teste do Node**.
Expected: FAIL — `Cannot find module '/app/src/busca.js'`.

- [x] **Step 4: Implementar `docker/juris/src/busca.js`**

```js
/**
 * Contrato de `POST /buscar`. Devolve { consulta } normalizada ou { erro } legível — nunca lança,
 * porque entrada de cliente ruim é 400, não 500.
 */
const DATA = /^\d{4}-\d{2}-\d{2}$/;
const SLUG = /^[a-z][a-z0-9]{1,11}$/;
const TEXTO_MAX = 20000;

const ehObjeto = (v) => v !== null && typeof v === 'object' && !Array.isArray(v);

export const validarBusca = (corpo) => {
  if (!ehObjeto(corpo)) return { erro: 'corpo deve ser objeto JSON' };

  const texto = corpo.texto ?? '';
  if (typeof texto !== 'string' || texto.length > TEXTO_MAX) {
    return { erro: `texto deve ser string de até ${TEXTO_MAX} caracteres` };
  }

  const filtros = corpo.filtros ?? {};
  if (!ehObjeto(filtros)) return { erro: 'filtros deve ser objeto' };

  const tribunais = filtros.tribunais ?? [];
  if (!Array.isArray(tribunais) || !tribunais.every((t) => typeof t === 'string' && SLUG.test(t))) {
    return { erro: 'filtros.tribunais deve ser lista de slugs (ex.: ["stj","tjsp"])' };
  }

  for (const campo of ['de', 'ate']) {
    const valor = filtros[campo];
    if (valor !== undefined && !(typeof valor === 'string' && DATA.test(valor))) {
      return { erro: `filtros.${campo} deve ser AAAA-MM-DD` };
    }
  }
  if (filtros.de && filtros.ate && filtros.de > filtros.ate) {
    return { erro: 'filtros.de maior que filtros.ate' };
  }

  const julgouMerito = filtros.julgou_merito ?? true;
  if (typeof julgouMerito !== 'boolean') return { erro: 'filtros.julgou_merito deve ser booleano' };

  const limite = corpo.limite ?? 20;
  if (!Number.isInteger(limite) || limite < 1 || limite > 50) {
    return { erro: 'limite deve ser inteiro de 1 a 50' };
  }

  return {
    consulta: {
      texto: texto.trim(),
      tribunais,
      de: filtros.de ?? null,
      ate: filtros.ate ?? null,
      julgouMerito,
      limite,
    },
  };
};
```

- [x] **Step 5: Implementar `docker/juris/src/servidor-app.js`**

```js
import { createServer } from 'node:http';

import { tokenValido } from './auth.js';
import { validarBusca } from './busca.js';
import { particoes } from './schema.js';

/**
 * Rotas do nó. Fábrica sem porta fixa para os testes subirem em porta efêmera.
 * F0: `/buscar` valida o contrato e devolve vazio — o motor híbrido entra na F1.
 */
const LIMITE_CORPO = 64 * 1024;

const responder = (res, status, corpo) => {
  res.writeHead(status, { 'content-type': 'application/json; charset=utf-8' });
  res.end(JSON.stringify(corpo));
};

const lerCorpo = (req) =>
  new Promise((ok, falha) => {
    const partes = [];
    let tamanho = 0;
    let estourou = false;
    req.on('data', (pedaco) => {
      if (estourou) return;
      tamanho += pedaco.length;
      if (tamanho > LIMITE_CORPO) {
        estourou = true;
        falha(Object.assign(new Error('corpo acima de 64 KB'), { status: 413 }));
        return;
      }
      partes.push(pedaco);
    });
    req.on('end', () => {
      if (!estourou) ok(Buffer.concat(partes).toString('utf8'));
    });
    req.on('error', falha);
  });

const saude = async (pool) => {
  try {
    const ext = await pool.query("SELECT extversion FROM pg_extension WHERE extname = 'vector'");
    const tabela = await pool.query("SELECT to_regclass('public.decisoes') IS NOT NULL AS existe");
    return {
      status: 200,
      corpo: {
        ok: true,
        db: true,
        pgvector: ext.rows[0]?.extversion ?? null,
        schema: tabela.rows[0].existe,
        particoes: tabela.rows[0].existe ? await particoes(pool) : [],
      },
    };
  } catch (e) {
    return { status: 503, corpo: { ok: false, db: false, erro: e.code ?? e.message } };
  }
};

export const criarServidor = ({ pool, token }) =>
  createServer(async (req, res) => {
    try {
      const { pathname } = new URL(req.url, 'http://juris');

      if (req.method === 'GET' && pathname === '/vivo') return responder(res, 200, { ok: true });

      if (!tokenValido(req.headers.authorization, token)) {
        return responder(res, 401, { erro: 'token inválido' });
      }

      if (req.method === 'GET' && pathname === '/saude') {
        const { status, corpo } = await saude(pool);
        return responder(res, status, corpo);
      }

      if (req.method === 'POST' && pathname === '/buscar') {
        let corpo;
        try {
          corpo = JSON.parse(await lerCorpo(req));
        } catch (e) {
          if (e.status === 413) {
            responder(res, 413, { erro: e.message });
            req.resume();
            return undefined;
          }
          return responder(res, 400, { erro: 'JSON inválido' });
        }
        const validado = validarBusca(corpo);
        if (validado.erro) return responder(res, 400, { erro: validado.erro });
        return responder(res, 200, { resultados: [], total: 0, consulta: validado.consulta, motor: 'f0-vazio' });
      }

      return responder(res, 404, { erro: 'rota inexistente' });
    } catch (e) {
      console.error(JSON.stringify({ evento: 'falha-interna', erro: e.message }));
      if (!res.headersSent) responder(res, 500, { erro: 'falha interna' });
      return undefined;
    }
  });
```

- [x] **Step 6: Rodar e ver passar**

Run: o **comando de teste do Node**.
Expected: `# pass 25`, `# fail 0` (15 anteriores + 4 de busca + 6 de servidor).

- [x] **Step 7: Commit**

```bash
cd /var/www/html
git add docker/juris/src/busca.js docker/juris/src/servidor-app.js docker/juris/testes/busca.test.js docker/juris/testes/servidor.test.js
git commit -o docker/juris -m "feat(juris): API com /vivo, /saude e contrato de /buscar

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 5: Imagem, boot e serviço no ar

**Files:**
- Create: `docker/juris/Dockerfile`, `docker/juris/.dockerignore`, `docker/juris/src/servidor.js`
- Modify: `docker/juris/docker-compose.yml` (acrescentar `juris-api` e o volume `juris-bruto`)

**Interfaces:**
- Consumes: `lerConfig` (Task 1), `criarPool`/`aplicarSchema`/`garantirParticao`/`TRIBUNAIS_INICIAIS`
  (Task 2), `criarServidor` (Task 4).
- Produces: serviço `juris-api` na rede `postgres-internal`, porta 8080, alcançável como
  `http://juris-api:8080` a partir do `oficialdata-app-1`.

- [x] **Step 1: Implementar `docker/juris/src/servidor.js`**

```js
import { lerConfig } from './config.js';
import { criarPool } from './db.js';
import { aplicarSchema, garantirParticao, TRIBUNAIS_INICIAIS } from './schema.js';
import { criarServidor } from './servidor-app.js';

/**
 * Boot do nó: config → schema (com espera pelo banco) → partições iniciais → porta.
 * O banco sobe junto no compose e demora alguns segundos a aceitar conexão.
 */
const log = (evento, extra = {}) => console.log(JSON.stringify({ evento, ...extra }));
const dorme = (ms) => new Promise((ok) => setTimeout(ok, ms));

const config = lerConfig();
const pool = criarPool(config.dbUrl);

for (let tentativa = 1; ; tentativa++) {
  try {
    await aplicarSchema(pool);
    break;
  } catch (e) {
    if (tentativa >= 30) throw e;
    log('banco-indisponivel', { tentativa, erro: e.code ?? e.message });
    await dorme(2000);
  }
}
for (const tribunal of TRIBUNAIS_INICIAIS) await garantirParticao(pool, tribunal);

criarServidor({ pool, token: config.token }).listen(config.porta, () =>
  log('juris-api-no-ar', { porta: config.porta, particoes: TRIBUNAIS_INICIAIS.length }),
);
```

- [x] **Step 2: Criar `docker/juris/Dockerfile` e `.dockerignore`**

```dockerfile
# API do nó de jurisprudência — spec: docs/produtos/jurisprudencia/README.md
FROM node:22-bookworm-slim

ENV NODE_ENV=production \
    TZ=America/Sao_Paulo

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --omit=dev --no-audit --no-fund
COPY sql ./sql
COPY src ./src

USER node
EXPOSE 8080
CMD ["node", "src/servidor.js"]
```

`docker/juris/.dockerignore`:

```
node_modules
testes
.env
```

- [x] **Step 3: Acrescentar `juris-api` ao `docker/juris/docker-compose.yml`**

Inserir no bloco `services:`, depois de `juris-db`:

```yaml
  juris-api:
    build: .
    # SUBA ESTE NÚMERO A CADA BUILD — mesma regra do rpa no compose da raiz.
    image: oficialdata-juris:0.1.0
    restart: unless-stopped
    environment:
      JURIS_DB_URL: postgres://juris:${JURIS_DB_SENHA}@juris-db:5432/juris
      JURIS_API_TOKEN: ${JURIS_API_TOKEN:?defina JURIS_API_TOKEN em docker/juris/.env}
      JURIS_PORTA: "8080"
      JURIS_BRUTO_DIR: /dados/bruto
      TZ: America/Sao_Paulo
    volumes:
      - juris-bruto:/dados/bruto
    networks:
      - postgres-internal
    depends_on:
      - juris-db
    healthcheck:
      test: ["CMD", "node", "-e", "fetch('http://127.0.0.1:8080/vivo').then(r=>process.exit(r.ok?0:1)).catch(()=>process.exit(1))"]
      interval: 30s
      timeout: 5s
      retries: 3
    deploy:
      resources:
        limits:
          cpus: "0.5"
          memory: 256m
```

E no bloco `volumes:` do fim, acrescentar `juris-bruto: {}` abaixo de `juris-db: {}`.

- [x] **Step 4: Construir, subir e conferir o boot**

```bash
cd /var/www/html/docker/juris && docker compose build juris-api && docker compose up -d juris-api && sleep 10
docker compose logs juris-api | tail -3
docker inspect oficialdata-juris-juris-api-1 --format '{{.State.Health.Status}}'
```

Expected: log com `"evento":"juris-api-no-ar","porta":8080,"particoes":7`; health `healthy` (se ainda
`starting`, esperar 30 s e repetir).

- [x] **Step 5: Smoke a partir do container da aplicação (a rede é a prova)**

```bash
docker exec oficialdata-app-1 curl -s -o /dev/null -w '%{http_code}\n' http://juris-api:8080/saude
T=$(grep '^JURIS_API_TOKEN=' /var/www/html/docker/juris/.env | cut -d= -f2)
docker exec oficialdata-app-1 curl -s -H "Authorization: Bearer $T" http://juris-api:8080/saude
```

Expected: `401`, depois JSON com `"ok":true`, `"pgvector":"0.8.x"`, `"schema":true` e
`"particoes":["stf","stj","tjmg","tjpr","tjrj","tjrs","tjsp"]`.

- [x] **Step 6: Commit**

```bash
cd /var/www/html
git add docker/juris/Dockerfile docker/juris/.dockerignore docker/juris/src/servidor.js docker/juris/docker-compose.yml
git commit -o docker/juris -m "feat(juris): imagem e boot da API, serviço no ar na rede interna

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 6: Cliente Laravel e `juris:saude`

**Files:**
- Create: `config/juris.php`, `app/Services/Juris/JurisClient.php`, `app/Services/Juris/JurisIndisponivel.php`,
  `app/Console/Commands/JurisSaude.php`
- Test: `tests/Feature/Juris/JurisClientTest.php`
- Modify: `/var/www/html/.env` (anexar 3 linhas)

**Interfaces:**
- Consumes: contrato HTTP da Task 4.
- Produces: `JurisClient::saude(): array` (devolve o corpo em 200 **e** em 503);
  `JurisClient::buscar(string $texto, array $filtros = [], int $limite = 20): array`;
  `JurisIndisponivel extends \RuntimeException` (sem config, sem conexão, 401, 5xx exceto o 503 da
  saúde); `\InvalidArgumentException` com a mensagem do nó em 400/413. Comando `juris:saude` (exit 0
  só com `ok: true`).

- [x] **Step 1: Escrever o teste que falha — `tests/Feature/Juris/JurisClientTest.php`**

```php
<?php

use App\Services\Juris\JurisClient;
use App\Services\Juris\JurisIndisponivel;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'juris.base_url' => 'http://juris-api:8080',
        'juris.token' => 'segredo-de-teste',
        'juris.timeout' => 5,
    ]);
});

it('manda o token e devolve a saúde', function () {
    Http::fake(['juris-api:8080/saude' => Http::response(['ok' => true, 'db' => true], 200)]);

    expect(app(JurisClient::class)->saude())->toBe(['ok' => true, 'db' => true]);
    Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer segredo-de-teste'));
});

it('devolve o corpo do 503 da saúde em vez de estourar', function () {
    Http::fake(['*' => Http::response(['ok' => false, 'db' => false, 'erro' => 'ECONNREFUSED'], 503)]);

    expect(app(JurisClient::class)->saude())->toMatchArray(['ok' => false, 'db' => false]);
});

it('sem base_url ou token recusa sem chamar ninguém', function (string $chave) {
    config([$chave => '']);
    Http::fake();

    expect(fn () => app(JurisClient::class)->saude())->toThrow(JurisIndisponivel::class);
    Http::assertNothingSent();
})->with(['juris.base_url', 'juris.token']);

it('manda filtros vazios como objeto JSON, nunca como lista', function () {
    Http::fake(['*' => Http::response(['resultados' => [], 'total' => 0], 200)]);

    app(JurisClient::class)->buscar('dano moral');

    Http::assertSent(fn ($r) => str_contains($r->body(), '"filtros":{}')
        && ! str_contains($r->body(), '"filtros":[]'));
});

it('400 do nó vira InvalidArgumentException com a mensagem dele', function () {
    Http::fake(['*' => Http::response(['erro' => 'limite deve ser inteiro de 1 a 50'], 400)]);

    expect(fn () => app(JurisClient::class)->buscar('x', [], 99))
        ->toThrow(InvalidArgumentException::class, 'limite deve ser inteiro de 1 a 50');
});

it('401, 500 e conexão recusada viram JurisIndisponivel', function ($resposta) {
    Http::fake(['*' => $resposta]);

    expect(fn () => app(JurisClient::class)->buscar('x'))->toThrow(JurisIndisponivel::class);
})->with([
    'token recusado' => fn () => Http::response(['erro' => 'token inválido'], 401),
    'falha interna' => fn () => Http::response(['erro' => 'falha interna'], 500),
    'sem conexão' => fn () => Http::failedConnection(),
]);

it('juris:saude sai 0 com o nó saudável e 1 sem ele', function () {
    Http::fake(['*' => Http::response(['ok' => true, 'db' => true, 'pgvector' => '0.8.6'], 200)]);
    $this->artisan('juris:saude')->expectsOutputToContain('0.8.6')->assertExitCode(0);

    config(['juris.base_url' => '']);
    $this->artisan('juris:saude')->assertExitCode(1);
});
```

- [x] **Step 2: Rodar e ver falhar**

Run: `docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Juris'`
Expected: FAIL — `Class "App\Services\Juris\JurisClient" not found`.

- [x] **Step 3: Criar `config/juris.php`**

```php
<?php

/**
 * Nó de jurisprudência (banco `juris` + API de busca).
 *
 * Spec: docs/produtos/jurisprudencia/README.md · Plano da F0: docs/produtos/jurisprudencia/plano-f0.md
 *
 * Na F0 o nó roda provisoriamente na VPS, na rede `postgres-internal` (`http://juris-api:8080`).
 * Mudar para a máquina dedicada = trocar JURIS_BASE_URL, nada mais.
 */
return [
    'base_url' => env('JURIS_BASE_URL'),
    'token' => env('JURIS_API_TOKEN'),
    'timeout' => (int) env('JURIS_TIMEOUT', 10),
];
```

- [x] **Step 4: Criar `app/Services/Juris/JurisIndisponivel.php`**

```php
<?php

namespace App\Services\Juris;

use RuntimeException;

/** O nó de jurisprudência não pôde responder: sem configuração, sem conexão, token recusado ou 5xx. */
class JurisIndisponivel extends RuntimeException {}
```

- [x] **Step 5: Criar `app/Services/Juris/JurisClient.php`**

```php
<?php

namespace App\Services\Juris;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * Cliente do nó de jurisprudência. Contrato das rotas: docker/juris/src/servidor-app.js.
 *
 * Indisponibilidade (config ausente, rede, 401, 5xx) é JurisIndisponivel; pedido mal formado (400/413)
 * é InvalidArgumentException com a mensagem do nó — são falhas de natureza diferente para quem chama.
 */
class JurisClient
{
    public function saude(): array
    {
        $resposta = $this->requisitar('get', '/saude');

        // 503 da saúde é RESPOSTA ("banco fora"), não falha de transporte: o corpo diz o que caiu.
        if ($resposta->status() === 503) {
            return $resposta->json() ?? ['ok' => false];
        }

        return $this->interpretar($resposta);
    }

    public function buscar(string $texto, array $filtros = [], int $limite = 20): array
    {
        // (object): array vazio do PHP serializa como lista `[]`, e o contrato exige objeto.
        return $this->interpretar($this->requisitar('post', '/buscar', [
            'texto' => $texto,
            'filtros' => (object) $filtros,
            'limite' => $limite,
        ]));
    }

    private function requisitar(string $metodo, string $rota, array $corpo = []): Response
    {
        $base = trim((string) config('juris.base_url'));
        $token = trim((string) config('juris.token'));

        if ($base === '' || $token === '') {
            throw new JurisIndisponivel('JURIS_BASE_URL ou JURIS_API_TOKEN não configurados');
        }

        try {
            return Http::baseUrl($base)
                ->withToken($token)
                ->acceptJson()
                ->timeout((int) config('juris.timeout', 10))
                ->{$metodo}($rota, $corpo);
        } catch (ConnectionException $e) {
            throw new JurisIndisponivel("nó juris inalcançável: {$e->getMessage()}", previous: $e);
        }
    }

    private function interpretar(Response $resposta): array
    {
        if ($resposta->status() === 401 || $resposta->serverError()) {
            throw new JurisIndisponivel("nó juris respondeu HTTP {$resposta->status()}");
        }

        if ($resposta->failed()) {
            throw new InvalidArgumentException((string) ($resposta->json('erro') ?? "HTTP {$resposta->status()}"));
        }

        return $resposta->json() ?? [];
    }
}
```

- [x] **Step 6: Criar `app/Console/Commands/JurisSaude.php`**

```php
<?php

namespace App\Console\Commands;

use App\Services\Juris\JurisClient;
use App\Services\Juris\JurisIndisponivel;
use Illuminate\Console\Command;

class JurisSaude extends Command
{
    protected $signature = 'juris:saude';

    protected $description = 'Confere se o nó de jurisprudência responde (banco, pgvector, schema, partições)';

    public function handle(JurisClient $cliente): int
    {
        try {
            $saude = $cliente->saude();
        } catch (JurisIndisponivel $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line(json_encode($saude, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return ($saude['ok'] ?? false) ? self::SUCCESS : self::FAILURE;
    }
}
```

- [x] **Step 7: Rodar e ver passar; Pint**

Run:
```bash
docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Juris'
docker exec oficialdata-app-test-1 sh -c './vendor/bin/pint config/juris.php app/Services/Juris app/Console/Commands/JurisSaude.php tests/Feature/Juris'
```
Expected: `Tests: 10 passed` (1 + 1 + 2 + 1 + 1 + 3 + 1); Pint sem alteração pendente (se alterar, rodar
Pest de novo).

- [x] **Step 8: Ligar em produção — `.env`, `config:cache`, reinício do worker**

```bash
cd /var/www/html
grep -q '^JURIS_' .env && echo "JÁ EXISTE JURIS_ no .env — conferir antes de anexar" || \
printf '\n# Nó de jurisprudência (F0 provisória na VPS) — docs/produtos/jurisprudencia/plano-f0.md\nJURIS_BASE_URL=http://juris-api:8080\nJURIS_API_TOKEN=%s\nJURIS_TIMEOUT=10\n' \
  "$(grep '^JURIS_API_TOKEN=' docker/juris/.env | cut -d= -f2)" >> .env
stat -c '%U:%G %a' .env
for c in oficialdata-app-1 oficialdata-worker-1 oficialdata-worker-2 oficialdata-worker-3 oficialdata-scheduler-1; do
  docker exec -u www-data -e HOME=/tmp $c php artisan config:cache >/dev/null && echo "$c ok"; done
docker top oficialdata-worker-1 -eo pid,etimes,cmd | grep queue:work
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan queue:restart
sleep 15; docker top oficialdata-worker-1 -eo pid,etimes,cmd | grep queue:work
```

Expected: `root:www-data 640`; 5× `ok`; o PID do `queue:work` **muda** depois do `queue:restart`. Se não
mudar: `docker restart oficialdata-worker-1 oficialdata-worker-2 oficialdata-worker-3`.

- [x] **Step 9: Prova de ponta a ponta**

Run: `docker exec -u www-data oficialdata-app-1 php artisan juris:saude; echo "exit=$?"`
Expected: JSON com `"ok": true`, `"pgvector": "0.8.x"`, as 7 partições, e `exit=0`.

- [x] **Step 10: Commit**

```bash
cd /var/www/html
git add config/juris.php app/Services/Juris app/Console/Commands/JurisSaude.php tests/Feature/Juris
git commit -o config/juris.php app/Services/Juris app/Console/Commands/JurisSaude.php tests/Feature/Juris \
  -m "feat(juris): cliente Laravel do nó e comando juris:saude

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 7: Registrar

**Files:**
- Modify: `docs/produtos/jurisprudencia/README.md` (tabela *Fases*, *Log*, frontmatter)
- Modify: `docs/produtos/jurisprudencia/plano-f0.md` (frontmatter `status: concluido`)
- Modify: `docs/backlog.md` (1 linha)

- [x] **Step 1: Atualizar a spec**

No `README.md` da jurisprudência: frontmatter `status: em-andamento`, `atualizado:` com a data do dia;
linha **F0** da tabela *Fases* com status `concluido (provisória na VPS; B2 e máquina dedicada pendentes)`;
no *Log*, uma linha: `- AAAA-MM-DD — F0 no ar provisoriamente na VPS: banco juris (pgvector 0.8.x, 7
partições), API /vivo /saude /buscar (vazio), cliente Laravel + juris:saude. Plano: plano-f0.md.`

- [x] **Step 2: Backlog (1 linha) e plano concluído**

Anexar em `docs/backlog.md`:
`- AAAA-MM-DD — Jurisprudência F0 no ar (provisória na VPS). Próximo: plano da F1 (coleta + indexação do STJ); pendentes: chaves B2 e máquina dedicada ([spec](produtos/jurisprudencia/README.md)).`

No `plano-f0.md`, frontmatter `status: concluido`.

- [x] **Step 3: Commit**

```bash
cd /var/www/html
git add docs/produtos/jurisprudencia
git commit -o docs/produtos/jurisprudencia -m "docs(jurisprudencia): F0 concluída

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

O `docs/backlog.md` costuma ter edição de outra sessão: commitar a linha pelo índice temporário (memória
`feedback_commit_parcial_indice_temporario`), nunca com `commit -o docs/backlog.md` se houver hunk alheio.

---

## Fora da F0 (com gatilho)

| Item | Gatilho | O que fazer |
|---|---|---|
| Backend B2 do armazém de bruto | O usuário adicionar as chaves do bucket | Implementar `criarArmazemB2({ endpoint, bucket, keyId, chave })` com a MESMA interface `{ guardar, ler }` da Task 3 (API S3-compatível do B2), escolher o backend por env no boot, teste com bucket de teste. Plano curto próprio |
| ~~Máquina dedicada~~ ✅ 2026-09-27 | — | Feito na Hetzner (arm64): `docker-compose.no-dedicado.yml` (API em 127.0.0.1:8080) + `juris-tunel.service` na VPS BR (escuta 172.18.0.1:18080, usuário `tunel` com `permitopen`). SSH da Hetzner só por chave (`/root/.ssh/juris_hetzner`), firewall só com SSH. Operar lá: `ssh -i /root/.ssh/juris_hetzner root@178.104.14.138`, código em `/opt/juris` |
| Nó na VPS Hetzner (8 GB RAM, 100 GB disco, provavelmente arm64 — hoje o rollback da migração de 2026-09-06) | Decidir montar cluster (nó de banco/índice separado dos coletores) | Serve para STJ só-ementa (~52 GB); não comporta STJ com voto (~85 GB) nem TJs (400–600 GB), e o HNSW grande não cabe em 8 GB de RAM. arm64 roda pgvector e Node, mas **não** o Google Chrome: coletor com navegador (TJSP, TJMG, TJRJ) continua em amd64. Confirmar `hostname`/`uname -m` antes, e que o rollback não é mais necessário |
| Índice HNSW | Carga da F1 | `CREATE INDEX ... USING hnsw (embedding halfvec_cosine_ops)` depois da carga, não antes |
