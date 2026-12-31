import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, rm, readdir, readFile } from 'node:fs/promises';
import { randomUUID } from 'node:crypto';
import { criarRegistroPedidos } from '../src/sefaz-estaduais/pedidos.mjs';
import { criarServidorEstadual, ufsDoAtendentePrincipal } from '../src/sefaz-estaduais/servidor.mjs';

async function fixture(t) {
  const dir = await mkdtemp('/tmp/uf-pedidos-');
  t.after(() => rm(dir, { recursive: true, force: true }));
  return { dir, registrar: criarRegistroPedidos(dir) };
}
const pedido = () => ({ pedido_id: randomUUID(), documento: '63112970000107' });

test('UUID v5 de intenção Laravel atravessa HTTP PB e conserva reserva após reinício', async t => {
  const f = await fixture(t);let atos = 0;
  const corpo = { ...pedido(), pedido_id: '886313e1-3b8a-5372-9b90-0c9aee199e5d' };
  const s = criarServidorEstadual({ token: 'token-interno-teste', registrar: f.registrar, ufs: ['PB'],
    pb: async () => { atos++;return { estado: 'SUCESSO' }; } });
  await new Promise(r => s.listen(0, '127.0.0.1', r));
  t.after(async () => { s.closeAllConnections();await new Promise(r => s.close(r)); });
  const r = await fetch(`http://127.0.0.1:${s.address().port}/sefaz-pb/certidao`, { method: 'POST',
    headers: { Authorization: 'Bearer token-interno-teste' }, body: JSON.stringify(corpo) });
  assert.equal((await r.json()).estado, 'SUCESSO');
  assert.equal((await criarRegistroPedidos(f.dir)('PB', corpo, () => assert.fail('Não emitir'))).codigo,
    'PEDIDO_JA_RECEBIDO_CONFERIR_RESULTADO');
  assert.equal(atos, 1);
});

test('replay concorrente, terminado e após recriar serviço não faz segunda operação', async t => {
  const f = await fixture(t), corpo = pedido();let atos = 0, liberar, sinalizar;
  const espera = new Promise(r => { liberar = r; });
  const entrou = new Promise(r => { sinalizar = r; });
  const executar = async () => { atos++;sinalizar();await espera;return { estado: 'SUCESSO', pdf_base64: 'PRIVADO' }; };
  const primeiro = f.registrar('SP', corpo, executar);
  await entrou;
  const segundo = await f.registrar('SP', corpo, executar);
  assert.equal(segundo.estado, 'FALHA');liberar();await primeiro;
  for (const registrar of [f.registrar, criarRegistroPedidos(f.dir)]) {
    assert.equal((await registrar('SP', corpo, executar)).codigo, 'PEDIDO_JA_RECEBIDO_CONFERIR_RESULTADO');
  }
  assert.equal(atos, 1);
  const registro = await readFile(f.dir + '/' + (await readdir(f.dir))[0], 'utf8');
  assert.doesNotMatch(registro, /PRIVADO|pdf_base64/);
});

test('mesmo ID com outro alvo recusa sem vazar resultado; IDs distintos mantêm isolamento', async t => {
  const f = await fixture(t), a = pedido();let atos = 0;
  const emitir = async () => { atos++;return { estado: 'SUCESSO' }; };
  await f.registrar('AP', a, emitir);
  assert.equal((await f.registrar('AP', { ...a, documento: '44230464000160' }, emitir)).codigo, 'PEDIDO_ID_CONFLITANTE');
  await f.registrar('AP', { ...pedido(), documento: '44230464000160' }, emitir);
  assert.equal(atos, 2);assert.equal((await readdir(f.dir)).length, 2);
});

test('falha grava só o código do robô no registro do pedido', async t => {
  const f = await fixture(t);
  await f.registrar('PE', pedido(), async () => ({ estado: 'FALHA', codigo: 'RELOGIN_PE_SEM_RETORNO_AO_FORMULARIO', motivo: 'PRIVADO' }));
  await f.registrar('PE', pedido(), async () => ({ estado: 'FALHA', codigo: 'texto livre <x>' }));
  const registros = await Promise.all((await readdir(f.dir)).map(async n => JSON.parse(await readFile(f.dir + '/' + n, 'utf8'))));
  assert.deepEqual(registros.map(r => r.codigo ?? '-').sort(), ['-', 'RELOGIN_PE_SEM_RETORNO_AO_FORMULARIO']);
  assert.ok(registros.every(r => r.estado === 'CONFERIR_RESULTADO' && !('motivo' in r)));
});

test('queda da captura conserva reserva e bloqueia replay após reinício, sem TTL liberador', async t => {
  const f = await fixture(t), corpo = pedido();
  await assert.rejects(f.registrar('PE', corpo, async () => { throw Error('Resposta perdida'); }));
  const r = await criarRegistroPedidos(f.dir)('PE', corpo, () => assert.fail('Não repetir'));
  assert.equal(r.codigo, 'PEDIDO_JA_RECEBIDO_CONFERIR_RESULTADO');assert.equal(r.recuperavel, false);
});

test('requisição sem UUID ou com caminho no ID nunca chega à operação', async t => {
  const f = await fixture(t);
  for (const id of [undefined, '../../outro', '', 'abc']) {
    assert.equal((await f.registrar('AP', { ...pedido(), pedido_id: id }, () => assert.fail('Não emitir'))).codigo,
      'PEDIDO_INVALIDO');
  }
});

test('fronteira HTTP usa registro antes da fila; replay não ocupa fila nem emite', async t => {
  const f = await fixture(t);let fila = 0, atos = 0;
  const s = criarServidorEstadual({ token: 'token-interno-teste', registrar: f.registrar,
    fila: async (_a, _b, fn) => { fila++;return fn(); },
    ap: async () => { atos++;return { estado: 'SUCESSO' }; }, sp: {}, pe: {} });
  await new Promise(r => s.listen(0, '127.0.0.1', r));
  t.after(async () => { s.closeAllConnections();await new Promise(r => s.close(r)); });
  const opts = { method: 'POST', headers: { Authorization: 'Bearer token-interno-teste' }, body: JSON.stringify(pedido()) };
  const url = `http://127.0.0.1:${s.address().port}/sefaz-ap/certidao`;
  assert.equal((await (await fetch(url, opts)).json()).estado, 'SUCESSO');
  assert.equal((await (await fetch(url, opts)).json()).codigo, 'PEDIDO_JA_RECEBIDO_CONFERIR_RESULTADO');
  assert.equal(fila, 1);assert.equal(atos, 1);
});

test('rota PB preparada usa reserva antes da fila e recusa replay sem segunda emissão', async t => {
  const f = await fixture(t);let atos = 0;
  const s = criarServidorEstadual({ token: 'token-interno-teste', registrar: f.registrar,
    fila: async (conta, _r, fn) => { assert.equal(conta, 'sefaz-pb');return fn(); },
    pb: async () => { atos++;return { estado: 'SUCESSO' }; }, ap: () => {}, sp: {}, pe: {} });
  await new Promise(r => s.listen(0, '127.0.0.1', r));
  t.after(async () => { s.closeAllConnections();await new Promise(r => s.close(r)); });
  const opts = { method: 'POST', headers: { Authorization: 'Bearer token-interno-teste' }, body: JSON.stringify(pedido()) };
  const url = `http://127.0.0.1:${s.address().port}/sefaz-pb/certidao`;
  assert.equal((await (await fetch(url, opts)).json()).estado, 'SUCESSO');
  assert.equal((await (await fetch(url, opts)).json()).codigo, 'PEDIDO_JA_RECEBIDO_CONFERIR_RESULTADO');
  assert.equal(atos, 1);
});

test('DF só libera o UUID com a falha da própria UF e a contagem zero explícita', async t => {
  const f = await fixture(t);
  const zero = { estado: 'FALHA', codigo: 'DF_NADA_ENVIADO', posts: 0, recuperavel: true };
  for (const [uf, r] of [
    ['DF', { ...zero, posts: 1 }], ['DF', { ...zero, posts: '0' }], ['DF', { ...zero, posts: undefined }],
    ['DF', { ...zero, estado: 'SUCESSO' }], ['DF', { ...zero, codigo: 'AM_NADA_ENVIADO' }],
    ['AM', zero], ['SP', zero],
  ]) {
    const p = pedido();
    await f.registrar(uf, p, async () => r);
    const repetido = await f.registrar(uf, p, () => assert.fail('reserva deveria permanecer'));
    assert.equal(repetido.codigo, 'PEDIDO_JA_RECEBIDO_CONFERIR_RESULTADO');
  }
});

test('DF isolado serializa lote local, mantém alvo por pedido e bloqueia duplicatas/conflitos', async t => {
  const f = await fixture(t);let ativos = 0, pico = 0, atos = 0, corrente = Promise.resolve();
  const s = criarServidorEstadual({ token: 'token-interno-teste', registrar: f.registrar, ufs: ['DF'],
    fila: async (uf, _r, fn) => { assert.equal(uf, 'sefaz-df');const p = corrente.then(fn);corrente = p.catch(() => {});return p; },
    df: async corpo => { ativos++;pico = Math.max(pico, ativos);atos++;await new Promise(r => setTimeout(r, 2));ativos--;
      return { estado: 'SUCESSO', documento: corpo.documento }; } });
  await new Promise(r => s.listen(0, '127.0.0.1', r));
  t.after(async () => { s.closeAllConnections();await new Promise(r => s.close(r)); });
  const url = `http://127.0.0.1:${s.address().port}`, headers = { Authorization: 'Bearer token-interno-teste' };
  const req = async corpo => (await fetch(url + '/sefaz-df/certidao', { method: 'POST', headers,
    body: JSON.stringify(corpo) })).json();
  const pedidos = Array.from({ length: 12 }, (_, i) => ({ ...pedido(), documento: i % 2 ? '44230464000160' : '63112970000107' }));
  const resultados = await Promise.all(pedidos.map(req));
  resultados.forEach((r, i) => assert.equal(r.documento, pedidos[i].documento));
  assert.equal(pico, 1);assert.equal(atos, 12);
  const repetidos = await Promise.all(pedidos.map(req));
  repetidos.forEach(r => assert.equal(r.codigo, 'PEDIDO_JA_RECEBIDO_CONFERIR_RESULTADO'));
  assert.equal((await req({ ...pedidos[0], documento: '44230464000160' })).codigo, 'PEDIDO_ID_CONFLITANTE');
  assert.equal(atos, 12);
  for (const uf of ['sp', 'pe', 'pb', 'ap']) assert.equal((await fetch(url + `/sefaz-${uf}/certidao`, { headers, method: 'POST' })).status, 404);
  const estado = await (await fetch(url + '/estado', { headers })).json();
  assert.equal(estado.df.estado, 'SEM_SESSAO');assert.equal(estado.sp, undefined);assert.equal(estado.gate_aberto, false);
});

for (const estado of ['POSITIVA', 'POSITIVA_COM_EFEITO_NEGATIVA']) {
  test(`SP ${estado} conclui a reserva e impede nova emissão`, async t => {
    const f = await fixture(t);
    const corpo = pedido();
    assert.equal((await f.registrar('SP', corpo, async () => ({ estado }))).estado, estado);
    const [arquivo] = await readdir(f.dir);
    assert.equal(JSON.parse(await readFile(`${f.dir}/${arquivo}`, 'utf8')).estado, 'CONCLUIDO');
    assert.equal((await f.registrar('SP', corpo, () => assert.fail('Não emitir'))).codigo, 'PEDIDO_JA_RECEBIDO_CONFERIR_RESULTADO');
  });
}

test('CPF passa na fronteira só para SP; demais UFs seguem só CNPJ', async t => {
  const f = await fixture(t);let atos = 0;
  const cpf = { pedido_id: randomUUID(), documento: '529.982.247-25' };
  assert.equal((await f.registrar('SP', cpf, async () => { atos++;return { estado: 'SUCESSO' }; })).estado, 'SUCESSO');
  for (const uf of ['PE', 'AP', 'PB']) {
    assert.equal((await f.registrar(uf, { ...cpf, pedido_id: randomUUID() }, () => assert.fail('Não emitir'))).codigo, 'PEDIDO_INVALIDO');
  }
  assert.equal((await f.registrar('SP', { pedido_id: randomUUID(), documento: '1234567890' }, () => assert.fail('Não emitir'))).codigo, 'PEDIDO_INVALIDO');
  assert.equal(atos, 1);
});

test('com a CRF do PE na porta própria, o atendente principal não sobe a ponte legada do PE', () => {
  assert.deepEqual(ufsDoAtendentePrincipal(['AP', 'SP', 'PE'], true), ['AP', 'SP']);
  assert.deepEqual(ufsDoAtendentePrincipal(['AP', 'SP', 'PE'], false), ['AP', 'SP', 'PE']);
  assert.deepEqual(ufsDoAtendentePrincipal(['PI'], true), ['PI']);
});
