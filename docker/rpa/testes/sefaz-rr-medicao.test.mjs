import test from 'node:test';import assert from 'node:assert/strict';import { EventEmitter } from 'node:events';
import { conferirPedidoRr, vigiarRr, EVENTOS_RR, ENTRADA_RR } from '../src/sefaz-rr/medicao.mjs';
const doc = '63112970000107';
const corpo = (evento, alvo = doc) => new URLSearchParams({ vDMNTIPODOCUMENTOCONTRIBUINTE: '3', vCONTRIBUINTEDOCUMENTO: alvo,
 cfield: 'abc12', GXState: JSON.stringify({ _EventName: evento }) }).toString();
test('RR confere identidade, campos únicos e evento, separando preparação e emissão', () => {
 assert.equal(conferirPedidoRr(ENTRADA_RR, 'POST', corpo(EVENTOS_RR.tipo, ''), doc).emissor, false);
 assert.equal(conferirPedidoRr(ENTRADA_RR, 'POST', corpo(EVENTOS_RR.confirmar), doc).emissor, true);
 assert.equal(conferirPedidoRr(ENTRADA_RR + '?' + 'a'.repeat(32) + ',gx-no-cache', 'POST', corpo(EVENTOS_RR.tipo, ''), doc).emissor, false);
 assert.equal(conferirPedidoRr(ENTRADA_RR + '?' + 'a'.repeat(32) + ',gx-no-cache=1793820000000', 'POST', corpo(EVENTOS_RR.tipo, ''), doc).emissor, false);
 assert.throws(() => conferirPedidoRr(ENTRADA_RR + '?outra=1', 'POST', corpo(EVENTOS_RR.tipo, ''), doc));
 for (const c of [corpo(EVENTOS_RR.confirmar, '44230464000160'), corpo('ENTER'), corpo(EVENTOS_RR.documento) + '&GXState={}']) assert.throws(() => conferirPedidoRr(ENTRADA_RR, 'POST', c, doc));
});
async function fixture(t, emitir = true, falha = false) {
 const cdp = new EventEmitter(), comandos = [], reservas = [];cdp.send = async (m, d) => { comandos.push([m, d]);return {}; };cdp.detach = async () => {};
 const page = { target: () => ({ createCDPSession: async () => cdp }), browserContext: () => ({ cookies: async () => [] }), close: async () => {} };
 const g = await vigiarRr(page, { documento: doc, emitir, privado: async () => {}, reservar: async d => { if (falha) throw Error('disco');reservas.push(d); } });t.after(() => g.fechar());
 return { g, reservas, comandos, evento: async (ev, i = 1) => { cdp.emit('Fetch.requestPaused', { requestId: String(i), request: { url: ENTRADA_RR, method: 'POST', postData: corpo(ev) } });await g.drenar(); } };
}
test('RR reserva antes de transmitir e impede segundo Confirmar', async t => {
 const f = await fixture(t);await f.evento(EVENTOS_RR.confirmar);assert.equal(f.reservas.length, 1);
 await f.evento(EVENTOS_RR.confirmar, 2);assert.equal(f.reservas.length, 1);assert.ok(f.comandos.some(([m, d]) => m === 'Fetch.failRequest' && d.requestId === '2'));
});
test('RR falha de checkpoint, emissão desarmada e diálogo antes de Confirmar não transmitem', async t => {
 for (const [emitir, falha, evento] of [[true, true, EVENTOS_RR.confirmar], [false, false, EVENTOS_RR.confirmar], [true, false, EVENTOS_RR.dialogo]]) {
  const f = await fixture(t, emitir, falha);await f.evento(evento);assert.equal(f.reservas.length, 0);assert.ok(f.comandos.some(([m]) => m === 'Fetch.failRequest'));
 }
});
test('RR atualização ERFR só é permitida após refresh POST na resposta da validação pareada', async t => {
 const cdp = new EventEmitter(), comandos = [], reservas = [];
 cdp.send = async (m, d) => { comandos.push([m, d]);return m === 'Fetch.getResponseBody' ? { body: '{"gxCommands":[{"refresh":"POST"}]}', base64Encoded: false } : {}; };cdp.detach = async () => {};
 const g = await vigiarRr({ target: () => ({ createCDPSession: async () => cdp }), browserContext: () => ({ cookies: async () => [] }), close: async () => {} },
  { documento: doc, privado: async () => {}, reservar: async d => reservas.push(d) });t.after(() => g.fechar());
 const request = { url: ENTRADA_RR, method: 'POST', postData: corpo(EVENTOS_RR.documento) };
 cdp.emit('Fetch.requestPaused', { requestId: 'doc', request });await g.drenar();
 cdp.emit('Fetch.requestPaused', { requestId: 'doc', request, responseStatusCode: 200 });await g.drenar();
 for (const id of ['refresh1', 'refresh2']) { cdp.emit('Fetch.requestPaused', { requestId: id, request: { ...request, postData: corpo(EVENTOS_RR.atualizar) } });await g.drenar(); }
 assert.deepEqual(reservas.map(d => d.evento), [EVENTOS_RR.documento, EVENTOS_RR.atualizar]);
 assert.ok(comandos.some(([m, d]) => m === 'Fetch.failRequest' && d.requestId === 'refresh2'));
 const f = await fixture(t);await f.evento(EVENTOS_RR.atualizar);assert.equal(f.reservas.length, 0);
});
