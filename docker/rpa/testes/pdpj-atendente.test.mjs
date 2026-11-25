import test from 'node:test';
import assert from 'node:assert/strict';
import { validarPedido, montarCaminho, minutosRestantes, GANCHO, estadoSessao, configInstancia, podeAtender } from '../ferramentas/pdpj-atendente.mjs';

const base = { id: '0f8fad5b-d9cb-469f-a165-70867728950e', acao: 'BUSCAR', documento: '63112970000107', jtr: '808', criado_em: 1 };

test('pedido válido passa; ação, documento, tribunal e cursor fora do formato são recusados', () => {
  assert.equal(validarPedido({ ...base }).jtr, '808');
  assert.equal(validarPedido({ ...base, searchAfter: '1763000000000,50000011120258080024' }).acao, 'BUSCAR');
  for (const ruim of [{ acao: 'FICHA' }, { documento: '123' }, { documento: '63112970000107&x=1' }, { jtr: '8.08' }, { jtr: 'TJES' },
    { searchAfter: 'a&tribunal=826' }, { id: '../x' }, { criado_em: 'agora' }]) {
    assert.throws(() => validarPedido({ ...base, ...ruim }), undefined, JSON.stringify(ruim));
  }
});

test('o caminho leva o documento no único parâmetro que a origem respeita, e o tribunal pelo JTR', () => {
  assert.equal(montarCaminho({ documento: '63112970000107', jtr: '808' }), '/api/v2/processos?cpfCnpjParte=63112970000107&tribunal=808');
  assert.equal(montarCaminho({ documento: '63112970000107', jtr: '821', searchAfter: '1,2' }), '/api/v2/processos?cpfCnpjParte=63112970000107&tribunal=821&searchAfter=1%2C2');
});

test('prazo do token sai do exp do JWT; lixo dá -1', () => {
  const agora = Date.parse('2026-11-18T20:00:00Z');
  const jwt = ['x', Buffer.from(JSON.stringify({ exp: agora / 1000 + 3600 })).toString('base64url'), 'y'].join('.');
  assert.equal(minutosRestantes(jwt, agora), 60);
  assert.equal(minutosRestantes('lixo', agora), -1);
});

test('o gancho é JavaScript válido e não depende de nada da página', () => {
  assert.doesNotThrow(() => new Function(GANCHO));
  assert.match(GANCHO, /openid-connect\[\/\]token\$/);
});

test('estado da sessão para o vigia: VIVA, EXPIRADA no SSO, SEM_CONEXAO sem Chrome', () => {
  assert.equal(estadoSessao(true, null), 'VIVA');
  assert.equal(estadoSessao(false, 'SESSAO_CAIDA'), 'EXPIRADA');
  assert.equal(estadoSessao(false, 'SEM_CONEXAO'), 'SEM_CONEXAO');
  assert.equal(estadoSessao(false, 'SEM_TOKEN'), 'INDEFINIDO');
});

test('instância: principal no :90 com status.json; reserva no perfil próprio com status-reserva.json e relogin próprio', () => {
  const p = configInstancia([], {});
  assert.equal(p.nome, 'principal');
  assert.equal(p.status, 'status.json');
  assert.equal(p.perfil, '/estado/chromes/govbr-recuperacao/perfil');
  assert.equal(p.relogaSozinha, true); // principal reloga desde 20/11/2026
  const r = configInstancia(['node', 'x', '--executar', '--instancia', 'reserva'], {});
  assert.equal(r.status, 'status-reserva.json');
  assert.equal(r.perfil, '/estado/chromes/pdpj-reserva/perfil');
  assert.notEqual(r.estado, p.estado);
  assert.equal(r.relogaSozinha, true);
  assert.equal(configInstancia(['--instancia', 'reserva'], { PDPJ_PERFIL: '/tmp/p' }).perfil, '/tmp/p');
  assert.throws(() => configInstancia(['--instancia', 'terceira'], {}));
});

test('só pega pedido quem tem o próprio batimento ok', () => {
  assert.equal(podeAtender(true), true);
  assert.equal(podeAtender(false), false);
  assert.equal(podeAtender(undefined), false);
});

// 20/11/2026: o 503 do CNJ é POR TRIBUNAL (TJES, TJAM, TJRS e TJPI fora; TJPR, TJSP e TJMG no ar, medido
// com a sessão real). Sonda num tribunal só derrubava o PDPJ inteiro. Basta UM controle responder.
test('sonda: sessão viva se QUALQUER controle responder; 503 de um tribunal não derruba o resto', async () => {
  const { sondarControles, CONTROLES } = await import('../ferramentas/pdpj-atendente.mjs');
  assert.ok(CONTROLES.length >= 3 && new Set(CONTROLES.map((c) => c.jtr)).size === CONTROLES.length);
  const visitados = [];
  const r = await sondarControles(async (c) => { visitados.push(c.jtr); return { http: c.jtr === CONTROLES[1].jtr ? 200 : 503 }; });
  assert.deepEqual(r, { ok: true, motivo: null });
  assert.deepEqual(visitados, [CONTROLES[0].jtr, CONTROLES[1].jtr]);
  assert.deepEqual(await sondarControles(async () => ({ http: 404 })), { ok: true, motivo: null });
  const todos = await sondarControles(async () => ({ http: 502 }));
  assert.equal(todos.ok, false); assert.equal(todos.motivo, 'sonda respondeu 502');
});

// 23/11/2026: o 503 é JSON da APLICAÇÃO do CNJ ("Serviço indisponível", com correlationId), depois de
// aceitar o nosso Bearer. Prova sessão viva. Tratado como sessão morta, a instância parava de atender
// e a sonda gastava 3 pedidos a cada 2 min nas duas sessões (até ~4 mil/dia), com 82% de 503 no dia 22.
test('sonda: 503 da aplicação do CNJ é sessão VIVA com serviço instável, e para no 1º controle', async () => {
  const { sondarControles, CONTROLES } = await import('../ferramentas/pdpj-atendente.mjs');
  const visitados = [];
  const corpo = { status: 503, error: 'Service Unavailable', message: 'Serviço indisponível, tente novamente mais tarde', correlationId: 'x' };
  const r = await sondarControles(async (c) => { visitados.push(c.jtr); return { http: 503, corpo }; });
  assert.deepEqual(r, { ok: true, motivo: null, cnj: 'instavel' });
  assert.deepEqual(visitados, [CONTROLES[0].jtr]);
  // 503 sem corpo da aplicação (HTML de balanceador) não prova que a autenticação passou.
  assert.equal((await sondarControles(async () => ({ http: 503, corpo: null, bruto: '<html>503</html>' }))).ok, false);
});

test('a checagem de sessão não passa de 1 pedido a cada 5 min por instância', async () => {
  const { BATIMENTO_MS } = await import('../ferramentas/pdpj-atendente.mjs');
  assert.ok(BATIMENTO_MS >= 300000, `batimento a cada ${BATIMENTO_MS} ms`);
});

// O Laravel (`PdpjTransporte`, `batimento_max_s` = 300) e o vigia de sessões dão o atendente por morto
// com status.json de mais de 300 s. Com a sonda a cada 5 min, o arquivo precisa ser regravado sozinho.
test('o status.json é regravado sem nova sonda, bem antes de envelhecer para o Laravel', async () => {
  const { RENOVA_STATUS_MS, statusRenovado } = await import('../ferramentas/pdpj-atendente.mjs');
  assert.ok(RENOVA_STATUS_MS * 2 <= 300000, `renova a cada ${RENOVA_STATUS_MS} ms`);
  const anterior = { ts: '2026-11-23T11:00:00.000Z', instancia: 'principal', ok: true, sessao: 'VIVA', motivo: null, cnj: 'instavel', token_min: 9 };
  const novo = statusRenovado(anterior, Date.parse('2026-11-23T11:01:00Z'));
  assert.deepEqual(novo, { ...anterior, ts: '2026-11-23T11:01:00.000Z' });
  assert.equal(statusRenovado(null, Date.now()), null);
});

test('erro 5xx da origem vai para o log com a mensagem e o correlationId do CNJ', async () => {
  const { resumoBusca } = await import('../ferramentas/pdpj-atendente.mjs');
  const corpo = { status: 503, message: 'Serviço indisponível, tente novamente mais tarde', correlationId: 'cfe0d127' };
  assert.deepEqual(resumoBusca({ jtr: '808' }, { http: 503, corpo }, 42),
    { jtr: '808', http: 503, total: null, ms: 42, erro: 'Serviço indisponível, tente novamente mais tarde', cid: 'cfe0d127' });
  assert.deepEqual(resumoBusca({ jtr: '808' }, { http: 200, corpo: { total: 3 } }, 7), { jtr: '808', http: 200, total: 3, ms: 7 });
});
