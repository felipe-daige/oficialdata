import test from 'node:test';import assert from 'node:assert/strict';
import { criarClassificadorSc } from '../src/sefaz-sc/classificador.mjs';
const dados = { imagem: 'aW1hZ2Vt', instrucao: 'Selecione os semáforos', n: 16, documento: '63112970000107', cookies: 'PROIBIDO' };
test('SC GridTask exige autorização, reserva antes da compra, não envia identidade/cookies e limita duas tarefas', async () => {
 assert.throws(() => criarClassificadorSc({ chave: 'CHAVE_NAO_REAL_LOCAL' }));let ultimo, n = 0;const pedidos = [];
 const f = criarClassificadorSc({ chave: 'CHAVE_NAO_REAL_LOCAL', autorizado: true, dormir: async () => {},
  fetchImpl: async (url, opts) => { const p = JSON.parse(opts.body);pedidos.push(p);if (url.endsWith('/createTask')) { assert.equal(ultimo, 'GRID_RESERVADA');return { ok: true, json: async () => ({ taskId: ++n }) }; }return { ok: true, json: async () => ({ status: 'ready', cost: '0.0012', solution: { click: [2, 6] } }) }; } });
 const registrar = async t => { ultimo = t; };
 const a = await f(dados, registrar), b = await f(dados, registrar);assert.deepEqual(a.indices, [2, 6]);assert.equal(b.custo_usd, .0024);
 assert.equal(pedidos[0].task.rows, 4);assert.equal(pedidos[0].task.type, 'GridTask');
 assert.ok(!JSON.stringify(pedidos).includes(dados.documento));assert.ok(!JSON.stringify(pedidos).includes('PROIBIDO'));
 await assert.rejects(f(dados, registrar));assert.equal(n, 2);
});
test('SC GridTask falha de checkpoint não compra; timeout de criação não repete createTask', async () => {
 let n = 0;const f = criarClassificadorSc({ chave: 'CHAVE_NAO_REAL_LOCAL', autorizado: true, fetchImpl: async () => { n++;throw Error('rede'); } });
 await assert.rejects(f(dados, async () => { throw Error('disco'); }));assert.equal(n, 0);
 await assert.rejects(f(dados, async () => {}));assert.equal(n, 1);assert.equal(f.resumo().custo_usd, null);
 await assert.rejects(f(dados, async () => {}));assert.equal(n, 1);
});
test('SC ausência explícita de imagens é distinta de resultado sem solução', async () => {
 const f = criarClassificadorSc({ chave: 'CHAVE_NAO_REAL_LOCAL', autorizado: true, dormir: async () => {}, fetchImpl: async u => ({ ok: true,
  json: async () => u.endsWith('/createTask') ? { taskId: 1 } : { status: 'ready', cost: '0.006', solution: { click: 'No_matching_images' } } }) });
 assert.equal((await f(dados, async () => {})).estado, 'SEM_IMAGENS_CORRESPONDENTES');
});
