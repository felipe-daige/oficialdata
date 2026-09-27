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

test('guarda do banco de teste confere o banco CONECTADO, não o texto da URL', async () => {
  const original = process.env.JURIS_DB_URL_TESTE;
  // Aponta para o banco de manutenção `postgres` (vazio): se a guarda falhar, o estrago é inócuo.
  process.env.JURIS_DB_URL_TESTE = original.replace(/\/juris_test$/, '/postgres?application_name=/juris_test');
  try {
    await assert.rejects(poolTeste(), /juris_test/);
  } finally {
    process.env.JURIS_DB_URL_TESTE = original;
  }
});
