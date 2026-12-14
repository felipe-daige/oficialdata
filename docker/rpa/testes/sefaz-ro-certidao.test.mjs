import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, rm, readdir } from 'node:fs/promises';
import { join } from 'node:path';
import { conferirIntencaoRo, lerResultadoRo, criarAtendimentoRo, criarAutorizacaoAutonomaRo, criarOcrRo } from '../src/sefaz-ro/certidao.mjs';
import { ENTRADA_RO, RESULTADO_RO } from '../src/sefaz-ro/medicao.mjs';

const ID = '3655862b-5c4c-4e87-8f6f-f572c557dc6e';
// Texto real (09/12/2026, CNPJ da casa), sem formatação.
const NEGATIVA = 'Governo do Estado de Rondônia Secretaria de Estado de Finanças CERTIDÃO NEGATIVA DE TRIBUTOS ESTADUAIS Certidão Número: 20265599919863 Código de Controle: 599919863 Inscrição Estadual: CNPJ/CPF: 63112970000107 Nome ou Razão Social: Não inscrito na SEFIN/RO Ressalvado seu direito ... certifica, que na presente data NÃO CONSTAM débitos vencidos do interessado ... Emitida em.: 09/12/2026 13:11:55 Validade....: 09/03/2027';

test('intenção RO: CNPJ ou CPF válido, tipo do formulário pelo tamanho', () => {
  assert.equal(conferirIntencaoRo({ documento: '63.112.970/0001-07', pedido_id: ID, responsavel_id: 1 }).tipo, '3');
  assert.equal(conferirIntencaoRo({ documento: '52998224725', pedido_id: ID, responsavel_id: '1' }).tipo, '2');
  for (const c of [{ documento: '63112970000108', pedido_id: ID, responsavel_id: '1' }, { documento: '63112970000107', pedido_id: 'x', responsavel_id: '1' },
    { documento: '63112970000107', pedido_id: ID, responsavel_id: '1', extra: 1 }]) assert.throws(() => conferirIntencaoRo(c));
});

test('leitura da certidão RO: negativa, número, controle, datas e alvo', () => {
  const r = lerResultadoRo(NEGATIVA, '63112970000107');
  assert.deepEqual(r, { numero: '20265599919863', controle: '599919863', documento: '63112970000107', emitida: '09/12/2026 13:11:55',
    validade: '09/03/2027', situacao: 'NEGATIVA', confere: true });
  assert.equal(lerResultadoRo(NEGATIVA, '19131243000197').confere, false);
  assert.equal(lerResultadoRo('Formulário reinicializado', '63112970000107').situacao, null);
});

function pagina({ texto = NEGATIVA, url = RESULTADO_RO, valor = '63112970000107' } = {}) {
  const r = { cliques: [], digitados: [] };
  let atual = ENTRADA_RO;
  r.page = {
    on: () => {}, goto: async () => {}, select: async () => {}, click: async s => { r.cliques.push(s); }, type: async (s, v) => { r.digitados.push([s, v]); },
    $eval: async () => valor, $: async () => ({ screenshot: async () => Buffer.from('png') }),
    waitForNavigation: async () => { atual = url; }, url: () => atual, evaluate: async () => texto,
    content: async () => '<html>' + texto + '</html>', pdf: async () => Buffer.from('%PDF-1.4 impressao'),
  };
  return r;
}
async function fixture(t, opts = {}) {
  const base = await mkdtemp('/tmp/ro-');t.after(() => rm(base, { recursive: true, force: true }));
  const f = pagina(opts);let ocr = 0;
  const a = criarAtendimentoRo({ base, emitir: true, autorizacao: async p => ({ pedido_id: p.pedido_id, documento: p.documento }),
    ocr: async () => { ocr++;return { estado: 'LEITURA_AUTOMATICA', texto: opts.leitura ?? '8pz6', custo_usd: '0.0055' }; },
    comChrome: async (_r, fn) => fn(f.page) });
  return { a, f, base, ocr: () => ocr };
}
const pedido = { documento: '63112970000107', pedido_id: ID, responsavel_id: '1' };

test('emissão RO: um envio, HTML original e PDF de impressão; repetir só recupera', async t => {
  const x = await fixture(t);
  const r = await x.a.consultar(pedido);
  assert.equal(r.estado, 'SUCESSO');assert.equal(r.situacao, 'NEGATIVA');assert.equal(r.certidao_numero, '20265599919863');
  assert.equal(r.emissao_nova, true);assert.ok(r.html_base64 && r.pdf_base64);
  assert.equal(x.f.cliques.filter(c => c === '[name="Submit2"]').length, 1);
  const de_novo = await x.a.consultar(pedido);
  assert.equal(de_novo.estado, 'SUCESSO');assert.equal(de_novo.emissao_nova, false);assert.equal(x.ocr(), 1);
  assert.equal(x.f.cliques.filter(c => c === '[name="Submit2"]').length, 1);
});

test('OCR sem leitura não envia; resultado que não confere não reenvia', async t => {
  const semLeitura = await fixture(t, { leitura: '' });
  assert.equal((await semLeitura.a.consultar(pedido)).codigo, 'RO_OCR_SEM_LEITURA_SEM_ENVIO');
  assert.ok(!semLeitura.f.cliques.includes('[name="Submit2"]'));
  const outro = await fixture(t, { texto: 'Formulário reinicializado', url: ENTRADA_RO });
  assert.equal((await outro.a.consultar(pedido)).codigo, 'RO_RESULTADO_NAO_CONFERIDO_SEM_REENVIO');
  assert.equal((await outro.a.consultar(pedido)).codigo, 'RO_SEM_RESULTADO_GRAVADO');
  assert.equal(outro.f.cliques.filter(c => c === '[name="Submit2"]').length, 1);
});

test('sem autorização ou OCR: nada é reservado', async t => {
  const base = await mkdtemp('/tmp/ro-');t.after(() => rm(base, { recursive: true, force: true }));
  const a = criarAtendimentoRo({ base, emitir: true, autorizacao: async () => null, ocr: async () => ({}), comChrome: async () => assert.fail('sem navegador') });
  assert.equal((await a.consultar(pedido)).codigo, 'RO_SEM_AUTORIZACAO_OU_OCR');
  assert.deepEqual(await readdir(base), []);
});

test('autorização autônoma RO respeita o teto do mês', async () => {
  let livro = '';
  const aut = criarAutorizacaoAutonomaRo({ livro: '/x', tetoUsd: 0.02, agora: () => Date.parse('2026-12-09T17:00:00Z'), ler: async () => livro, anexar: async (_f, l) => { livro += l; } });
  assert.ok(await aut({ pedido_id: 'a', documento: '1' }));assert.ok(await aut({ pedido_id: 'b', documento: '1' }));
  assert.equal(await aut({ pedido_id: 'c', documento: '1' }), null);
});

test('OCR RO aguenta consulta ilegível e devolve texto em minúsculas', async () => {
  const seq = [{ errorId: 0, taskId: 1 }, 'HTML', { status: 'ready', cost: '0.0055', solution: { text: '8PZ6' } }];
  const fetchImpl = async () => { const r = seq.shift();return { json: async () => { if (r === 'HTML') throw SyntaxError('<');return r; } }; };
  let t = 0;
  const ler = criarOcrRo({ chave: 'k'.repeat(32), fetchImpl, dormir: async () => {}, agora: () => (t += 1000) });
  assert.deepEqual(await ler(Buffer.from('png')), { estado: 'LEITURA_AUTOMATICA', texto: '8pz6', custo_usd: '0.0055' });
});

test('livro de gasto ilegível ou sem pasta: recusa sem ato e sem reserva', async t => {
  const base = await mkdtemp('/tmp/ro-');t.after(() => rm(base, { recursive: true, force: true }));
  const a = criarAtendimentoRo({ base, emitir: true, autorizacao: async () => { throw Error('ENOENT'); }, ocr: async () => ({}), comChrome: async () => assert.fail('sem navegador') });
  assert.equal((await a.consultar(pedido)).codigo, 'RO_AUTORIZACAO_INDISPONIVEL_SEM_ATO');
  assert.deepEqual(await readdir(base), []);
});
