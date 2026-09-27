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

test('banco derruba conexão ociosa: processo não morre e /saude segue respondendo', async () => {
  const pool = await poolTeste();
  await aplicarSchema(pool);
  const alvo = criarPool(`${process.env.JURIS_DB_URL_TESTE}?application_name=juris_ocioso`);
  try {
    await comServidor(alvo, async (base) => {
      assert.equal((await fetch(`${base}/saude`, { headers: AUTH })).status, 200);
      await pool.query("SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE application_name = 'juris_ocioso'");
      await new Promise((ok) => setTimeout(ok, 300));
      assert.equal((await fetch(`${base}/vivo`)).status, 200);
      assert.equal((await fetch(`${base}/saude`, { headers: AUTH })).status, 200);
    });
  } finally {
    await alvo.end();
    await pool.end();
  }
});
