import test from 'node:test';
import assert from 'node:assert/strict';
import { lerCorpoOriginal, vigiarDocumento } from '../../src/sefaz-ap/documento.mjs';
import { EMISSAO } from '../../src/sefaz-ap/formulario.mjs';

test('HTML do visualizador nunca vira PDF apesar do Content-Type', () => {
  const r = lerCorpoOriginal({ responseStatusCode: 200 }, { body: '<html><embed type="application/pdf"></html>' });
  assert.equal(r.pdf, false);
  assert.equal(lerCorpoOriginal({ responseStatusCode: 500 }, { body: '%PDF-1.4' }).pdf, false);
});

test('bytes base64 são preservados antes do plugin; há limite de tamanho', () => {
  const bytes = Buffer.from('%PDF-1.4\nfixture de transporte, não certidão homologada\n%%EOF');
  assert.deepEqual(lerCorpoOriginal({ responseStatusCode: 200 }, { body: bytes.toString('base64'), base64Encoded: true }).bytes, bytes);
  assert.throws(() => lerCorpoOriginal({ responseStatusCode: 200 }, { body: 'x'.repeat(5 * 1024 * 1024 + 1) }), /limite/);
});

test('CDP permite um POST e bloqueia duplicado/outra action; libera respostas mesmo em falha', async () => {
  let handler;
  const chamadas = [];
  const cdp = { on: (_, f) => { handler = f; }, detach: async () => {}, send: async (metodo, params) => {
    chamadas.push({ metodo, params });
    if (metodo === 'Fetch.getResponseBody') throw Error('Corpo perdido');
  } };
  const popup = { target: () => ({ createCDPSession: async () => cdp }) };
  const captura = await vigiarDocumento(popup);
  await handler({ requestId: '1', request: { method: 'POST', url: EMISSAO } });
  await handler({ requestId: '2', request: { method: 'POST', url: EMISSAO } });
  await handler({ requestId: '3', request: { method: 'POST', url: 'https://outro.test/' } });
  await handler({ requestId: '4', request: { method: 'POST', url: EMISSAO }, responseStatusCode: 200 });
  assert.equal((await captura.esperar()).submissoes, 1);
  assert.equal(chamadas.filter(x => x.metodo === 'Fetch.failRequest').length, 2);
  assert(chamadas.some(x => x.metodo === 'Fetch.continueRequest' && x.params.requestId === '4'));
  await captura.fechar();
});
