import test from 'node:test';import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { criarVisaoSc, classeSc, celulasSc } from '../src/sefaz-sc/visao.mjs';
import { resolverNativoSc } from '../src/sefaz-sc/captcha.mjs';
test('SC classifica localmente somente categorias únicas suportadas, sem executar rede para categoria desconhecida', async () => {
 assert.equal(classeSc('Selecione todos os semáforos'), 9);assert.equal(classeSc('motorcycles'), 3);
 assert.equal(classeSc('escadas'), null);assert.equal(classeSc('carros e ônibus'), null);
 const f = await criarVisaoSc({ executar: async () => assert.fail('não pode inferir classe inexistente') });
 assert.equal((await f({ imagem: 'aW1hZ2Vt', instrucao: 'escadas', n: 9 })).estado, 'CATEGORIA_NAO_SUPORTADA');
});
test('SC caixas cruzando células são mapeadas, com limiar e sem incluir outra classe', () => {
 const r = celulasSc({ n: 16, largura: 400, altura: 400, classe: 3, deteccoes: [
  { classe: 3, score: .9, caixa: [210, 110, 330, 290] }, { classe: 2, score: .99, caixa: [0, 0, 400, 400] },
  { classe: 3, score: .3, caixa: [0, 0, 100, 100] }] });
 assert.deepEqual(r, [7, 8, 11, 12]);assert.deepEqual(celulasSc({ n: 8 }), []);
});
test('SC motor devolve hash da imagem classificada e tempo/custo sem confundir com assistência', async () => {
 const f = await criarVisaoSc({ executar: async () => ({ largura: 300, altura: 300,
  deteccoes: [{ classe: 9, score: .8, caixa: [110, 10, 140, 40] }] }) });
 const r = await f({ imagem: 'aW1hZ2Vt', instrucao: 'semáforos', n: 9 });
 assert.deepEqual(r.indices, [2]);assert.equal(r.modo, 'MODELO_LOCAL_AUTOMATICO');
 assert.equal(r.imagem_sha256, createHash('sha256').update('imagem').digest('hex'));assert.equal(r.custo_externo_reais, 0);
 await assert.rejects(criarVisaoSc({ diretorio: 'relativo' }));
});
function pagina({ mudou = false, token = true, dinamico = false } = {}) {
 let esperas = 0, cliques = 0, fotos = 0, verificacoes = 0;
 // `mudou`: as duas fotos da espera de estabilidade batem; a 3ª (antes do clique) já é outra.
 const grade = { screenshot: async () => Buffer.from((mudou && ++fotos > 2) || (dinamico && cliques) ? 'outra' : 'imagem') };
 const frame = { url: () => 'https://www.google.com/recaptcha/api2/bframe', waitForSelector: async () => {},
  $: async () => ({ evaluateHandle: async () => ({ asElement: () => grade }) }), $eval: async () => dinamico ? 'Selecione faixas de pedestre. Clique em Confirmar quando não houver mais nenhuma.' : 'semáforos',
  waitForFunction: async () => {}, $$eval: async sel => sel === '.rc-imageselect-tile img' ? ((mudou && fotos > 2) ? 'desafio-B' : 'desafio-A') : 9, evaluate: async () => 'Tente novamente.', $$: async () => Array.from({ length: 9 }, () => ({ click: async () => { cliques++; } })), click: async () => { verificacoes++; } };
 const page = { frames: () => [{ url: () => 'https://www.google.com/recaptcha/api2/anchor', click: async () => {} }, frame],
  evaluate: async () => false, waitForFunction: async () => { if (++esperas === 1 || !token) throw Error('sem token'); } };
 return { page, cliques: () => cliques, verificacoes: () => verificacoes };
}
test('SC fluxo do widget usa classificador automático da mesma imagem e confirma token nativo', async () => {
 const f = pagina(), eventos = [], classificar = await criarVisaoSc({ executar: async () => ({ largura: 300, altura: 300,
  deteccoes: [{ classe: 9, score: .9, caixa: [10, 10, 30, 50] }] }) });
 const r = await resolverNativoSc(f.page, { classificar, registrar: async (t, d) => eventos.push([t, d]) });
 assert.equal(r.estado, 'TOKEN_NATIVO');assert.equal(r.modo, 'MODELO_LOCAL_AUTOMATICO');assert.equal(f.cliques(), 1);
 assert.ok(eventos.some(([t]) => t === 'CLASSIFICACAO_AUTOMATICA'));assert.ok(!eventos.some(([t]) => t === 'CLASSIFICACAO_ASSISTIDA'));
});
test('SC recusa visual usa só a rodada autorizada que sobra e nunca passa de duas', async () => {
 const f = pagina({ token: false });let n = 0;const classificar = await criarVisaoSc({ executar: async () => { n++;return { largura: 300, altura: 300, deteccoes: [{ classe: 9, score: .9, caixa: [10, 10, 30, 50] }] }; } });
 const eventos = [];
 const r = await resolverNativoSc(f.page, { classificar, registrar: async t => eventos.push(t), esperaNovaRodadaMs: 0 });
 assert.equal(r.estado, 'DESAFIO_SC_RECUSADO_SEM_REPETICAO');assert.equal(n, 2);
 assert.equal(eventos.filter(t => t === 'NOVA_RODADA_APOS_RECUSA').length, 1);
 const g = pagina({ token: false });let m = 0;const um = await criarVisaoSc({ executar: async () => { m++;return { largura: 300, altura: 300, deteccoes: [{ classe: 9, score: .9, caixa: [10, 10, 30, 50] }] }; } });
 assert.equal((await resolverNativoSc(g.page, { classificar: um, registrar: async () => {}, limiteRodadas: 1, esperaNovaRodadaMs: 0 })).estado, 'DESAFIO_SC_RECUSADO_SEM_REPETICAO');
 assert.equal(m, 1);
});
test('SC imagem alterada antes do clique ou resposta sem confiança não envia seleção', async () => {
 const f = pagina({ mudou: true }), classificar = await criarVisaoSc({ executar: async () => ({ largura: 300, altura: 300,
  deteccoes: [{ classe: 9, score: .8, caixa: [10, 10, 30, 50] }] }) });
 assert.equal((await resolverNativoSc(f.page, { classificar, registrar: async () => {}, limiteRodadas: 1, esperaEstavelMs: 0 })).estado, 'IMAGEM_SC_MUDOU_SEM_RESPOSTA');assert.equal(f.cliques(), 0);
 const q = pagina();assert.equal((await resolverNativoSc(q.page, { classificar: async () => ({ modo: 'MODELO_LOCAL_AUTOMATICO', estado: 'CLASSIFICADO', indices: [] }), registrar: async () => {} })).estado, 'CLASSIFICACAO_SEM_CONFIANCA');assert.equal(q.cliques(), 0);
});
test('SC grade dinâmica relê células repostas sem Verificar prematuramente, respeitando limite', async () => {
 const f = pagina({ dinamico: true });let n = 0;
 const r = await resolverNativoSc(f.page, { limiteRodadas: 1, registrar: async () => {}, classificar: async d => { n++;return {
  estado: 'CLASSIFICADO', modo: 'GRID_AUTOMATICO_2CAPTCHA', indices: [1], imagem_sha256: createHash('sha256').update(Buffer.from(d.imagem, 'base64')).digest('hex'), tarefas: 1, custo_usd: .006, custo_parcial_usd: .006 }; } });
 assert.equal(r.estado, 'LIMITE_VISUAL_SEM_TOKEN');assert.equal(n, 1);assert.equal(f.verificacoes(), 0);assert.equal(r.custo_usd, .006);
});
test('SC grade dinâmica verifica só após classificação explícita sem imagens e mantém custo pago', async () => {
 const f = pagina({ dinamico: true });let n = 0;
 const r = await resolverNativoSc(f.page, { registrar: async () => {}, classificar: async d => ({
  estado: ++n === 1 ? 'CLASSIFICADO' : 'SEM_IMAGENS_CORRESPONDENTES', modo: 'GRID_AUTOMATICO_2CAPTCHA', indices: n === 1 ? [1] : [],
  imagem_sha256: createHash('sha256').update(Buffer.from(d.imagem, 'base64')).digest('hex'), tarefas: n, custo_usd: n * .006, custo_parcial_usd: n * .006 }) });
 assert.equal(r.estado, 'TOKEN_NATIVO');assert.equal(r.modo, 'GRID_AUTOMATICO_2CAPTCHA');assert.equal(n, 2);assert.equal(f.verificacoes(), 1);assert.equal(r.custo_externo_reais, null);assert.equal(r.custo_usd, .012);
});
test('SC imagem mudou na 1ª rodada: pede outro desafio, classifica de novo na 2ª e só então clica', async () => {
 const f = pagina({ mudou: true });let n = 0;const eventos = [];
 const classificar = await criarVisaoSc({ executar: async () => { n++;return { largura: 300, altura: 300, deteccoes: [{ classe: 9, score: .9, caixa: [10, 10, 30, 50] }] }; } });
 const r = await resolverNativoSc(f.page, { classificar, registrar: async t => eventos.push(t), esperaNovaRodadaMs: 0, esperaEstavelMs: 0 });
 assert.equal(r.estado, 'TOKEN_NATIVO');assert.equal(n, 2);assert.equal(f.cliques(), 1);
 assert.equal(eventos.filter(t => t === 'IMAGEM_MUDOU_NOVA_RODADA').length, 1);
});
