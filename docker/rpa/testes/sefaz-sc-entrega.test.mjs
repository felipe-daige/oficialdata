import test from 'node:test';import assert from 'node:assert/strict';import { createHash } from 'node:crypto';
import { recuperarEntregaSc } from '../src/sefaz-sc/entrega.mjs';
const p = { documento: '63112970000107', pedido_id: '71725260-d1e3-5a11-b2a7-2e64bb41ec2b', responsavel_id: '42' };
const pdf = Buffer.from('%PDF-local'), hash = createHash('sha256').update(pdf).digest('hex');
const ler = async path => path.endsWith('/reserva.json') ? JSON.stringify(p) : path.endsWith('/original.pdf') ? pdf : JSON.stringify({ sha256: hash, proveniencia: 'REUSO_ARTEFATO_REAL_PREEXISTENTE' });
test('SC entrega local confere dono UUID alvo e bytes sem executar emissor ou solver', async () => {
 const r = await recuperarEntregaSc('/estado/sefaz-sc-api/atos', p, { ler });assert.equal(r.estado, 'SUCESSO');assert.equal(r.emissao_nova, false);
 for (const q of [{ ...p, responsavel_id: '43' }, { ...p, documento: '44230464000160' }, { ...p, pedido_id: 'arbitrario' }]) assert.equal((await recuperarEntregaSc('/estado/sefaz-sc-api/atos', q, { ler })).estado, 'FALHA');
});
test('SC arquivo corrompido e base arbitrária são recusados sem acesso à origem', async () => {
 const f = async path => path.endsWith('/original.pdf') ? Buffer.from('erro') : ler(path);
 assert.equal((await recuperarEntregaSc('/estado/sefaz-sc-api/atos', p, { ler: f })).estado, 'FALHA');
 assert.equal((await recuperarEntregaSc('/tmp/fora-do-escopo', p, { ler: () => assert.fail() })).estado, 'FALHA');
});
