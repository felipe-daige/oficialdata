import test from 'node:test';
import assert from 'node:assert/strict';
import { EventEmitter } from 'node:events';
import { mkdtemp, readFile, rm, access } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { criarAtendimentoAl } from '../src/sefaz-al/certidao.mjs';
import { EMISSAO_AL, VALIDACAO_AL } from '../src/sefaz-al/medicao.mjs';
import { diretorioAl } from '../src/sefaz-al/arquivos.mjs';
import { adquirirTravaAl } from '../src/sefaz-al/trava.mjs';
import { criarClassificadorAl } from '../src/sefaz-al/classificador.mjs';
const pdf = await readFile(new URL('../../../tests/Fixtures/SefazAl/negativa-original.pdf', import.meta.url));
const p = { documento: '63112970000107', pedido_id: 'ef180093-3f79-4042-9e14-c15736816d22', responsavel_id: '42' };
const token = 'CHAVE_LOCAL_EXCLUSIVA_DO_TESTE';
async function fixture(t, cenario = '') {
  const base = await mkdtemp(tmpdir() + '/al-job-');t.after(() => rm(base, { recursive: true, force: true }));
  const { dir } = diretorioAl(base, p), cdp = new EventEmitter();let browser = 0, posts = 0, fechado = 0, transmitido = false;
  const bytes = Buffer.from(JSON.stringify({ conteudo: pdf.toString('base64') }));
  cdp.send = async (m, d) => {
    if (m === 'Fetch.getResponseBody') return { body: (d.requestId.startsWith('e') ? bytes : Buffer.from(JSON.stringify({ success: cenario !== 'validacao_recusada' && cenario !== 'success_false' }))).toString('base64'), base64Encoded: true };
    if (m === 'Fetch.continueRequest' && d.requestId === 'e1' && !transmitido) {
      await access(dir + '/emissao.json');
      const nomes = await (await import('node:fs/promises')).readdir(dir);assert.ok(nomes.some(n => n.endsWith('-CHECKPOINT_PRE_EMISSAO.enc')));posts++;transmitido = true;
    }
    return {};
  };cdp.detach = async () => {};
  const page = { target: () => ({ createCDPSession: async () => cdp }), close: async () => { fechado++; }, browserContext: () => ({ cookies: async () => [{ name: 'teste', value: 'SEGREDO_NUNCA_EM_CLARO' }] }) };
  let guarda;
  const evento = async (url, method, postData, response = false) => {
    cdp.emit('Fetch.requestPaused', { requestId: url === EMISSAO_AL ? 'e1' : 'v1', request: { url, method, postData }, ...(response ? { responseStatusCode: url === VALIDACAO_AL && cenario === 'validacao_recusada' ? 403 : 200 } : {}) });
    await guarda.drenar();
  };
  // RequestId fixo emissor para conferir persistência anterior à transmissão.
  const emitir = async response => {
    cdp.emit('Fetch.requestPaused', { requestId: 'e1', request: { url: EMISSAO_AL, method: 'POST', postData: JSON.stringify({ numeroDocumento: p.documento, tipoDocumento: 'CNPJ' }) }, ...(response ? { responseStatusCode: 200 } : {}) });await guarda.drenar();
  };
  const opts = { base, token, emitir: true, autorizacao: { ...p, maximo_tarefas: 2 }, classificar: async () => assert.fail('classificador real proibido no teste'),
    comChrome: async (_rotulo, f) => { browser++;return f(page); }, preparar: async () => {},
    resolver: async () => { await evento(VALIDACAO_AL, 'POST', 'TOKEN_LOCAL_NATIVO_COM_VINTE_CARACTERES');await evento(VALIDACAO_AL, 'POST', 'TOKEN_LOCAL_NATIVO_COM_VINTE_CARACTERES', true);return { estado: 'TOKEN_NATIVO', custo_usd: '0.012', tarefas: 2 }; },
    submeter: async () => { await emitir(false);if (cenario !== 'sem_resposta') await emitir(true);if (cenario === 'crash_apos_resposta') throw Error('CRASH_LOCAL'); }, limiteEsperaMs: 20,
    vigiar: async (...args) => { guarda = await (await import('../src/sefaz-al/medicao.mjs')).vigiarAl(...args);return guarda; } };
  return { base, dir, opts, chamar: () => criarAtendimentoAl(opts), contagens: () => ({ browser, posts, fechado }) };
}
test('AL job preserva checkpoint antes do POST e entrega original, replays não emitem e outros donos são recusados', async t => {
  const f = await fixture(t), a = f.chamar();const r = await a.consultar(p);
  assert.equal(r.estado, 'SUCESSO');assert.deepEqual(Buffer.from(r.pdf_base64, 'base64'), pdf);assert.equal(r.emissao_nova, true);
  assert.equal((await a.consultar(p)).emissao_nova, false);assert.equal((await a.recuperar({ ...p, responsavel_id: '43' })).estado, 'FALHA');
  assert.equal((await a.consultar({ ...p, documento: '44230464000160' })).estado, 'FALHA');
  assert.deepEqual(f.contagens(), { browser: 1, posts: 1, fechado: 1 });
  assert.ok(!(await readFile(f.dir + '/reserva.json', 'utf8')).includes('SEGREDO'));
});
test('AL resposta cifrada recupera após falha anterior ao arquivamento, em nova instância e sem navegador', async t => {
  const f = await fixture(t, 'crash_apos_resposta');assert.equal((await f.chamar().consultar(p)).estado, 'FALHA');
  const r = await criarAtendimentoAl({ base: f.base, token, comChrome: async () => assert.fail() }).recuperar(p);
  assert.equal(r.estado, 'SUCESSO');assert.equal(r.recuperacao, 'CHECKPOINT_LOCAL_SEM_ORIGEM');assert.equal(r.emissao_nova, false);
  assert.deepEqual(Buffer.from(r.pdf_base64, 'base64'), pdf);assert.equal(f.contagens().posts, 1);
});
test('AL resultado indeterminado não reenvia emissão nem classifica novamente', async t => {
  const f = await fixture(t, 'sem_resposta'), a = f.chamar();assert.equal((await a.consultar(p)).estado, 'FALHA');
  assert.equal((await a.consultar(p)).estado, 'FALHA');assert.equal((await a.recuperar(p)).estado, 'FALHA');
  assert.equal(f.contagens().browser, 1);assert.equal(f.contagens().posts, 1);
});
test('AL validação 200 com success:false segue o portal e emite uma vez', async t => {
  const f = await fixture(t, 'success_false'), r = await f.chamar().consultar(p);
  assert.equal(r.estado, 'SUCESSO');assert.equal(f.contagens().posts, 1);
});
test('AL validação recusada pela origem (HTTP 403) encerra job, não emite e replay não reclassifica', async t => {
  const f = await fixture(t, 'validacao_recusada'), a = f.chamar();
  assert.equal((await a.consultar(p)).codigo, 'AL_VALIDACAO_RECUSADA_SEM_EMISSAO');
  assert.equal((await a.consultar(p)).estado, 'FALHA');
  assert.equal(f.contagens().posts, 0);assert.equal(f.contagens().browser, 1);
  await assert.rejects(access(f.dir + '/emissao.json'));
});
test('AL concorrência mesma intenção não entra no browser e autorização consumida não cobre outra intenção', async t => {
  const f = await fixture(t);let liberar, entrou;const inicio = new Promise(r => { entrou = r; });
  const a = criarAtendimentoAl({ ...f.opts, comChrome: async () => { entrou();await new Promise(r => { liberar = r; });throw Error(); } });
  const primeiro = a.consultar(p);await inicio;
  assert.equal((await a.consultar(p)).estado, 'FALHA');
  assert.equal((await a.consultar({ ...p, pedido_id: 'ef180093-3f79-4042-9e14-c15736816d23' })).codigo, 'AL_AUTORIZACAO_CLASSIFICACAO_AUSENTE');
  liberar();await primeiro;
});
test('AL flock exclui entre instâncias e arquivo persistente não bloqueia recuperação após liberação', async t => {
  const dir = await mkdtemp(tmpdir() + '/al-trava-');t.after(() => rm(dir, { recursive: true, force: true }));
  const liberar = await adquirirTravaAl(dir + '/operacao.lock');await assert.rejects(adquirirTravaAl(dir + '/operacao.lock'));
  await liberar();const segunda = await adquirirTravaAl(dir + '/operacao.lock');await segunda();
});
test('AL classificador não envia identidade ou cookies e não repete createTask em falha', async () => {
  const pedidos = [];const classificar = criarClassificadorAl({ chave: token, dormir: async () => {}, fetchImpl: async (u, o) => {
    pedidos.push([u, JSON.parse(o.body)]);return { ok: true, json: async () => u.endsWith('/createTask') ? { taskId: 123 } : { status: 'ready', cost: '0.006', solution: { coordinates: [{ x: 3, y: 4 }] } } };
  } });
  const r = await classificar({ tipo: 'CoordinatesTask', imagem: 'aW1hZ2Vt', instrucao: 'Imagem local', documento: p.documento, cookies: 'PROIBIDO' });
  assert.equal(r.custo_usd, '0.006');assert.equal(pedidos.length, 2);assert.ok(!JSON.stringify(pedidos).includes(p.documento));assert.ok(!JSON.stringify(pedidos).includes('PROIBIDO'));
  let n = 0;const falha = criarClassificadorAl({ chave: token, fetchImpl: async () => { n++;throw Error(); } });
  await assert.rejects(falha({ tipo: 'CoordinatesTask', imagem: 'aW1hZ2Vt', instrucao: 'Imagem local' }));assert.equal(n, 1);
});

test('AL recupera vínculo histórico sem campoestado e conserva proveniência de reuso', async t => {
 const f = await fixture(t);await f.chamar().consultar(p);
 const { writeFile } = await import('node:fs/promises');
 const meta = JSON.parse(await readFile(f.dir + '/resultado.json', 'utf8'));delete meta.estado;meta.proveniencia = 'REUSO_ARTEFATO_REAL_PREEXISTENTE';
 await writeFile(f.dir + '/resultado.json', JSON.stringify(meta));
 const r = await f.chamar().recuperar(p);assert.equal(r.estado, 'SUCESSO');assert.equal(r.proveniencia, 'REUSO_ARTEFATO_REAL_PREEXISTENTE');assert.equal(r.emissao_nova, false);
});
