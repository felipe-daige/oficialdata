import test from 'node:test';import assert from 'node:assert/strict';
import { capturarEntradaSp, localPublicoEntradaSp } from '../src/sefaz-sp/entrada-diagnostica.mjs';
test('entradaSP preserva302/303 com mesmo requestId e primeiro erro, extraInfo antecipado sem cookie em claro', async () => {
  let ouvir;const log = [], regs = [], u = 'https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/EmitirECND';
  const evento = (method, params) => ouvir({ method, params, sessionId: 's' });
  const cdp = { ouvir(f) { ouvir = f;return () => {}; }, async send(m, p = {}) {
    log.push([m, p]);if (m === 'Target.createTarget') return { targetId: 'nova' };
    if (m === 'Target.attachToTarget') return { sessionId: 's' };
    if (m === 'Page.getFrameTree') return { frameTree: { frame: { id: 'principal' } } };
    if (m === 'Page.navigate') {
      evento('Network.requestWillBeSentExtraInfo', { requestId: '1', headers: {}, associatedCookies: [{ cookie: { name: 'sessao', domain: 'gov.br', value: 'COOKIE_SECRETO' }, blockedReasons: [] }] });
      evento('Network.requestWillBeSent', { requestId: '1', frameId: 'principal', type: 'Document', request: { url: u, method: 'GET' } });
      evento('Network.requestWillBeSent', { requestId: '1', frameId: 'principal', type: 'Document', redirectResponse: { url: u, status: 302, headers: {} }, request: { url: 'https://idp.sp.gov.br/a', method: 'GET' } });
      evento('Network.requestWillBeSent', { requestId: '1', frameId: 'principal', type: 'Document', redirectResponse: { url: 'https://idp.sp.gov.br/a', status: 303, headers: {} }, request: { url: 'https://sso.acesso.gov.br/login', method: 'GET' } });
      evento('Network.responseReceived', { requestId: '1', response: { url: 'https://sso.acesso.gov.br/login', status: 400, headers: {} } });
    }
    if (m === 'Runtime.evaluate') return { result: { value: { url: 'https://sso.acesso.gov.br/login', login: true, erros: ['ERL0000900'] } } };
    if (m === 'Storage.getCookies') return { cookies: [] };return {};
  } };
  const r = await capturarEntradaSp(cdp, { registrar: async (t, d) => regs.push([t, d]), esperar: async () => {} });
  assert.deepEqual(r.cadeia.map(x => x.http), [302, 303, 400]);assert.equal(r.primeira_resposta_falha.http, 400);
  assert(!JSON.stringify(regs).includes('COOKIE_SECRETO'));assert(regs.some(x => x[0] === 'PEDIDO_EXTRA'));
  assert.deepEqual(log.filter(x => x[0] === 'Target.closeTarget').map(x => x[1].targetId), ['nova']);
  assert.equal(log.filter(x => x[0] === 'Page.navigate').length, 1);
});
test('resumo público não expõe parâmetros OAuth nem identificadores de desafio no caminho', () => {
  assert.deepEqual(localPublicoEntradaSp('https://api.hcaptcha.com/checkcaptcha/TOKEN?secret=1'), { dominio: 'api.hcaptcha.com', rota: '/[rota-omitida]' });
  assert.deepEqual(localPublicoEntradaSp('https://sso.acesso.gov.br/login?authorization_id=SEGREDO'), { dominio: 'sso.acesso.gov.br', rota: '/login' });
});
