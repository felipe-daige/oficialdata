import test from 'node:test';import assert from 'node:assert/strict';import { resolverCaptchaAl } from '../src/sefaz-al/captcha.mjs';
function fixture(estados) { let rounds = 0;return { estadoToken: async () => ({ estado: 'pendente' }), armarCaixa: async () => {}, quadroDesafio: () => ({}),
 lerRodada: async () => ({ forma: 'canvas', imagem: 'RECORTE_SEM_DOCUMENTO' }), enunciadoDe: async () => 'Instrução pública', responderDesafio: async () => ({ estado: estados[rounds++] }) }; }
test('AL duas rodadas classificadas na mesma aba registram custo e não criam terceira tarefa', async () => {
 let n = 0;const eventos = [];const r = await resolverCaptchaAl({}, { driver: fixture(['OUTRA_RODADA', 'TOKEN']), registrar: async (t, d) => eventos.push([t, d]),
 classificar: async p => { assert.equal(eventos.at(-1)[0], 'RESERVA_CLASSIFICACAO');assert.equal(p.tipo, 'CoordinatesTask');n++;return { resposta: [{ x: 1, y: 2 }], custo_usd: '0.006' }; } });
 assert.equal(n, 2);assert.equal(r.estado, 'TOKEN_NATIVO');assert.equal(r.custo_usd, 0.012);
});
test('AL limite, recusa ou resposta ausente interrompem sem outro solver', async () => {
 for (const estados of [['OUTRA_RODADA', 'OUTRA_RODADA'], ['RECUSADO']]) { let n = 0;
  const r = await resolverCaptchaAl({}, { driver: fixture(estados), registrar: async () => {}, classificar: async () => { n++;return { resposta: [], custo_usd: '0.006' }; } });
  assert.ok(n <= 2);assert.notEqual(r.estado, 'TOKEN_NATIVO');
 }
 const r = await resolverCaptchaAl({}, { driver: fixture([]), registrar: async () => {}, classificar: async () => ({}) });assert.equal(r.tarefas, 1);assert.equal(r.custo_usd, null);
});
test('AL falha ao persistir impede tarefa paga e token nativo pronto dispensa classificação', async () => {
 await assert.rejects(resolverCaptchaAl({}, { driver: fixture([]), registrar: async () => { throw Error('disco'); }, classificar: () => assert.fail() }));
 const d = fixture([]);d.estadoToken = async () => ({ estado: 'pronto' });
 const r = await resolverCaptchaAl({}, { driver: d, registrar: async () => {}, classificar: () => assert.fail() });assert.equal(r.tarefas, 0);
});
