import test from 'node:test';import assert from 'node:assert/strict';import { EventEmitter } from 'node:events';
import { conferirConsultaSc, conferirEmissaoSc, vigiarSc, ENTRADA_SC, CAMPO_DOCUMENTO_SC, CAMPO_TIPO_SC, EVENTO_BUSCAR_SC, EVENTO_GERAR_SC } from '../src/sefaz-sc/medicao.mjs';
const doc = '63112970000107';
const dados = () => new URLSearchParams({ [CAMPO_DOCUMENTO_SC]: '63.112.970/0001-07', [CAMPO_TIPO_SC]: '2', __EVENTTARGET: EVENTO_BUSCAR_SC, __VIEWSTATE: 'OPACO_LOCAL', __EVENTVALIDATION: 'OPACO_LOCAL', 'g-recaptcha-response': 'TOKEN_LOCAL_DE_VINTE_CARACTERES' });
test('SC só aceita CNPJ e eventoBuscar nativos pareados, token e WebForms presentes', () => {
  conferirConsultaSc(dados().toString(), doc);
  for (const [k, v] of [[CAMPO_DOCUMENTO_SC, '44230464000160'], [CAMPO_TIPO_SC, '3'], ['__EVENTTARGET', 'OUTRA_OPERACAO'], ['g-recaptcha-response', '']]) {
    const d = dados();d.set(k, v);assert.throws(() => conferirConsultaSc(d.toString(), doc));
  }
  const d = dados();d.append(CAMPO_DOCUMENTO_SC, doc);assert.throws(() => conferirConsultaSc(d.toString(), doc));
});
test('SC emissão subsequente exige evento único e WebForms da mesma página', () => {
 const p = new URLSearchParams({ __EVENTTARGET: EVENTO_GERAR_SC, __EVENTARGUMENT: '', __VIEWSTATE: 'ATUAL', __EVENTVALIDATION: 'ATUAL' });
 conferirEmissaoSc(p.toString());p.append('__EVENTTARGET', EVENTO_GERAR_SC);assert.throws(() => conferirEmissaoSc(p.toString()));
 p.delete('__EVENTTARGET');p.set('__EVENTTARGET', EVENTO_BUSCAR_SC);assert.throws(() => conferirEmissaoSc(p.toString()));
  p.set('__EVENTTARGET', EVENTO_GERAR_SC);p.set(CAMPO_DOCUMENTO_SC, '44230464000160');
  assert.throws(() => conferirEmissaoSc(p.toString(), doc));p.set(CAMPO_DOCUMENTO_SC, doc);conferirEmissaoSc(p.toString(), doc);
  p.append(CAMPO_DOCUMENTO_SC, doc);assert.throws(() => conferirEmissaoSc(p.toString(), doc));
});
test('SC persiste antes do POST, recusa duplicata e não chama200 de emissão validada', async t => {
  const cdp = new EventEmitter(), cmds = [];let reserva = 0, post = 0;
  cdp.send = async (m, p) => { cmds.push([m, p]);return m === 'Fetch.getResponseBody' ? { body: 'RETORNO_LOCAL', base64Encoded: false } : {}; };cdp.detach = async () => {};
  const page = { target: () => ({ createCDPSession: async () => cdp }), browserContext: () => ({ cookies: async () => [] }), close: async () => {} };
  const g = await vigiarSc(page, doc, { reservar: async () => { reserva++; }, marcarConsulta: async () => { assert.equal(reserva, 1);post++; }, privado: async () => {} });t.after(() => g.fechar());
  await g.iniciar(async () => {});
  const e = { requestId: '1', request: { method: 'POST', url: ENTRADA_SC, postData: dados().toString() } };
  cdp.emit('Fetch.requestPaused', e);await g.drenar();cdp.emit('Fetch.requestPaused', { ...e, responseStatusCode: 200 });await g.drenar();
  assert.equal((await g.resultado).estado, 'RETORNO_CONSULTA_CONFERIR_DESFECHO');
  assert.ok(cmds.some(([m, p]) => m === 'Fetch.failRequest' && p.requestId === '1'));
  cdp.emit('Fetch.requestPaused', { ...e, requestId: '2' });await g.drenar();assert.equal(post, 1);
  assert.ok(cmds.some(([m, p]) => m === 'Fetch.failRequest' && p.requestId === '2'));
});
