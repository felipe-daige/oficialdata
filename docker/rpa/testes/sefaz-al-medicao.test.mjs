import test from 'node:test';import assert from 'node:assert/strict';import { EventEmitter } from 'node:events';
import { planoAl, conferirPedidoAl, extrairPdfAl, vigiarAl, VALIDACAO_AL, EMISSAO_AL } from '../src/sefaz-al/medicao.mjs';
const p = planoAl('63112970000107'), body = JSON.stringify({ numeroDocumento: p.documento, tipoDocumento: 'CNPJ' });
async function fixture(t, erro, retorno = '{"success":true}') {
 const cdp = new EventEmitter(), cmds = [];let reservas = 0, posts = 0;
 cdp.send = async (m, d) => { cmds.push([m, d]);return m === 'Fetch.getResponseBody' ? { body: retorno, base64Encoded: false } : {}; };cdp.detach = async () => {};
 const g = await vigiarAl({ target: () => ({ createCDPSession: async () => cdp }) }, p, {
 reservar: async () => { reservas++;if (erro === 'reserva') throw Error(); }, marcarValidacao: async () => {},
 marcarEmissao: async () => { posts++;if (erro === 'post') throw Error(); }, privado: async () => {} });t.after(() => g.fechar());
 return { g, cmds, reservas: () => reservas, posts: () => posts, evento: async e => { cdp.emit('Fetch.requestPaused', e);await g.drenar(); } };
}
const valida = id => ({ requestId: id, request: { url: VALIDACAO_AL, method: 'POST', postData: 'TOKEN_OPACO_LOCAL_COM_MAIS_DE_VINTE_CARACTERES' } });
const emitir = id => ({ requestId: id, request: { url: EMISSAO_AL, method: 'POST', postData: body } });
test('AL contrato distingue validação de emissão e só aceita identidade/JSON exatos', () => {
 conferirPedidoAl(body, p);assert.throws(() => conferirPedidoAl(body.replace(p.documento, '44230464000160'), p));
 assert.throws(() => conferirPedidoAl(body.replace('}', ',"extra":1}'), p));assert.throws(() => planoAl('123'));
 assert.equal(extrairPdfAl(Buffer.from('{}')), null);const pdf = Buffer.from('%PDF-local');
 assert.deepEqual(extrairPdfAl(Buffer.from(JSON.stringify({ conteudo: pdf.toString('base64') }))), pdf);
});
test('AL reserva antes do captcha, uma validação e uma emissão, nunca segunda', async t => {
 const f = await fixture(t);await f.g.iniciarDesafio(async () => assert.equal(f.reservas(), 1));
 await f.evento(valida('v'));await f.evento({ ...valida('v'), responseStatusCode: 200 });assert.equal((await f.g.validacao).ok, true);
 await f.g.emitir(async () => {});await f.evento(emitir('p'));await f.evento(emitir('p2'));
 assert.equal(f.posts(), 1);assert.ok(f.cmds.some(([m, d]) => m === 'Fetch.failRequest' && d.requestId === 'p2'));
});
test('AL HTTP200/success:false libera uma emissão como o portal, e o success fica registrado', async t => {
 const f = await fixture(t, null, '{"success":false}');await f.g.iniciarDesafio(async () => {});
 await f.evento(valida('v'));await f.evento({ ...valida('v'), responseStatusCode: 200 });
 assert.deepEqual(await f.g.validacao, { ok: true, http: 200, criterio: 'HTTP200_JSON_COMO_O_PORTAL', success_backend: false });
 await f.g.emitir(async () => {});await f.evento(emitir('p'));await f.evento(emitir('p2'));assert.equal(f.posts(), 1);
});
test('AL validação fora de 200 ou corpo não JSON bloqueia o POST; JSON sem success segue o portal', async t => {
 for (const [retorno, http, ok] of [['não JSON', 200, false], ['{"success":true}', 403, false], ['{}', 200, true], ['{"success":"true"}', 200, true]]) {
  const f = await fixture(t, null, retorno);await f.g.iniciarDesafio(async () => {});
  await f.evento(valida('v'));await f.evento({ ...valida('v'), responseStatusCode: http });
  assert.equal((await f.g.validacao).ok, ok);assert.equal(f.g.estado().encerrado, !ok);
  if (!ok) { await assert.rejects(f.g.emitir(async () => assert.fail('não pode clicar')));await f.evento(emitir('p'));assert.equal(f.posts(), 0); }
 }
});
test('AL success:true de outra requisição não valida a tentativa reservada', async t => {
 const f = await fixture(t);await f.g.iniciarDesafio(async () => {});
 await f.evento(valida('atual'));await f.evento({ ...valida('anterior'), responseStatusCode: 200 });
 assert.equal((await f.g.validacao).ok, false);assert.equal(f.g.estado().encerrado, true);
 await assert.rejects(f.g.emitir(async () => assert.fail('não emitir com resposta de outro pedido')));
 await f.evento(emitir('p'));assert.equal(f.posts(), 0);
});
test('AL bloqueia emissão antes da validação e recusa validação repetida', async t => {
 const f = await fixture(t);await f.evento(emitir('precoce'));assert.equal(f.posts(), 0);
 const q = await fixture(t);await q.g.iniciarDesafio(async () => {});await q.evento(valida('1'));await q.evento(valida('2'));
 assert.equal(q.g.estado().validacoes, 1);assert.equal(q.g.estado().encerrado, true);
});
test('AL falha de persistência não transmite; rota privada/reimpressão não é fuga da guarda', async t => {
 const f = await fixture(t, 'reserva');await assert.rejects(f.g.iniciarDesafio(async () => assert.fail()));
 await f.evento(valida('v'));assert.ok(f.cmds.some(([m]) => m === 'Fetch.failRequest'));
 const q = await fixture(t);await q.evento({ requestId: 'privada', request: { url: EMISSAO_AL.replace('/public/emitirCertidao', '/private/emitirCertidaoPositiva.pdf'), method: 'GET' } });assert.equal(q.g.estado().encerrado, true);
});
