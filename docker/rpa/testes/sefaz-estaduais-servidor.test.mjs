import test from 'node:test';
import assert from 'node:assert/strict';
import { criarServidorEstadual } from '../src/sefaz-estaduais/servidor.mjs';
const token = 'token-teste-interno-uf';
test('SE isolado separa admissão pela fila e recuperação; outras UFs não são expostas',async t=>{
 const passos=[],s=criarServidorEstadual({token,ufs:['SE'],se:async p=>{passos.push('consultar');return{estado:'SUCESSO'};},
  recuperarSe:async p=>{passos.push('recuperar');return{estado:'SUCESSO',emissao:false};},fila:async(uf,_,f)=>{passos.push(uf);return f();}});
 await new Promise(r=>s.listen(0,'127.0.0.1',r));t.after(async()=>{s.closeAllConnections();await new Promise(r=>s.close(r));});
 const url='http://127.0.0.1:'+s.address().port,req=p=>fetch(url+p,{method:'POST',headers:{Authorization:'Bearer '+token},body:'{}'});
 assert.equal((await req('/sefaz-se/certidao')).status,200);assert.deepEqual(passos,['sefaz-se','consultar']);
 assert.equal((await req('/sefaz-se/recuperar')).status,200);assert.deepEqual(passos,['sefaz-se','consultar','recuperar']);
 assert.equal((await req('/sefaz-sp/certidao')).status,404);
});
async function fixture(t) {
  const calls = [];
  const servico = nome => ({ estado: () => ({ estado: 'AGUARDANDO_HUMANO', nome }),
    sondar: async () => { calls.push(`sondar-${nome}`);return { estado: 'LEITURA_CONCLUIDA', emissao: false }; },
    preparar: async () => { calls.push(`preparar-${nome}`);return { estado: 'PREPARANDO' }; },
    consultar: async corpo => { calls.push(`consultar-${nome}-${corpo.documento}`);return { estado: 'FALHA', codigo: 'AGUARDANDO_HUMANO' }; } });
  const s = criarServidorEstadual({ token, sp: servico('sp'), pe: servico('pe'),
    ap: async corpo => { calls.push(`consultar-ap-${corpo.documento}`);return { estado: 'FALHA' }; },
    fila: async (conta, _rotulo, fn) => { calls.push(`fila-${conta}`);return fn(); }, revisao: 'teste-local' });
  await new Promise(r => s.listen(0, '127.0.0.1', r));
  t.after(async () => { s.closeAllConnections();await new Promise(r => s.close(r)); });
  const url = `http://127.0.0.1:${s.address().port}`;
  return { calls, req: (path, opts = {}) => fetch(url + path, { ...opts,
    headers: { Authorization: `Bearer ${token}`, ...opts.headers } }) };
}
test('sem token forte não inicia servidor', () => {
  assert.throws(() => criarServidorEstadual({ token: '' }));
});
test('status autenticado não prepara sessão ou emite e nunca anuncia gate aberto', async t => {
  const f = await fixture(t), r = await f.req('/estado');
  assert.equal(r.status, 200);const d = await r.json();assert.equal(d.revisao, 'teste-local');
  assert.equal(d.gate_aberto, false);assert.equal(d.sp.estado, 'AGUARDANDO_HUMANO');assert.deepEqual(f.calls, []);
});
test('credencial errada e rota com query não acionam serviço', async t => {
  const f = await fixture(t);
  assert.equal((await f.req('/sefaz-sp/certidao', { method: 'POST', headers: { Authorization: 'Bearer errado' } })).status, 401);
  assert.equal((await f.req('/estado?token=segredo')).status, 404);assert.deepEqual(f.calls, []);
});
test('JSON inválido e corpo excessivo não iniciam ato', async t => {
  const f = await fixture(t);
  for (const [body, status] of [['{', 400], ['[]', 400], ['x'.repeat(4097), 413]]) {
    assert.equal((await f.req('/sefaz-ap/certidao', { method: 'POST', body })).status, status);
  }
  assert.deepEqual(f.calls, []);
});
test('rotas certas passam pela fila própria, preparação é separada', async t => {
  const f = await fixture(t);
  for (const uf of ['sp', 'pe', 'ap']) await f.req(`/sefaz-${uf}/certidao`, {
    method: 'POST', body: JSON.stringify({ documento: '63112970000107' }) });
  assert.deepEqual(f.calls, ['fila-sefaz-sp', 'consultar-sp-63112970000107', 'fila-sefaz-pe',
    'consultar-pe-63112970000107', 'fila-sefaz-ap', 'consultar-ap-63112970000107']);
  f.calls.length = 0;await f.req('/sefaz-sp/preparar', { method: 'POST' });
  assert.deepEqual(f.calls, ['preparar-sp']);
});

test('sondas gratuitas passam pela fila sem preparar ou consultar', async t => {
  const f = await fixture(t);
  for (const uf of ['sp', 'pe']) {
    const r = await f.req(`/sefaz-${uf}/sondar`, { method: 'POST' });
    assert.equal(r.status, 200);assert.equal((await r.json()).emissao, false);
  }
  assert.deepEqual(f.calls, ['fila-sefaz-sp', 'sondar-sp', 'fila-sefaz-pe', 'sondar-pe']);
});

test('instância PB isolada não expõe rotas nem acessa conexões SP PE AP', async t => {
  const s = criarServidorEstadual({ token, ufs: ['PB'], pb: async () => ({ estado: 'SUCESSO' }),
    sp: new Proxy({}, { get: () => assert.fail('Não acessar SP') }),
    pe: new Proxy({}, { get: () => assert.fail('Não acessar PE') }) });
  await new Promise(r => s.listen(0, '127.0.0.1', r));
  t.after(async () => { s.closeAllConnections();await new Promise(r => s.close(r)); });
  const url = `http://127.0.0.1:${s.address().port}`, headers = { Authorization: `Bearer ${token}` };
  const estado = await (await fetch(url + '/estado', { headers })).json();
  assert.equal(estado.pb.estado, 'SEM_SESSAO');assert.equal(estado.sp, undefined);assert.equal(estado.pe, undefined);
  for (const uf of ['ap', 'sp', 'pe']) assert.equal((await fetch(url + `/sefaz-${uf}/certidao`,
    { headers, method: 'POST' })).status, 404);
});

test('AL isolado mantém emissão e recuperação em rotas distintas e não expõe perfis humanos', async t => {
  const chamadas = [], s = criarServidorEstadual({ token, ufs: ['AL'],
    al: async p => { chamadas.push(['certidao', p.pedido_id]);return { estado: 'FALHA' }; },
    recuperarAl: async p => { chamadas.push(['recuperar', p.pedido_id]);return { estado: 'SUCESSO', emissao_nova: false }; },
    fila: async (_a, _b, f) => { chamadas.push(['fila']);return f(); } });
  await new Promise(r => s.listen(0, '127.0.0.1', r));t.after(async () => { s.closeAllConnections();await new Promise(r => s.close(r)); });
  const url = `http://127.0.0.1:${s.address().port}`, headers = { Authorization: `Bearer ${token}` }, body = JSON.stringify({ pedido_id: 'UUID_LOCAL' });
  const estado = await (await fetch(url + '/estado', { headers })).json();
  assert.equal(estado.gate_aberto, false);assert.equal(estado.al.estado, 'SEM_SESSAO');assert.equal(estado.sp, undefined);
  await fetch(url + '/sefaz-al/certidao', { method: 'POST', headers, body });
  const r = await (await fetch(url + '/sefaz-al/recuperar', { method: 'POST', headers, body })).json();
  assert.equal(r.emissao_nova, false);assert.deepEqual(chamadas, [['fila'], ['certidao', 'UUID_LOCAL'], ['recuperar', 'UUID_LOCAL']]);
  assert.equal((await fetch(url + '/sefaz-sp/preparar', { method: 'POST', headers })).status, 404);
});

test('RR distingue processo disponível de emissão funcional e recupera sem fila emissora', async t => {
  const chamadas = [], s = criarServidorEstadual({ token, ufs: ['RR'],
    rr: async () => { chamadas.push('emitir');return { estado: 'FALHA' }; },
    recuperarRr: async () => { chamadas.push('recuperar');return { estado: 'SUCESSO', emissao_nova: false }; },
    fila: async (_a, _b, f) => { chamadas.push('fila');return f(); } });
  await new Promise(r => s.listen(0, '127.0.0.1', r));
  t.after(async () => { s.closeAllConnections();await new Promise(r => s.close(r)); });
  const url = `http://127.0.0.1:${s.address().port}`, headers = { Authorization: `Bearer ${token}` };
  const estado = await (await fetch(url + '/estado', { headers })).json();
  assert.equal(estado.gate_aberto, false);assert.equal(estado.rr.funcional, 'EMISSAO_AUTONOMA_EM_VALIDACAO');
  assert.deepEqual(chamadas, []);
  const r = await (await fetch(url + '/sefaz-rr/recuperar', { method: 'POST', headers, body: '{}' })).json();
  assert.equal(r.emissao_nova, false);assert.deepEqual(chamadas, ['recuperar']);
  assert.equal((await fetch(url + '/sefaz-sp/preparar', { method: 'POST', headers })).status, 404);
});

test('PI isolado usa apenas sua fila emissora e recupera fora da fila', async t => {
  const chamadas = [], s = criarServidorEstadual({ token, ufs: ['PI'],
    pi: async () => { chamadas.push('emitir');return { estado: 'SUCESSO' }; },
    recuperarPi: async () => { chamadas.push('recuperar');return { estado: 'SUCESSO', emissao_nova: false }; },
    fila: async (grupo, _rotulo, f) => { chamadas.push(grupo);return f(); } });
  await new Promise(r => s.listen(0, '127.0.0.1', r));
  t.after(async () => { s.closeAllConnections();await new Promise(r => s.close(r)); });
  const url = `http://127.0.0.1:${s.address().port}`, headers = { Authorization: `Bearer ${token}` };
  const estado = await (await fetch(url + '/estado', { headers })).json();
  assert.equal(estado.pi.estado, 'SEM_SESSAO');
  assert.equal(estado.gate_aberto, false);
  for (const rota of ['/sefaz-pi/certidao', '/sefaz-pi/recuperar']) {
    assert.equal((await fetch(url + rota, { headers, method: 'POST' })).status, 200);
  }
  assert.equal((await fetch(url + '/sefaz-sp/preparar', { method: 'POST', headers })).status, 404);
  assert.deepEqual(chamadas, ['sefaz-pi', 'emitir', 'recuperar']);
});
