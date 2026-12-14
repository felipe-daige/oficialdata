import test from 'node:test';
import assert from 'node:assert/strict';
import { EventEmitter } from 'node:events';
import { planoAm, conferirPedidoAm, vigiarAm, ENTRADA_AM } from '../src/sefaz-am/medicao.mjs';
const plano = planoAm('63112970000107');
const corpo = doc => new URLSearchParams({ nrDocumento: doc, 'g-recaptcha-response': 'TOKEN-PRIVADO', method: 'emitir' }).toString();
async function fixture(t, erroDisco = false, corpo = null) {
  const cdp = new EventEmitter(), comandos = [], privados = [];let desafios = 0, posts = 0;
  cdp.send = async (m, d) => { comandos.push([m, d]);return m === 'Fetch.getResponseBody'
    ? corpo ? { body: corpo.toString('base64'), base64Encoded: true } : { body: '%PDF-local', base64Encoded: false } : {}; };
  cdp.detach = async () => {};
  const g = await vigiarAm({ target: () => ({ createCDPSession: async () => cdp }) }, plano,
    { reservarDesafio: async () => { desafios++;if (erroDisco === true) throw Error('disco'); },
      marcarPost: async () => { posts++;if (erroDisco === 'post') throw Error('disco'); },
      registrarPrivado: async (e, d) => privados.push([e, d]) });
  t.after(() => g.fechar());
  return { g, comandos, privados, desafios: () => desafios, posts: () => posts,
    evento: async e => { cdp.emit('Fetch.requestPaused', e);await g.drenar(); } };
}
const pedido = id => ({ requestId: id, request: { url: ENTRADA_AM, method: 'POST', postData: corpo(plano.documento) } });
test('AM confere campos nativos desmascarados e opção completa sem aceitar duplicados', () => {
  conferirPedidoAm(corpo(plano.documento), plano);
  assert.throws(() => planoAm('123'), /ALVO_AM_INVALIDO/);assert.equal(planoAm('19131243000197').documento, '19131243000197');assert.throws(() => conferirPedidoAm(corpo('44230464000160'), plano));
  assert.throws(() => conferirPedidoAm(corpo(plano.documento) + '&nrDocumento=' + plano.documento, plano));
  assert.throws(() => conferirPedidoAm(corpo(plano.documento), planoAm(plano.documento, true)));
  conferirPedidoAm(corpo(plano.documento) + '&csCompleto=S', planoAm(plano.documento, true));
});
test('AM reserva antes do captcha e permite um único callback emissor', async t => {
  const f = await fixture(t);let acionou = 0;
  await f.g.iniciarDesafio(async () => { assert.equal(f.desafios(), 1);acionou++; });
  await assert.rejects(f.g.iniciarDesafio(async () => { acionou++; }));
  await f.evento(pedido('1'));await f.evento(pedido('2'));
  assert.equal(acionou, 1);assert.equal(f.posts(), 1);assert.equal(f.g.estado().posts, 1);
  assert.ok(f.comandos.some(([m, d]) => m === 'Fetch.failRequest' && d.requestId === '2'));
});
test('AM não aciona captcha se a reserva não persistir e bloqueia POST precoce', async t => {
  const f = await fixture(t, true);
  await assert.rejects(f.g.iniciarDesafio(() => assert.fail('Sem ato')));
  await f.evento(pedido('apos-falha'));
  assert.equal(f.posts(), 0);
  const g = await fixture(t);await g.evento(pedido('p'));
  assert.equal(g.posts(), 0);assert.ok(g.comandos.some(([m]) => m === 'Fetch.failRequest'));
});
test('AM captura PDF antes do viewer sem presumir identidade ou escopo', async t => {
  const f = await fixture(t);await f.g.iniciarDesafio(async () => {});await f.evento(pedido('p'));
  await f.evento({ ...pedido('r'), responseStatusCode: 200 });
  const r = await f.g.resultado;assert.equal(r.estado, 'PDF_CAPTURADO_NAO_HOMOLOGADO');
  assert.equal(r.identidade_e_escopo, 'CONFERIR_ORIGINAL');assert.equal(r.bytes.toString(), '%PDF-local');
  assert.equal(f.privados.some(([e]) => e === 'CORPO'), true);
});
test('AM falha de persistência do POST aborta antes de transmitir', async t => {
  const f = await fixture(t, 'post');await f.g.iniciarDesafio(async () => {});await f.evento(pedido('p'));
  assert.ok(f.comandos.some(([m, d]) => m === 'Fetch.failRequest' && d.requestId === 'p'));
  assert.equal(f.privados.length, 0);
});

test('AM identifica submit nativo fora do contrato sem transmitir nem confundir com emissão', async t => {
  const f = await fixture(t);await f.g.iniciarDesafio(async () => {});
  await f.evento({ requestId: 'iframe', request: { url: 'https://sistemas.sefaz.am.gov.br/GAE/html/*.do', method: 'POST' } });
  const r = await f.g.resultado;
  assert.equal(r.codigo, 'PEDIDO_AM_FORA_CONTRATO_BLOQUEADO');assert.equal(r.posts, 0);
  assert.equal(f.privados[0][0], 'PEDIDO_BLOQUEADO');
  assert.ok(f.comandos.some(([m, d]) => m === 'Fetch.failRequest' && d.requestId === 'iframe'));
  await f.evento(pedido('callback-tardio'));
  assert.equal(f.g.estado().posts, 0);assert.equal(f.posts(), 0);
});

test('AM encerra com HTML oficial conferido sem esperar um PDF que a origem não enviou', async t => {
  const html = Buffer.from('Certidão Nº: 12345678 Data: 03/11/2026 Válida até: 03/12/2026 '
    + 'CERTIDÃO NEGATIVA DE DÉBITOS CNPJ: 63.112.970/0001-07 SEFAZ Dívida Ativa do Estado PGE '
    + 'não foram identificados débitos fiscais em atraso', 'latin1');
  const f = await fixture(t, false, html);await f.g.iniciarDesafio(async () => {});await f.evento(pedido('p'));
  await f.evento({ ...pedido('r'), responseStatusCode: 200,
    responseHeaders: [{ name: 'Content-Type', value: 'text/html;charset=ISO-8859-1' }] });
  const r = await f.g.resultado;assert.equal(r.estado, 'HTML_OFICIAL_CAPTURADO_NAO_HOMOLOGADO');
  assert.equal(r.documento.identidade_conferida, true);assert.equal(r.documento.pdf_original, false);
  assert.deepEqual(r.bytes, html);assert.equal(r.posts, 1);
});
