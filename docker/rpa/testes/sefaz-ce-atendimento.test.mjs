import test from 'node:test';import assert from 'node:assert/strict';
import { mkdtemp, readFile, readdir, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';import { join } from 'node:path';import { randomUUID, createHash } from 'node:crypto';
import { criarAtendimentoCe } from '../src/sefaz-ce/certidao.mjs';
import { conferirIntencaoCe, abrirIntencaoCe, gravarPrivadoCe, registradorPrivadoCe } from '../src/sefaz-ce/arquivos.mjs';
import { criarServidorEstadual } from '../src/sefaz-estaduais/servidor.mjs';
import { criarRegistroPedidos } from '../src/sefaz-estaduais/pedidos.mjs';import { emFila } from '../src/fila.js';
const pedido = () => ({ documento: '63112970000107', responsavel_id: '42', pedido_id: randomUUID() });
const hash = b => createHash('sha256').update(b).digest('hex');
const html = await readFile(new URL('../../../tests/Fixtures/SefazCe/negativa-original.html', import.meta.url));
const pdf = await readFile(new URL('../../../tests/Fixtures/SefazCe/impressao-derivada.pdf', import.meta.url));
async function fixture(t) { const base = await mkdtemp(join(tmpdir(), 'ce-checkpoint-'));t.after(() => rm(base, { recursive: true, force: true }));return base; }
test('CE emissão fechada não abre navegador; reserva anterior à abertura sobrevive à queda sem repetir', async t => {
 const base = await fixture(t), p = pedido();let browsers = 0;
 const deps = { base, token: 'token-interno-testes', comChrome: async () => { browsers++;assert.equal((await readdir(base)).length, 1);throw Error('Falha antes do desafio'); } };
 assert.equal((await criarAtendimentoCe(deps).consultar(p)).codigo, 'EMISSAO_CE_EM_MANUTENCAO');
 assert.equal((await criarAtendimentoCe({ ...deps, emitir: true }).consultar(p)).codigo, 'ATO_CE_A_CONFERIR_SEM_REPETICAO');
 assert.equal((await criarAtendimentoCe({ ...deps, emitir: true }).consultar(p)).codigo, 'DOCUMENTO_CE_LOCAL_NAO_DISPONIVEL_SEM_REEMISSAO');assert.equal(browsers, 1);
});
test('CE recuperação e replay conferem dono alvo hashes e original, sem rede ou navegador', async t => {
 const base = await fixture(t), p = pedido(), dir = await abrirIntencaoCe(base, conferirIntencaoCe(p), true);
 await gravarPrivadoCe(dir, 'original.html', html);await gravarPrivadoCe(dir, 'impressao.pdf', pdf);
 await gravarPrivadoCe(dir, 'resultado.json', JSON.stringify({ estado: 'SUCESSO', posts: 1, html_sha256: hash(html), sha256: hash(pdf) }));
 const a = criarAtendimentoCe({ base, token: 'token-interno-testes', comChrome: () => assert.fail('Sem browser') });
 const r = await a.consultar(p);assert.equal(r.recuperacao, 'ARQUIVO_LOCAL_SEM_ORIGEM');assert.equal(r.html_base64, html.toString('base64'));
 assert.equal((await a.recuperar({ ...p, responsavel_id: '43' })).estado, 'FALHA');
 assert.equal((await a.recuperar({ ...p, documento: '44230464000160' })).estado, 'FALHA');
});
test('CE queda entre arquivos e manifesto recupera sem repetir desafio ou GET da origem', async t => {
 const base = await fixture(t), p = pedido(), dir = await abrirIntencaoCe(base, conferirIntencaoCe(p), true);
 await gravarPrivadoCe(dir, 'original.html', html);await gravarPrivadoCe(dir, 'impressao.pdf', pdf);
 await gravarPrivadoCe(dir, 'post.json', JSON.stringify({ documento: p.documento }));
 const a = criarAtendimentoCe({ base, token: 'token-interno-testes', comChrome: () => assert.fail('Somente arquivos') });
 assert.equal((await a.recuperar(p)).estado, 'SUCESSO');assert.equal((await a.consultar(p)).formato_original, 'HTML');
});
test('CE cookies não aparecem em texto claro no checkpoint', async t => {
 const base = await fixture(t), p = pedido(), dir = await abrirIntencaoCe(base, conferirIntencaoCe(p), true);
 await registradorPrivadoCe(dir, 'token-interno-testes')('SESSAO', { cookies: [{ name: 'JSESSIONID', value: 'COOKIE_PRIVADO_TESTE' }] });
 assert.equal((await readFile(join(dir, '1-SESSAO.enc'), 'utf8')).includes('COOKIE_PRIVADO_TESTE'), false);
});
test('CE lote local20 serializa, isola e bloqueia duplicatas, conflitos e outras rotas; não são emissões', async t => {
 const base = await fixture(t);let ativos = 0, pico = 0, atos = 0;
 const s = criarServidorEstadual({ token: 'token-interno-testes', ufs: ['CE'], registrar: criarRegistroPedidos(base), fila: emFila,
  ce: async p => { ativos++;pico = Math.max(pico, ativos);atos++;await new Promise(r => setTimeout(r, 2));ativos--;return { estado: 'SUCESSO', documento: p.documento, responsavel_id: p.responsavel_id }; } });
 await new Promise(r => s.listen(0, '127.0.0.1', r));t.after(async () => { s.closeAllConnections();await new Promise(r => s.close(r)); });
 const url = 'http://127.0.0.1:' + s.address().port, headers = { Authorization: 'Bearer token-interno-testes' };
 const pedir = async p => (await fetch(url + '/sefaz-ce/certidao', { method: 'POST', headers, body: JSON.stringify(p) })).json();
 const pedidos = Array.from({ length: 20 }, (_, i) => ({ ...pedido(), documento: i % 2 ? '44230464000160' : '63112970000107', responsavel_id: String(42 + i % 2) }));
 const rs = await Promise.all(pedidos.map(pedir));rs.forEach((r, i) => { assert.equal(r.documento, pedidos[i].documento);assert.equal(r.responsavel_id, pedidos[i].responsavel_id); });
 assert.equal(atos, 20);assert.equal(pico, 1);
 for (const r of await Promise.all(pedidos.map(pedir))) assert.equal(r.codigo, 'PEDIDO_JA_RECEBIDO_CONFERIR_RESULTADO');
 assert.equal((await pedir({ ...pedidos[0], documento: '44230464000160' })).codigo, 'PEDIDO_ID_CONFLITANTE');assert.equal(atos, 20);
 for (const uf of ['SP', 'PE', 'AM']) assert.equal((await fetch(url + '/sefaz-' + uf.toLowerCase() + '/certidao', { method: 'POST', headers })).status, 404);
 assert.equal((await fetch(url + '/estado')).status, 401);
});
