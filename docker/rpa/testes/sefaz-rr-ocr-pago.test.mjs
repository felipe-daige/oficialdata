import test from 'node:test';import assert from 'node:assert/strict';
import { criarOcrPagoRr } from '../src/sefaz-rr/ocr-pago.mjs';
const imagem = Buffer.alloc(24);imagem.set(Buffer.from('89504e470d0a1a0a', 'hex'));imagem.writeUInt32BE(140, 16);imagem.writeUInt32BE(39, 20);
test('RR OCR pago reserva antes da única compra e envia somente a imagem', async () => {
 assert.throws(() => criarOcrPagoRr({ chave: 'CHAVE_LOCAL_SEM_VALOR' }));let etapa, n = 0;const pedidos = [];
 const ler = criarOcrPagoRr({ chave: 'CHAVE_LOCAL_SEM_VALOR', autorizado: true, dormir: async () => {}, fetchImpl: async (url, o) => {
  const p = JSON.parse(o.body);pedidos.push(p);if (url.endsWith('/createTask')) { assert.equal(etapa, 'OCR_PAGO_RESERVADA');n++;return { ok: true, json: async () => ({ taskId: 1 }) }; }
  return { ok: true, json: async () => ({ status: 'ready', cost: '0.0005', solution: { text: 'SPADE' } }) };
 } });
 const r = await ler(imagem, async t => { etapa = t; });assert.equal(r.texto, 'spade');assert.equal(r.custo_usd, '0.0005');assert.equal(r.custo_externo_reais, null);
 assert.deepEqual(Object.keys(pedidos[0].task).sort(), ['body', 'case', 'maxLength', 'minLength', 'numeric', 'type']);
 assert.equal(pedidos[0].task.body, imagem.toString('base64'));await assert.rejects(ler(imagem, async () => {}));assert.equal(n, 1);
});
test('RR OCR pago falha de checkpoint não compra e timeout não repete tarefa', async () => {
 let n = 0;const opts = { chave: 'CHAVE_LOCAL_SEM_VALOR', autorizado: true, fetchImpl: async () => { n++;throw Error('rede'); } };
 await assert.rejects(criarOcrPagoRr(opts)(imagem, async () => { throw Error('disco'); }));assert.equal(n, 0);
 const ler = criarOcrPagoRr(opts);await assert.rejects(ler(imagem, async () => {}));await assert.rejects(ler(imagem, async () => {}));assert.equal(n, 1);
});
test('RR OCR pago mantém custo desconhecido e rejeita solução com caracteres extras', async () => {
 const ler = criarOcrPagoRr({ chave: 'CHAVE_LOCAL_SEM_VALOR', autorizado: true, dormir: async () => {}, fetchImpl: async u => ({ ok: true,
  json: async () => u.endsWith('/createTask') ? { taskId: 1 } : { status: 'ready', solution: { text: 'ssn=' } } }) });
 const r = await ler(imagem, async () => {});assert.equal(r.estado, 'OCR_SEM_CONSENSO');assert.equal(r.custo_usd, null);
});
