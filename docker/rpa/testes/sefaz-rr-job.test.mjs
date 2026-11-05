import test from 'node:test';import assert from 'node:assert/strict';
import { EventEmitter } from 'node:events';import { mkdtemp, readFile, access, rm, readdir } from 'node:fs/promises';import { tmpdir } from 'node:os';
import { criarAtendimentoRr } from '../src/sefaz-rr/certidao.mjs';
import { shaRr } from '../src/sefaz-rr/arquivos.mjs';import { ENTRADA_RR, EVENTOS_RR, vigiarRr } from '../src/sefaz-rr/medicao.mjs';
import { consensoRr, limparRuidoRr } from '../src/sefaz-rr/captcha.mjs';import { extrairDownloadRr, conferirDownloadRr } from '../src/sefaz-rr/documento.mjs';
import { consensoInclinacaoRr } from '../src/sefaz-rr/inclinacao.mjs';
const p = { documento: '63112970000107', pedido_id: '71725260-d1e3-5a11-b2a7-2e64bb41ec2b', responsavel_id: '42' };
const token = 'CHAVE_LOCAL_TESTE_RR_EXCLUSIVA', img = Buffer.from('imagem');
const pdf = await readFile(new URL('../../../tests/Fixtures/SefazRr/negativa-original.pdf', import.meta.url));
const destino = 'aprc_util_geradownload?' + 'X'.repeat(50), retorno = Buffer.from(JSON.stringify({ gxCommands: [{ redirect: { url: destino } }] }));
test('RR contrato do download e consenso OCR não inferem sucesso ou corrigem letras internas', () => {
 assert.equal(extrairDownloadRr(retorno), new URL(destino, ENTRADA_RR).href);
 for (const url of ['http://portalweb.sefaz.rr.gov.br/cnd/servlet/aprc_util_geradownload?' + 'X'.repeat(50), 'https://outro.gov.br/arquivo', new URL(destino, ENTRADA_RR).href + '#fragmento']) assert.throws(() => conferirDownloadRr(url));
 assert.throws(() => extrairDownloadRr(Buffer.from('{"gxCommands":[]}')));
 assert.equal(consensoRr([{ texto: 'shirt\n', confianca: 35 }, { texto: 'SHIRT\n', confianca: 47 }]), 'shirt');
 assert.equal(consensoRr([{ texto: 'SSn=\n', confianca: 32 }, { texto: 'SSn&\n', confianca: 41 }]), null);
 assert.equal(consensoRr([{ texto: 'gehixt', confianca: 95 }, { texto: 'shirt', confianca: 95 }]), null);
 assert.equal(consensoRr([{ texto: 'ab c', confianca: 95 }, { texto: 'ab c', confianca: 95 }]), null);
 assert.equal(consensoRr([{ texto: 'woos.', confianca: 77 }, { texto: 'Wood', confianca: 14 }, { texto: 'WOod', confianca: 16 }]), null);
 assert.equal(consensoRr([{ texto: 'woos.', confianca: 77 }, { texto: 'WOod', confianca: 40 }, { texto: 'Wood', confianca: 14 }, { texto: 'WOod', confianca: 16 }]), 'wood');
});
test('RR limpeza por componentes remove pontos isolados e preserva traços com área/dimensões suficientes', () => {
 const w = 40, h = 30, b = Buffer.alloc(w * h, 255);b[2 * w + 2] = 0;
 for (let y = 10; y < 20; y++) for (let x = 10; x < 16; x++) b[y * w + x] = 0;
 const r = limparRuidoRr(b, w, h, 90);assert.equal(r[2 * w + 2], 255);assert.equal(r[15 * w + 12], 0);
});
test('RR OCR complementar exige três leituras iguais e rejeita discrepância ou caracteres extras', () => {
 assert.equal(consensoInclinacaoRr([{ texto: 'STIFF' }, { texto: 'stiff' }, { texto: 'STIff' }]), 'stiff');
 assert.equal(consensoInclinacaoRr([{ texto: 'STIFF' }, { texto: 'STITF' }, { texto: 'STIFF' }]), null);
 assert.equal(consensoInclinacaoRr([{ texto: 'ABC' }, { texto: 'ABC' }]), null);
 assert.equal(consensoInclinacaoRr([{ texto: '*ABC' }, { texto: '*ABC' }, { texto: '*ABC' }]), null);
});
async function fixture(t, cenario = '') {
 const base = await mkdtemp(tmpdir() + '/rr-job-');t.after(() => rm(base, { recursive: true, force: true }));
 const dir = base + '/' + shaRr('RR:' + p.pedido_id), cdp = new EventEmitter();let browsers = 0, posts = 0, gets = 0, ocrs = 0, g;
 cdp.detach = async () => {};cdp.send = async (m, d) => {
  if (m === 'Fetch.getResponseBody') return { body: retorno.toString('base64'), base64Encoded: true };
  if (m === 'Fetch.continueRequest' && d.requestId === 'emissao') {
   await access(dir + '/emissao.json');assert.ok((await readdir(dir)).some(n => n.endsWith('-CHECKPOINT_PRE_EMISSAO.enc')));posts++;
  }return {};
 };
 const request = { url: ENTRADA_RR, method: 'POST', postData: new URLSearchParams({ vDMNTIPODOCUMENTOCONTRIBUINTE: '3',
  vCONTRIBUINTEDOCUMENTO: p.documento, cfield: 'abcde', GXState: JSON.stringify({ _EventName: EVENTOS_RR.dialogo }) }).toString() };
 const page = { browserContext: () => ({ cookies: async () => [{ domain: 'portalweb.sefaz.rr.gov.br', path: '/', name: 'sessao', value: 'SEGREDO_RR' }] }),
  target: () => ({ createCDPSession: async () => cdp }), close: async () => {}, click: async () => {
   cdp.emit('Fetch.requestPaused', { requestId: 'emissao', request });await g.drenar();
   if (cenario !== 'sem_retorno') { cdp.emit('Fetch.requestPaused', { requestId: 'emissao', request, responseStatusCode: 200 });await g.drenar(); }
   if (cenario === 'queda_apos_post') throw Error('QUEDA_LOCAL');
   if (cenario === 'clique_bloqueado') await new Promise(() => {});
  } };
 const opts = { base, token, emitir: true, autorizacao: { ...p, max_emissoes: 1, solver_pago: false, nome: 'F. D. D. SERVICOS LTDA' },
  comChrome: async (_r, f) => { browsers++;return f(page); },
  preparar: async () => ({ bytes: img, imagem: { screenshot: async () => cenario === 'imagem_mudou' ? Buffer.from('outra') : img } }),
  ocr: async () => { ocrs++;return { estado: cenario === 'ocr' ? 'OCR_SEM_CONSENSO' : 'LEITURA_AUTOMATICA', texto: 'abcde', imagem_sha256: shaRr(img), motor: 'LOCAL', custo_externo_reais: 0 }; },
  confirmar: async () => {
   const q = { ...request, postData: request.postData.replace(encodeURIComponent(EVENTOS_RR.dialogo), encodeURIComponent(EVENTOS_RR.confirmar)) };
   cdp.emit('Fetch.requestPaused', { requestId: 'confirmar', request: q });await g.drenar();
  }, vigiar: async (...args) => { g = await vigiarRr(...args);return cenario === 'queda_apos_post' ? { ...g, resultado: new Promise(() => {}) } : g; },
  baixar: async (url, cookie) => { await access(dir + '/download.json');assert.equal(url, new URL(destino, ENTRADA_RR).href);assert.equal(cookie, 'sessao=SEGREDO_RR');gets++;if (cenario === 'get_perdido') throw Error('QUEDA_GET');return { http: 200, headers: {}, bytes: pdf }; }, limiteMs: ['sem_retorno', 'queda_apos_post'].includes(cenario) ? 100 : 2000 };
 return { opts, dir, contagens: () => ({ browsers, posts, gets, ocrs }) };
}
test('RR job emite com OCR automático, checkpoint antes do ato, PDF; replay e outro dono não reemitem', async t => {
 const f = await fixture(t), a = criarAtendimentoRr(f.opts), r = await a.consultar(p);assert.equal(r.estado, 'SUCESSO');assert.equal(r.emissao_nova, true);
 assert.deepEqual(Buffer.from(r.pdf_base64, 'base64'), pdf);assert.equal((await a.consultar(p)).emissao_nova, false);
 assert.equal((await a.recuperar({ ...p, responsavel_id: '43' })).estado, 'FALHA');assert.deepEqual(f.contagens(), { browsers: 1, posts: 1, gets: 1, ocrs: 1 });
 for (const n of ['reserva.json', 'emissao.json', 'download.json', 'resultado.json']) assert.ok(!(await readFile(f.dir + '/' + n, 'utf8')).includes('SEGREDO_RR'));
});
test('RR queda após retorno emissor permite somente GET em nova instância sem Chrome/OCR', async t => {
 const f = await fixture(t, 'queda_apos_post');assert.equal((await criarAtendimentoRr(f.opts).consultar(p)).estado, 'FALHA');
 const a = criarAtendimentoRr({ ...f.opts, emitir: false, comChrome: async () => assert.fail(), ocr: async () => assert.fail() });
 const r = await a.recuperar(p);assert.equal(r.estado, 'SUCESSO');assert.equal(r.emissao_nova, false);assert.equal(r.sha256, shaRr(pdf));
 assert.deepEqual(f.contagens(), { browsers: 1, posts: 1, gets: 1, ocrs: 1 });
});
test('RR retorno durável conclui o job mesmo se o clique CDP ficar bloqueado pelo XHR síncrono', async t => {
 const f = await fixture(t, 'clique_bloqueado');
 const r = await criarAtendimentoRr(f.opts).consultar(p);
 assert.equal(r.estado, 'SUCESSO');assert.equal(r.emissao_nova, true);
 assert.deepEqual(f.contagens(), { browsers: 1, posts: 1, gets: 1, ocrs: 1 });
});
test('RR OCR pago só opera com autorização nominal compatível e preserva custo sem nova compra no replay', async t => {
 const f = await fixture(t), local = f.opts.ocr;
 const pago = Object.assign(async (...args) => {
  assert.equal(typeof args[1], 'function');return { ...await local(...args), motor: '2CAPTCHA_IMAGE_TO_TEXT', custo_externo_reais: null, custo_usd: '0.0005' };
 }, { pago: true, fornecedor: '2captcha', limite: 1 });
 const a = criarAtendimentoRr({ ...f.opts, ocr: pago, autorizacao: { ...f.opts.autorizacao, solver_pago: true, max_tarefas: 1, fornecedor: '2captcha' } });
 const r = await a.consultar(p);assert.equal(r.estado, 'SUCESSO');assert.equal(r.custo_usd, '0.0005');assert.equal(r.custo_externo_reais, null);
 assert.equal((await a.consultar(p)).custo_usd, '0.0005');assert.equal(f.contagens().ocrs, 1);
});
for (const c of ['sem_retorno', 'get_perdido', 'ocr', 'imagem_mudou']) test('RR ' + c + ': interrupção sem repetir emissão/OCR/download', async t => {
 const f = await fixture(t, c), a = criarAtendimentoRr(f.opts);assert.equal((await a.consultar(p)).estado, 'FALHA');const antes = f.contagens();
 assert.equal((await a.consultar(p)).estado, 'FALHA');assert.equal((await a.recuperar(p)).estado, 'FALHA');assert.deepEqual(f.contagens(), antes);
});
test('RR manutenção e autorização divergente não abrem navegador nem executam OCR', async t => {
 const f = await fixture(t);assert.equal((await criarAtendimentoRr({ ...f.opts, emitir: false }).consultar(p)).estado, 'FALHA');
 assert.equal((await criarAtendimentoRr(f.opts).consultar({ ...p, pedido_id: '71725260-d1e3-5a11-b2a7-2e64bb41ec2c' })).estado, 'FALHA');
 assert.deepEqual(f.contagens(), { browsers: 0, posts: 0, gets: 0, ocrs: 0 });
 const pago = Object.assign(f.opts.ocr, { pago: true, fornecedor: '2captcha', limite: 1 });
 assert.equal((await criarAtendimentoRr({ ...f.opts, ocr: pago }).consultar(p)).estado, 'FALHA');
 assert.deepEqual(f.contagens(), { browsers: 0, posts: 0, gets: 0, ocrs: 0 });
});
test('RR duas instâncias da mesma intenção só abrem um Chrome', async t => {
 const f = await fixture(t);let entrou, liberar;const inicio = new Promise(r => { entrou = r; });let browsers = 0;
 const a = criarAtendimentoRr({ ...f.opts, comChrome: async () => { browsers++;entrou();await new Promise(r => { liberar = r; });throw Error('FIM_LOCAL'); } });
 const primeiro = a.consultar(p);await inicio;assert.equal((await criarAtendimentoRr(f.opts).consultar(p)).estado, 'FALHA');assert.equal(browsers, 1);liberar();await primeiro;
});
