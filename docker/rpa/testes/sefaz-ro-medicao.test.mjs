import test from 'node:test';
import assert from 'node:assert/strict';
import { EventEmitter } from 'node:events';
import { planoRo, conferirPedidoRo, resumirRetornoRo, vigiarRo, RESULTADO_RO } from '../src/sefaz-ro/medicao.mjs';
const DOC = '63112970000107', TEXTO = '592c';
const corpo = documento => new URLSearchParams({ tipoParametro: '3', pCpf: documento,
  sefin_response: TEXTO, Submit2: 'Enviar', servico: '02' }).toString();
const pedido = id => ({ requestId: id, request: { url: RESULTADO_RO, method: 'POST', postData: corpo(DOC) } });
async function fixture(t, falharDisco = false) {
  const cdp = new EventEmitter(), comandos = [], privados = [];let marcadores = 0;
  cdp.send = async (m, d) => { comandos.push([m, d]);return m === 'Fetch.getResponseBody'
    ? { body: Buffer.from('%PDF-sintetico-local').toString('base64'), base64Encoded: true } : {}; };
  cdp.detach = async () => {};
  const guarda = await vigiarRo({ target: () => ({ createCDPSession: async () => cdp }) }, planoRo(DOC), {
    texto: TEXTO, marcarInicio: async () => { marcadores++;if (falharDisco) throw Error('disco'); },
    registrarPrivado: async (tipo, dados) => privados.push([tipo, dados]) });
  t.after(() => guarda.fechar());
  return { guarda, comandos, privados, marcadores: () => marcadores,
    evento: async e => { for (const f of cdp.listeners('Fetch.requestPaused')) await f(e); } };
}
test('RO restringe alvo, tipo, serviço e captcha pareados e recusa campos duplicados', () => {
  assert.throws(() => planoRo('19131243000197'));conferirPedidoRo(corpo(DOC), planoRo(DOC), TEXTO);
  for (const c of [corpo('44230464000160'), corpo(DOC) + '&pCpf=' + DOC,
    corpo(DOC).replace('servico=02', 'servico=01'), corpo(DOC).replace('592c', 'XXXX')]) {
    assert.throws(() => conferirPedidoRo(c, planoRo(DOC), TEXTO));
  }
});
test('RO guarda Location e cookies privadamente e não confunde erro genérico com OCR', async t => {
  const f = await fixture(t);await f.evento(pedido('p'));
  await f.evento({ requestId: 'p', request: pedido('p').request, responseStatusCode: 302,
    responseHeaders: [{ name: 'Location', value: 'http://portalcontribuinte.sefin.ro.gov.br/Publico/certidaoNegativa.jsp?tipo=erro&token=SEGREDO' },
      { name: 'Set-Cookie', value: 'JSESSIONID=SEGREDO' }] });
  const r = await f.guarda.esperar();assert.equal(r.codigo, 'ORIGEM_RO_ERRO_GENERICO');
  assert.equal(r.retorno.causa, 'NAO_DETERMINADA');assert.equal(r.retorno.esquema_destino, 'http:');
  assert.equal(JSON.stringify(r).includes('SEGREDO'), false);
  assert.equal(f.privados.some(([tipo, d]) => tipo === 'RETORNO' && d.headers.length === 2), true);
});
test('RO bloqueia segundo POST concorrente e falha de disco antes de transmitir', async t => {
  const f = await fixture(t);await Promise.all([f.evento(pedido('p1')), f.evento(pedido('p2'))]);
  assert.equal(f.marcadores(), 1);assert.equal(f.guarda.estado().posts, 1);
  assert.ok(f.comandos.some(([m, d]) => m === 'Fetch.failRequest' && d.requestId === 'p2'));
  const g = await fixture(t, true);await g.evento(pedido('p'));
  assert.ok(g.comandos.some(([m]) => m === 'Fetch.failRequest'));assert.equal(g.privados.length, 0);
});
test('RO captura PDF antes do viewer sem homologar identidade e escopo', async t => {
  const f = await fixture(t);await f.evento(pedido('p'));
  await f.evento({ requestId: 'p', request: pedido('p').request, responseStatusCode: 200 });
  const r = await f.guarda.esperar();assert.equal(r.estado, 'PDF_CAPTURADO_NAO_HOMOLOGADO');
  assert.equal(r.identidade_e_escopo, 'CONFERIR_ORIGINAL');assert.equal(r.bytes.toString(), '%PDF-sintetico-local');
});
test('RO não publica destinos arbitrários ou segredos na classificação', () => {
  const r = resumirRetornoRo(302, 'https://outro.example/login?token=SEGREDO');
  assert.equal(r.mesmo_host, false);assert.equal(r.rota, 'NAO_IDENTIFICADA');
  assert.equal(r.erro_generico, false);assert.equal(JSON.stringify(r).includes('SEGREDO'), false);
});
test('RO rejeita pedido divergente e HTTP antes da rede; analytics não encerra a medição', async t => {
  const f = await fixture(t);
  await f.evento({ requestId: 'a', request: { url: 'https://analytics.example/collect', method: 'POST' } });
  assert.equal(f.guarda.estado().posts, 0);
  await f.evento(pedido('p'));
  assert.equal(f.marcadores(), 1);
  const g = await fixture(t);
  await g.evento({ requestId: 'x', request: { ...pedido('x').request, postData: corpo('44230464000160') } });
  assert.equal(g.marcadores(), 0);assert.ok(g.comandos.some(([m]) => m === 'Fetch.failRequest'));
  await g.evento({ requestId: 'h', request: { url: 'http://portalcontribuinte.sefin.ro.gov.br/Publico/documento.jsp', method: 'GET' } });
  assert.ok(g.comandos.some(([m, d]) => m === 'Fetch.failRequest' && d.requestId === 'h'));
});
