import test from 'node:test';
import assert from 'node:assert/strict';
import { EventEmitter } from 'node:events';
import { mkdtemp, readFile, rm, access, readdir } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { criarAtendimentoSc, cookiesDownloadSc } from '../src/sefaz-sc/certidao.mjs';
import { shaSc } from '../src/sefaz-sc/arquivos.mjs';
import { vigiarSc, ENTRADA_SC, CAMPO_DOCUMENTO_SC, CAMPO_TIPO_SC, EVENTO_BUSCAR_SC, EVENTO_GERAR_SC } from '../src/sefaz-sc/medicao.mjs';
const p = { documento: '63112970000107', responsavel_id: '42', pedido_id: 'ef180093-3f79-4042-9e14-c15736816d22' };
const token = 'CHAVE_LOCAL_EXCLUSIVA_SC_TESTE';
const pdf = await readFile(new URL('../../../tests/Fixtures/SefazSc/negativa-original.pdf', import.meta.url));
const url = 'https://sat.sef.sc.gov.br/tax.NET/Sat.CtaCte.Web/ExibirCertidaoDebitosFiscais.ashx?rq=OPACO_LOCAL';
const script = JSON.stringify({ text: `Certidão de débitos fiscais criada com sucesso. '${url}'` });
const bytes = Buffer.from(`${script.length}|scriptStartupBlock|id|${script}|`);
const htmlLista = 'Lista de CNDs já emitidas para o contribuinte 63.112.970/0001-07 <a id="Body_Main_Main_ctnResultado_btnGerarCnd" href="' + EVENTO_GERAR_SC + '">Solicitar nova CND</a>';
const listaBytes = Buffer.from(`${htmlLista.length}|updatePanel|id|${htmlLista}|`);
async function fixture(t, cenario = '') {
 const base = await mkdtemp(tmpdir() + '/sc-job-');t.after(() => rm(base, { recursive: true, force: true }));
 const dir = base + '/' + shaSc('SC:' + p.pedido_id), cdp = new EventEmitter();let browsers = 0, posts = 0, gets = 0, guarda;
 cdp.detach = async () => {};
 cdp.send = async (m, d) => {
  if (m === 'Fetch.getResponseBody') return { body: (cenario.startsWith('lista') && d.requestId === 'retorno' ? listaBytes : bytes).toString('base64'), base64Encoded: true };
  if (m === 'Fetch.continueRequest' && ['pedido', 'nova'].includes(d.requestId)) {
   if (d.requestId === 'nova') { await access(dir + '/emissao.json');assert.ok((await readdir(dir)).some(n => n.endsWith('-CHECKPOINT_PRE_EMISSAO.enc'))); }
   await access(dir + '/consulta.json');assert.ok((await readdir(dir)).some(n => n.endsWith('-CHECKPOINT_PRE_CONSULTA.enc')));posts++;
  }
  return {};
 };
 const page = { target: () => ({ createCDPSession: async () => cdp }), browserContext: () => ({ cookies: async () => [
  { domain: 'sat.sef.sc.gov.br', path: '/', name: 'sessao', value: 'SEGREDO_LOCAL' }] }), close: async () => {} };
 const opts = { base, token, emitir: true, autorizacao: { ...p, max_posts: cenario.startsWith('lista') ? 2 : 1, solver_pago: false },
  comChrome: async (_r, f) => { browsers++;return f(page); }, preparar: async () => {},
  resolver: async () => ({ estado: cenario === 'captcha' ? 'DESAFIO_VISUAL_PENDENTE' : 'TOKEN_NATIVO' }),
  vigiar: async (...args) => { guarda = await vigiarSc(...args);return guarda; },
  submeter: async () => {
   const dados = new URLSearchParams({ [CAMPO_DOCUMENTO_SC]: p.documento, [CAMPO_TIPO_SC]: '2', __EVENTTARGET: EVENTO_BUSCAR_SC,
    __VIEWSTATE: 'OPACO', __EVENTVALIDATION: 'OPACO', 'g-recaptcha-response': 'TOKEN_NATIVO_LOCAL_VINTE_CARACTERES' });
   const request = { method: 'POST', url: ENTRADA_SC, postData: dados.toString() };
   cdp.emit('Fetch.requestPaused', { requestId: 'pedido', request });await guarda.drenar();
   if (cenario !== 'sem_retorno') { cdp.emit('Fetch.requestPaused', { requestId: 'retorno', request, responseStatusCode: 200 });await guarda.drenar(); }
   if (cenario === 'crash_apos_post') throw Error('CRASH_LOCAL');
  }, limiteEsperaMs: 10,
  submeterNova: async () => {
   const request = { method: 'POST', url: ENTRADA_SC, postData: new URLSearchParams({ __EVENTTARGET: EVENTO_GERAR_SC, __EVENTARGUMENT: '', __VIEWSTATE: 'ATUAL', __EVENTVALIDATION: 'ATUAL' }).toString() };
   cdp.emit('Fetch.requestPaused', { requestId: 'nova', request });await guarda.drenar();
   if (cenario !== 'lista_sem_retorno') { cdp.emit('Fetch.requestPaused', { requestId: 'nova-retorno', request, responseStatusCode: 200 });await guarda.drenar(); }
   if (cenario === 'lista_crash_apos_emissao') throw Error('CRASH_APOS_EMISSAO_LOCAL');
  },
  baixar: async (u, cookie) => {
   assert.equal(u, url);assert.equal(cookie, 'sessao=SEGREDO_LOCAL');await access(dir + '/download.json');gets++;
   if (cenario === 'get_perdido') throw Error('CRASH_DOWNLOAD_LOCAL');
   return { http: 200, headers: {}, bytes: pdf };
  } };
 return { opts, dir, counts: () => ({ browsers, posts, gets }) };
}
test('SC job checkpoint antes do único POST e GET, original; replay sem browser e dono isolado', async t => {
 const f = await fixture(t), a = criarAtendimentoSc(f.opts), r = await a.consultar(p);
 assert.equal(r.estado, 'SUCESSO');assert.equal(r.emissao_nova, true);assert.deepEqual(Buffer.from(r.pdf_base64, 'base64'), pdf);
 assert.equal((await a.consultar(p)).emissao_nova, false);assert.equal((await a.recuperar({ ...p, responsavel_id: '43' })).estado, 'FALHA');
 assert.deepEqual(f.counts(), { browsers: 1, posts: 1, gets: 1 });
 for (const n of ['consulta.json', 'download.json', 'resultado.json']) assert.ok(!(await readFile(f.dir + '/' + n, 'utf8')).includes('SEGREDO_LOCAL'));
});
test('SC crash após POST: nova instância recupera somente GET pareado, nunca nova emissão', async t => {
 const f = await fixture(t, 'crash_apos_post');assert.equal((await criarAtendimentoSc(f.opts).consultar(p)).estado, 'FALHA');
 const r = await criarAtendimentoSc({ ...f.opts, emitir: false, comChrome: async () => assert.fail() }).recuperar(p);
 assert.equal(r.estado, 'SUCESSO');assert.equal(r.emissao_nova, false);assert.equal(r.sha256, shaSc(pdf));assert.deepEqual(f.counts(), { browsers: 1, posts: 1, gets: 1 });
});
test('SC recuperação de original dispensa classificador automático, mesmo indisponível', async t => {
 const f = await fixture(t);await criarAtendimentoSc(f.opts).consultar(p);
 const r = await criarAtendimentoSc({ ...f.opts, emitir: false, classificar: async () => assert.fail('não chamar modelo'), comChrome: async () => assert.fail('não abrir Chrome') }).recuperar(p);
 assert.equal(r.estado, 'SUCESSO');assert.equal(r.emissao_nova, false);assert.deepEqual(f.counts(), { browsers: 1, posts: 1, gets: 1 });
});
test('SC lista existente exige segundo evento nominal, checkpoint antes da única emissão e nenhum replay', async t => {
 const f = await fixture(t, 'lista'), a = criarAtendimentoSc(f.opts), r = await a.consultar(p);
 assert.equal(r.estado, 'SUCESSO');assert.equal(r.emissao_nova, true);
 assert.equal((await a.consultar(p)).emissao_nova, false);assert.deepEqual(f.counts(), { browsers: 1, posts: 2, gets: 1 });
});
for (const c of ['sem_retorno', 'get_perdido', 'captcha', 'lista_sem_retorno']) test('SC ' + c + ': indeterminação não reenvia POST/captcha/GET', async t => {
 const f = await fixture(t, c), a = criarAtendimentoSc(f.opts);assert.equal((await a.consultar(p)).estado, 'FALHA');
 const antes = f.counts();assert.equal((await a.consultar(p)).estado, 'FALHA');assert.equal((await a.recuperar(p)).estado, 'FALHA');assert.deepEqual(f.counts(), antes);
});
test('SC queda após segunda resposta recupera só GET da emissão, não usa a lista como documento', async t => {
 const f = await fixture(t, 'lista_crash_apos_emissao');assert.equal((await criarAtendimentoSc(f.opts).consultar(p)).estado, 'FALHA');
 const r = await criarAtendimentoSc({ ...f.opts, emitir: false, comChrome: async () => assert.fail() }).recuperar(p);
 assert.equal(r.estado, 'SUCESSO');assert.equal(r.emissao_nova, false);assert.deepEqual(f.counts(), { browsers: 1, posts: 2, gets: 1 });
});
test('SC exclusão por intenção recusa concorrente antes de segundo navegador', async t => {
 const f = await fixture(t);let entrou, liberar;const inicio = new Promise(r => { entrou = r; });let browsers = 0;
 const a = criarAtendimentoSc({ ...f.opts, comChrome: async () => { browsers++;entrou();await new Promise(r => { liberar = r; });throw Error('FIM_LOCAL'); } });
 const primeiro = a.consultar(p);await inicio;assert.equal((await a.consultar(p)).estado, 'FALHA');
 assert.equal(browsers, 1);liberar();await primeiro;
});
test('SC autorização nominal e manutenção recusam outra intenção antes de abrir navegador', async t => {
 const f = await fixture(t);assert.equal((await criarAtendimentoSc({ ...f.opts, emitir: false }).consultar(p)).estado, 'FALHA');
 assert.equal((await criarAtendimentoSc(f.opts).consultar({ ...p, pedido_id: 'ef180093-3f79-4042-9e14-c15736816d23' })).estado, 'FALHA');
 assert.deepEqual(f.counts(), { browsers: 0, posts: 0, gets: 0 });
});
test('SC autorização só de GridTask sem emissão não habilita job emissor', async t => {
 const f = await fixture(t), classificar = async () => assert.fail('não gastar');classificar.pago = true;classificar.limite = 2;
 const r = await criarAtendimentoSc({ ...f.opts, classificar, autorizacao: { ...f.opts.autorizacao, solver_pago: true, maximo_tarefas: 2, emissao: false } }).consultar(p);
 assert.equal(r.estado, 'FALHA');assert.deepEqual(f.counts(), { browsers: 0, posts: 0, gets: 0 });
});
test('SC job local conserva custoUSD sem inventar conversão em reais, inclusive na recuperação', async t => {
 const f = await fixture(t), classificar = async () => assert.fail('transporte simulado');classificar.pago = true;classificar.limite = 1;
 const a = criarAtendimentoSc({ ...f.opts, classificar, autorizacao: { ...f.opts.autorizacao, solver_pago: true, maximo_tarefas: 1, emissao: true },
  resolver: async () => ({ estado: 'TOKEN_NATIVO', custo_externo_reais: null, custo_usd: .006, custo_parcial_usd: .006 }) });
 const r = await a.consultar(p);assert.equal(r.estado, 'SUCESSO');assert.equal(r.custo_externo_reais, null);assert.equal(r.custo_captcha_usd, .006);
 const x = await a.recuperar(p);assert.equal(x.custo_captcha_usd, .006);assert.equal(x.emissao_nova, false);assert.deepEqual(f.counts(), { browsers: 1, posts: 1, gets: 1 });
});
test('SC orçamento de uma tarefa chega ao resolver: grade reposta encerra com custo sem pedir segunda tarefa', async t => {
 const f = await fixture(t), classificar = async () => assert.fail('não comprar no teste');
 classificar.pago = true;classificar.limite = 1;let chamadas = 0;
 const a = criarAtendimentoSc({ ...f.opts, classificar,
  autorizacao: { ...f.opts.autorizacao, solver_pago: true, maximo_tarefas: 1, emissao: true },
  resolver: async (_page, opts) => { chamadas++;assert.equal(opts.limiteRodadas, 1);
   return { estado: 'LIMITE_VISUAL_SEM_TOKEN', tarefas: 1, custo_usd: .006, custo_externo_reais: null }; } });
 const r = await a.consultar(p);assert.equal(r.codigo, 'SC_DESAFIO_NAO_CONCLUIDO_SEM_SUBMISSAO');
 const captura = JSON.parse(await readFile(f.dir + '/captcha.json', 'utf8'));
 assert.equal(captura.custo_usd, .006);assert.equal(captura.tarefas, 1);
 assert.equal((await a.consultar(p)).estado, 'FALHA');assert.equal(chamadas, 1);
 assert.deepEqual(f.counts(), { browsers: 1, posts: 0, gets: 0 });
});
test('SC cookies somente host/path válidos, renovação e exclusão nativas; nunca cookie alheio', () => {
 const cookies = [{ domain: '.sef.sc.gov.br', path: '/', name: 'pai', value: 'ok' },
  { domain: 'outro.sef.sc.gov.br', path: '/', name: 'outro', value: 'NUNCA' },
  { domain: 'sat.sef.sc.gov.br', path: '/outra', name: 'path', value: 'NUNCA' }];
 const h = v => ({ name: 'Set-Cookie', value: v });
 assert.equal(cookiesDownloadSc(cookies, [h('nova=sim; Path=/'), h('externa=NUNCA; Domain=outro.gov.br'), h('pai=; Max-Age=0; Path=/')], url), 'nova=sim');
});
