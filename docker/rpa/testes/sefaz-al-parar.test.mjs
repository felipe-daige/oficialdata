import test from 'node:test';import assert from 'node:assert/strict';
import { pararAl } from '../src/sefaz-al/parar.mjs';
const p = { pid: 123, inicio_ticks: '456', arquivo: '/estado/sefaz-al-api/releases/12345678901234567890/src/sefaz-estaduais/servidor.mjs' };
const ler = async n => n.endsWith('atendente-processo.json') ? JSON.stringify(p) : n.endsWith('cmdline') ? 'node\0' + p.arquivo + '\0' : '123 (node) S ' + Array(18).fill('0').join(' ') + ' 456';
test('AL parada verifica PID início e caminho antes de sinalizar, travas liberadas', async () => {
 const sinais = [], soltos = [];
 await pararAl({ ler, listar: async () => [], travar: async n => async () => soltos.push(n), sinalizar: (...a) => sinais.push(a) });
 assert.deepEqual(sinais, [[123, 'SIGTERM']]);assert.equal(soltos.length, 1);
});
test('AL parada recusa PID reutilizado ou operação ativa sem sinalizar', async () => {
 const base = { ler, listar: async () => [], sinalizar: () => assert.fail() };
 await assert.rejects(pararAl({ ...base, ler: async n => n.endsWith('cmdline') ? 'outro-processo' : ler(n) }), /DIVERGENTE/);
 await assert.rejects(pararAl({ ...base, travar: async () => { throw Error('OCUPADO'); } }), /OCUPADO/);
});
