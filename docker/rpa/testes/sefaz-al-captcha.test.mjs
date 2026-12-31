import test from 'node:test';import assert from 'node:assert/strict';import { resolverCaptchaAl } from '../src/sefaz-al/captcha.mjs';
function fixture(estados) { let rounds = 0;return { estadoToken: async () => ({ estado: 'pendente' }), armarCaixa: async () => {}, quadroDesafio: () => ({}),
 ENUNCIADOS_TRATAVEIS: [{ re: /^Instrução pública$/ }],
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

test('AL enunciado singular impõe um clique e recusa dois pontos antes de responder ao desafio', async () => {
 let clicou = false, maximo;
 const driver = { estadoToken: async () => ({ estado: 'pendente' }), armarCaixa: async () => {}, quadroDesafio: () => ({}),
   ENUNCIADOS_TRATAVEIS: [{ re: /ícone que é diferente/i }],
   lerRodada: async () => ({ forma: 'canvas', imagem: 'aW1hZ2Vt' }), enunciadoDe: async () => 'Clique no ícone que é diferente',
   responderDesafio: async () => { clicou = true; } };
 const r = await resolverCaptchaAl({}, { driver, registrar: async () => {}, classificar: async p => { maximo = p.maximo_cliques;return { custo_usd: '0.006', resposta: [{ x: 3, y: 4 }, { x: 5, y: 6 }] }; } });
 assert.equal(maximo, 1);assert.equal(clicou, false);assert.equal(r.estado, 'CLASSIFICACAO_FORA_DO_ENUNCIADO');assert.equal(r.tarefas, 1);
});

test('AL guarda PNG retornado como Uint8Array e não confunde aviso oculto com erro visível', async () => {
 const png = new Uint8Array([137, 80, 78, 71, 13, 10, 26, 10]);let captura;
 const driver = { estadoToken: async () => ({ estado: 'pendente' }), armarCaixa: async () => {}, quadroDesafio: () => ({}),
  ENUNCIADOS_TRATAVEIS: [{ re: /laços fechados/i }],
  lerRodada: async () => ({ forma: 'canvas', imagem: 'aW1hZ2Vt' }), enunciadoDe: async () => 'Clique nos laços fechados', responderDesafio: async () => ({ estado: 'OUTRA_RODADA' }) };
 const r = await resolverCaptchaAl({ screenshot: async () => png }, { driver, limite: 1, registrar: async (t, d) => { if (t === 'RETORNO_NATIVO') captura = d; }, classificar: async () => ({ custo_usd: '0.006', resposta: [{ x: 1, y: 1 }] }) });
 assert.equal(captura.tela, Buffer.from(png).toString('base64'));assert.equal(captura.erro_visivel, false);assert.equal(r.estado, 'ORCAMENTO_ESGOTADO_SEM_REPETICAO');
});
test('AL imagem alterada durante tarefa paga não recebe coordenadas antigas nem nova tarefa', async () => {
 let leituras = 0, tarefas = 0, cliques = 0;const d = fixture([]);
 d.lerRodada = async () => ({ forma: 'canvas', imagem: ++leituras === 1 ? 'ANTIGA' : 'NOVA', assinatura: String(leituras), caixa: { x: 0, y: 0, width: 500, height: 470 } });
 d.responderDesafio = async () => { cliques++; };
 const r = await resolverCaptchaAl({}, { driver: d, registrar: async () => {}, classificar: async () => { tarefas++;return { resposta: [{ x: 10, y: 10 }], custo_usd: '0.006' }; } });
 assert.equal(r.estado, 'IMAGEM_MUDOU_SEM_RESPOSTA');assert.equal(tarefas, 1);assert.equal(cliques, 0);assert.equal(r.custo_usd, .006);
});
test('AL imagem animada não homologada não consome tarefa paga', async () => {
 const d = fixture([]);d.lerRodada = async () => ({ forma: 'canvas', imagem: 'ANIMADA', animado: true });
 const r = await resolverCaptchaAl({}, { driver: d, registrar: async () => {}, classificar: async () => assert.fail() });
 assert.equal(r.estado, 'IMAGEM_ANIMADA_NAO_HOMOLOGADA');assert.equal(r.tarefas, 0);
});
