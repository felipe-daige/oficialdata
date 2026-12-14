import test from 'node:test';
import assert from 'node:assert/strict';
import { EventEmitter } from 'node:events';
import { planoDf, conferirPedidoDf, vigiarDf, capturarDf, EMISSAO_DF, RELATORIO_DF } from '../src/sefaz-df/ato.mjs';

const DOC = '63112970000107';
const corpo = doc => JSON.stringify({ Identificador: '2', ArgumentoPesquisa: doc, TipoCertidao: 'C',
  FinalidadeCertidao: '21', EmiteCertidao: 'N', AreaDeSolicitacao: 'P', TurnstileToken: 'token-local' });
const relatorio = doc => 'https://ww1.receita.fazenda.df.gov.br/WPI' + RELATORIO_DF
  + '?P_Argumento_Pesquisa=' + doc + '&P_Identificador=2&P_Tipo_Certidao=1&P_Finalidade_Certidao=21';
async function fixture(t) {
  const cdp = new EventEmitter(), comandos = [];
  cdp.send = async (m, a) => { comandos.push([m, a]);return m === 'Fetch.getResponseBody'
    ? { body: Buffer.from('%PDF-original-local').toString('base64'), base64Encoded: true } : {}; };
  cdp.detach = async () => {};
  const page = { target: () => ({ createCDPSession: async () => cdp }) };
  let marcadores = 0;
  const guarda = await vigiarDf(page, planoDf(DOC), { marcarInicio: async () => { marcadores++; } });
  t.after(() => guarda.fechar());
  const evento = async e => { for (const f of cdp.listeners('Fetch.requestPaused')) await f(e); };
  return { guarda, comandos, evento, marcadores: () => marcadores };
}
test('DF restringe alvo tipo finalidade e desafio; plano não exporta token', () => {
  // Qualquer CNPJ desde 08/12/2026; formato inválido continua recusado antes de abrir o Chrome.
  assert.equal(planoDf('19.131.243/0001-97').documento, '19131243000197');
  assert.throws(() => planoDf('123'), /ALVO_DF_INVALIDO/);assert.throws(() => planoDf('00000000000000'), /ALVO_DF_INVALIDO/);
  const p = planoDf(DOC);assert.equal(p.gate_aberto, false);assert.equal(p.custo_solver, 0);
  assert.equal(conferirPedidoDf(corpo(DOC), p), true);
  assert.throws(() => conferirPedidoDf(corpo('44230464000160'), p));
  assert.throws(() => conferirPedidoDf(corpo(DOC).replace('"21"', '"17"'), p));
  assert.throws(() => conferirPedidoDf(corpo(DOC).replace('token-local', ''), p));
});
test('DF captura bytes originais após um POST e um relatório conferido', async t => {
  const f = await fixture(t);
  await f.evento({ requestId: 'p', request: { url: EMISSAO_DF, method: 'POST', postData: corpo(DOC) } });
  await f.evento({ requestId: 'r', request: { url: relatorio(DOC), method: 'GET' } });
  await f.evento({ requestId: 'r', responseStatusCode: 200, request: { url: relatorio(DOC), method: 'GET' } });
  const r = await f.guarda.esperar();assert.equal(r.estado, 'SUCESSO');assert.equal(r.bytes.toString(), '%PDF-original-local');
  assert.equal(r.posts, 1);assert.equal(r.relatorios, 1);assert.equal(f.marcadores(), 1);
});
test('DF bloqueia POST concorrente adicional antes de transmitir', async t => {
  const f = await fixture(t), evento = id => ({ requestId: id,
    request: { url: EMISSAO_DF, method: 'POST', postData: corpo(DOC) } });
  await Promise.all([f.evento(evento('p1')), f.evento(evento('p2'))]);
  assert.equal(f.marcadores(), 1);assert.equal((await f.guarda.esperar()).estado, 'FALHA');
  assert.ok(f.comandos.some(([m, d]) => m === 'Fetch.failRequest' && d.requestId === 'p2'));
});
test('DF recusa relatório de outro alvo e preflight falho não clica em emitir', async t => {
  const f = await fixture(t);
  await f.evento({ requestId: 'x', request: { url: relatorio('44230464000160'), method: 'GET' } });
  assert.equal((await f.guarda.esperar()).estado, 'FALHA');assert.equal(f.marcadores(), 0);
  let cliques = 0, fechou = false;
  const r = await capturarDf({ evaluate: async () => { cliques++; } }, DOC, { confirmo: true,
    preparar: async () => ({ pronto: false, codigo: 'VERIFICACAO_NATIVA_NAO_CONCLUIDA' }),
    vigiar: async () => ({ estado: () => ({ posts: 0 }), fechar: async () => { fechou = true; } }) });
  assert.equal(r.posts, 0);assert.equal(cliques, 0);assert.equal(fechou, true);
});
