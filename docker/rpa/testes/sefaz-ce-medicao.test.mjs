import test from 'node:test';
import assert from 'node:assert/strict';
import { EventEmitter } from 'node:events';
import { ENTRADA_CE, CONSULTA_CE, planoCe, conferirPedidoCe, conferirDownloadCe, vigiarCe } from '../src/sefaz-ce/medicao.mjs';
const plano = planoCe('63112970000107');
const corpo = doc => new URLSearchParams({ tipoDevedor: '2', codigoDevedor: doc, 'g-recaptcha-response': 'PRIVADO' }).toString();
const urlPdf = doc => new URL('/certidaonegativa/consultarPdf?' + new URLSearchParams({ tipoDevedor: '2', codigoDevedor: doc,
  numCertificado: '123', devedor: 'N', dataRetorno: '20261103', hora: '220000', razaoSocial: 'F D D', dataRetornoValidade: '20270102' }), ENTRADA_CE).href;
async function fixture(t, erro) {
  const cdp = new EventEmitter(), comandos = [], registros = [];let reservas = 0, posts = 0, downloads = 0;
  cdp.send = async (m, d) => { comandos.push([m, d]);return m === 'Fetch.getResponseBody' ? { body: '%PDF-local', base64Encoded: false } : {}; };
  cdp.detach = async () => {};
  const g = await vigiarCe({ target: () => ({ createCDPSession: async () => cdp }) }, plano, {
    reservarDesafio: async () => { reservas++;if (erro === 'reserva') throw Error(); },
    marcarPost: async () => { posts++;if (erro === 'post') throw Error(); },
    marcarDownload: async () => { downloads++;if (erro === 'download') throw Error(); },
    registrarPrivado: async (n, d) => registros.push([n, d]),
  });
  t.after(() => g.fechar());
  return { g, comandos, registros, contagens: () => ({ reservas, posts, downloads }),
    evento: async e => { cdp.emit('Fetch.requestPaused', e);await g.drenar(); } };
}
const pedido = id => ({ requestId: id, request: { url: CONSULTA_CE, method: 'POST', postData: corpo(plano.documento) } });
const download = id => ({ requestId: id, request: { url: urlPdf(plano.documento), method: 'GET' } });
test('CE rejeita alvo, campo adicional, duplicado e PDF de outra identidade', () => {
  conferirPedidoCe(corpo(plano.documento), plano);
  conferirPedidoCe(corpo('63.112.970/0001-07'), plano);
  assert.throws(() => conferirPedidoCe(corpo('6.3112970000107'), plano));conferirDownloadCe(urlPdf(plano.documento), plano);
  assert.throws(() => planoCe('123'));assert.throws(() => conferirPedidoCe(corpo('44230464000160'), plano));
  assert.throws(() => conferirPedidoCe(corpo(plano.documento) + '&tipoDevedor=2', plano));
  assert.throws(() => conferirPedidoCe(corpo(plano.documento) + '&extra=1', plano));
  const semNome = new URL(urlPdf(plano.documento));semNome.searchParams.set('razaoSocial', 'null');conferirDownloadCe(semNome.href, plano);
  assert.throws(() => conferirDownloadCe(urlPdf('44230464000160'), plano));
  assert.throws(() => conferirDownloadCe(urlPdf(plano.documento).replace('https:', 'http:'), plano));
});
test('CE reserva antes do clique e bloqueia segunda submissão mesmo concorrente', async t => {
  const f = await fixture(t);await f.g.iniciarDesafio(async () => assert.equal(f.contagens().reservas, 1));
  await assert.rejects(f.g.iniciarDesafio(async () => assert.fail()));
  await Promise.all([f.evento(pedido('1')), f.evento(pedido('2'))]);
  assert.equal(f.contagens().posts, 1);assert.ok(f.comandos.some(([m, d]) => m === 'Fetch.failRequest' && d.requestId === '2'));
});
for (const erro of ['reserva', 'post']) test('CE falha de persistência ' + erro + ' não transmite', async t => {
  const f = await fixture(t, erro);let cliques = 0;
  if (erro === 'reserva') await assert.rejects(f.g.iniciarDesafio(async () => cliques++));
  else await f.g.iniciarDesafio(async () => cliques++);
  await f.evento(pedido('p'));assert.equal(cliques, erro === 'reserva' ? 0 : 1);
  assert.ok(f.comandos.some(([m, d]) => m === 'Fetch.failRequest' && d.requestId === 'p'));
});
test('CE somente um download pareado após HTML, bytes antes do viewer', async t => {
  const f = await fixture(t);assert.throws(() => f.g.prepararDownload(urlPdf(plano.documento)));
  await f.g.iniciarDesafio(async () => {});await f.evento(pedido('p'));
  await f.evento({ ...pedido('r'), responseStatusCode: 200 });assert.equal((await f.g.html).http, 200);
  f.g.prepararDownload(urlPdf(plano.documento));await f.evento(download('d'));
  await f.evento({ ...download('dr'), responseStatusCode: 200 });
  assert.equal((await f.g.pdf).bytes.toString(), '%PDF-local');
  await f.evento(download('repetido'));assert.equal(f.contagens().downloads, 1);
  assert.ok(f.comandos.some(([m, d]) => m === 'Fetch.failRequest' && d.requestId === 'repetido'));
});
test('CE bloqueia PDF precoce e POST fora do contrato e encerra sem reenvio', async t => {
  for (const e of [download('precoce'), { requestId: 'x', request: { url: new URL('/outro', ENTRADA_CE).href, method: 'POST' } }]) {
    const f = await fixture(t);await f.g.iniciarDesafio(async () => {});await f.evento(e);await f.evento(pedido('tardio'));
    assert.equal(f.contagens().posts, 0);assert.equal((await f.g.html).estado, 'INDETERMINADO_SEM_REPETICAO');
  }
});

test('CE encerra a aba descartável antes de retirar guarda, impedindo callback tardio', async () => {
 const cdp = new EventEmitter(), comandos = [];cdp.send = async m => { comandos.push(m);return {}; };cdp.detach = async () => comandos.push('detach');
 const g = await vigiarCe({ target: () => ({ createCDPSession: async () => cdp }), close: async () => comandos.push('close') }, plano,
  { reservarDesafio: async () => {}, marcarPost: async () => {}, marcarDownload: async () => {}, registrarPrivado: async () => {} });
 await g.fechar();assert.ok(comandos.indexOf('close') < comandos.indexOf('detach'));assert.equal(comandos.includes('Fetch.disable'), false);
});
