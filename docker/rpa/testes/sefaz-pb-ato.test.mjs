import test from 'node:test';
import assert from 'node:assert/strict';
import { classificarRequisicaoPb, planoPb, vigiarAtoPb, desafioVisivelPb } from '../src/sefaz-pb/ato.mjs';
import { FORMULARIO_PB } from '../src/sefaz-pb/formulario.mjs';

test('PB separa captcha nativo do único POST ATF e recusa posts de outra função', () => {
  assert.equal(classificarRequisicaoPb(FORMULARIO_PB, 'POST', 0), 'POST_ATF');
  assert.equal(classificarRequisicaoPb(FORMULARIO_PB, 'POST', 1), 'BLOQUEAR');
  for (const url of ['https://www.google.com/recaptcha/api2/reload', 'https://www.recaptcha.net/recaptcha/api2/userverify'])
    assert.equal(classificarRequisicaoPb(url, 'POST', 1), 'CAPTCHA_NATIVO');
  for (const url of [FORMULARIO_PB.replace('pb.gov', 'ap.gov'), FORMULARIO_PB.replace('.do', 'Intranet.do'),
    'https://www.google.com/outro', 'https://www.google.com.evil.test/recaptcha/api2/reload'])
    assert.equal(classificarRequisicaoPb(url, 'POST'), 'BLOQUEAR');
  assert.equal(classificarRequisicaoPb(FORMULARIO_PB, 'DELETE'), 'BLOQUEAR');
  assert.equal(planoPb('44.230.464/0001-60').documento, '44230464000160');
  // Qualquer CNPJ desde 08/12/2026; formato inválido continua recusado antes de abrir o Chrome.
  assert.equal(planoPb('19131243000197').documento, '19131243000197');
  assert.throws(() => planoPb('123'), /ALVO_PB_INVALIDO/);assert.throws(() => planoPb('11111111111111'), /ALVO_PB_INVALIDO/);
});

test('guarda limita submissões concorrentes, captura antes do viewer e não exporta captcha', async () => {
  let handler, marks = 0;const enviados = [];
  const bytes = Buffer.from('%PDF-1.4\nfixture PB local\n%%EOF');
  const cdp = { on: (_n, f) => { handler = f; }, detach: async () => {}, send: async (method, params) => {
    enviados.push({ method, params });
    if (method === 'Fetch.getResponseBody') return { body: bytes.toString('base64'), base64Encoded: true };
    return {};
  } };
  const page = { target: () => ({ createCDPSession: async () => cdp }) };
  const g = await vigiarAtoPb(page, { marcarPost: async () => { marks++; } });
  await Promise.all([handler({ requestId: 'a', request: { url: FORMULARIO_PB, method: 'POST' } }),
    handler({ requestId: 'b', request: { url: FORMULARIO_PB, method: 'POST' } })]);
  await handler({ requestId: 'c', request: { url: 'https://www.google.com/recaptcha/api2/reload', method: 'POST' } });
  await handler({ requestId: 'd', responseStatusCode: 200, request: { url: FORMULARIO_PB, method: 'POST' } });
  assert.equal(marks, 1);assert.equal(g.estado().posts, 1);assert.equal(g.estado().bloqueados, 1);
  assert.deepEqual(g.estado().resposta.bytes, bytes);
  assert.equal(enviados.filter(e => e.method === 'Fetch.getResponseBody').length, 1);
  assert.equal(enviados.filter(e => e.method === 'Fetch.failRequest').length, 1);
  await g.fechar();
});

test('sonda de desafio considera iframe ATF aninhado sem ler frames ou tokens do Google', async () => {
  let observados = 0;
  assert.equal(await desafioVisivelPb({ frames: () => [
    { url: () => 'https://www.google.com/recaptcha/api2/bframe', evaluate: () => assert.fail('Não ler captcha') },
    { url: () => FORMULARIO_PB, evaluate: async () => { observados++;return true; } },
  ] }), true);
  assert.equal(observados, 1);
});
