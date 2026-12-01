import assert from 'node:assert/strict';
import test from 'node:test';

import { executarPedidoCE, lerProtocoloCE, lerRespostaWs, protocolarCE } from '../src/onr/ridigital/ce-pedido.js';

const alvo = { chave_idempotencia: '00000000-0000-4000-8000-0000000000ce', uf: 'SP', municipio: 'São Paulo', cartorios: ['1', '2'],
  documento: '63.112.970/0001-07', finalidade: '2', total_autorizado: 15.24, captcha_token: 'tok-1234567890' };
const COTACAO = { estado: 'SUCESSO', total: 15.24, saldo: 222.4, cartorios: [{ cidade: 'SÃO PAULO', numero: 1 }, { cidade: 'SÃO PAULO', numero: 2 }] };

const deps = (mais = {}) => {
  const disco = new Map(); const atos = []; const preparos = [];
  return { disco, atos, preparos, d: { permitir: true, teto: 150, dia: '20261201',
    ler: async (k) => disco.get(k) ?? null,
    reservar: async (k, v) => { if (disco.has(k)) return false; disco.set(k, v); return true; },
    gravar: async (k, v) => { disco.set(k, v); },
    liberar: async (k, v) => { disco.set(k, v); },
    preparar: async () => { preparos.push(1); return COTACAO; },
    protocolar: async (_a, _c, k) => { assert.ok(disco.has(k), 'a intenção tem de estar em disco antes do clique'); atos.push(1); return { protocolo: '7654321', saldo_depois: 207.16 }; },
    ...mais } };
};

test('um ato por chave, mesmo repetido', async () => {
  const { d, atos } = deps();
  const a = await executarPedidoCE(alvo, d); const b = await executarPedidoCE(alvo, d);
  assert.deepEqual([a.estado, a.protocolo, a.total, a.saldo_depois], ['PROTOCOLADO', '7654321', 15.24, 207.16]);
  assert.deepEqual([b.estado, b.protocolo, atos.length], ['JA_EXISTE', '7654321', 1]);
});

test('mesma chave com outro alvo é recusada: cartórios, pessoa, cidade ou finalidade', async () => {
  for (const muda of [{ cartorios: ['1'] }, { documento: '529.982.247-25' }, { municipio: 'Campinas' }, { finalidade: '1' }]) {
    const { d, atos } = deps(); await executarPedidoCE(alvo, d);
    assert.equal((await executarPedidoCE({ ...alvo, ...muda }, d)).estado, 'CHAVE_DIVERGENTE', JSON.stringify(muda));
    assert.equal(atos.length, 1);
  }
});

test('cartórios fora de ordem são o mesmo pedido', async () => {
  const { d } = deps(); await executarPedidoCE(alvo, d);
  assert.equal((await executarPedidoCE({ ...alvo, cartorios: ['2', '1'] }, d)).estado, 'JA_EXISTE');
});

test('total acima do autorizado não reserva nem clica', async () => {
  const { d, atos, disco } = deps({ preparar: async () => ({ ...COTACAO, total: 15.25 }) });
  assert.equal((await executarPedidoCE(alvo, d)).estado, 'COTACAO_DIVERGENTE');
  assert.deepEqual([atos.length, disco.size], [0, 0]);
});

test('preço que caiu passa, com o total cobrado de verdade', async () => {
  const { d } = deps({ preparar: async () => ({ ...COTACAO, total: 14 }) });
  const r = await executarPedidoCE(alvo, d);
  assert.deepEqual([r.estado, r.total], ['PROTOCOLADO', 14]);
});

test('portão desligado não prepara, não reserva e não clica', async () => {
  const { d, atos, preparos, disco } = deps({ permitir: false });
  assert.equal((await executarPedidoCE(alvo, d)).estado, 'PROTOCOLO_DESLIGADO');
  assert.deepEqual([atos.length, preparos.length, disco.size], [0, 0, 0]);
});

test('saldo menor que o total, saldo ilegível e teto da casa impedem o ato', async () => {
  for (const [cotacao, estado] of [[{ ...COTACAO, saldo: 10 }, 'SALDO_INSUFICIENTE'], [{ ...COTACAO, saldo: null }, 'NAO_ENVIADO'],
    [{ ...COTACAO, total: 151 }, 'COTACAO_DIVERGENTE']]) {
    const { d, atos, disco } = deps({ preparar: async () => cotacao });
    assert.equal((await executarPedidoCE(alvo, d)).estado, estado);
    assert.deepEqual([atos.length, disco.size], [0, 0]);
  }
  const { d, atos } = deps({ preparar: async () => ({ ...COTACAO, total: 151, saldo: 999 }) });
  assert.equal((await executarPedidoCE({ ...alvo, total_autorizado: 200 }, d)).estado, 'ACIMA_DO_TETO');
  assert.equal(atos.length, 0);
});

test('corpo inválido nem cota', async () => {
  for (const muda of [{ chave_idempotencia: 'x' }, { uf: 'SPX' }, { municipio: ' ' }, { cartorios: [] }, { cartorios: ['0'] }, { cartorios: ['1', '1'] },
    { documento: '123' }, { finalidade: '9' }, { captcha_token: '' }, { total_autorizado: 'abc' }, { total_autorizado: 0 }]) {
    const { d, preparos } = deps();
    assert.equal((await executarPedidoCE({ ...alvo, ...muda }, d)).estado, 'PEDIDO_INVALIDO', JSON.stringify(muda));
    assert.equal(preparos.length, 0);
  }
});

test('cotação que falha é NAO_ENVIADO e não deixa reserva', async () => {
  const { d, disco } = deps({ preparar: async () => { throw new Error('LAYOUT_DESCONHECIDO: x'); } });
  const r = await executarPedidoCE(alvo, d);
  assert.deepEqual([r.estado, disco.size], ['NAO_ENVIADO', 0]);
  assert.match(r.motivo, /LAYOUT_DESCONHECIDO/);
});

test('falha ANTES do clique: NAO_ENVIADO durável, reserva solta, e a mesma chave não tenta de novo', async () => {
  let vezes = 0;
  const { d, disco } = deps({ protocolar: async () => { vezes += 1; throw Object.assign(new Error('nome não carregado'), { antesDoClique: true }); } });
  const r = await executarPedidoCE(alvo, d);
  assert.deepEqual([r.estado, disco.get(alvo.chave_idempotencia).estado], ['NAO_ENVIADO', 'NAO_ENVIADO']);
  assert.equal((await executarPedidoCE(alvo, d)).estado, 'NAO_ENVIADO');
  assert.equal(vezes, 1);
});

test('clique sem resposta: AMBIGUO, a intenção sobrevive e a mesma chave nunca reenvia', async () => {
  let vezes = 0;
  const { d, disco } = deps({ protocolar: async () => { vezes += 1; throw new Error('timeout'); } });
  assert.equal((await executarPedidoCE(alvo, d)).estado, 'AMBIGUO');
  assert.equal(disco.get(alvo.chave_idempotencia).estado, 'AMBIGUO');
  assert.equal((await executarPedidoCE(alvo, d)).estado, 'AMBIGUO');
  assert.equal(vezes, 1);
});

test('ato aceito sem número de protocolo continua AMBIGUO, nunca sucesso', async () => {
  const { d } = deps({ protocolar: async () => ({ protocolo: null, saldo_depois: 207.16 }) });
  assert.equal((await executarPedidoCE(alvo, d)).estado, 'AMBIGUO');
});

test('reserva tomada por outro processo é AMBIGUO, sem clicar', async () => {
  let cliques = 0;
  const { d } = deps({ reservar: async () => false, protocolar: async () => { cliques += 1; return { protocolo: '7654321', saldo_depois: 1 }; } });
  assert.equal((await executarPedidoCE(alvo, d)).estado, 'AMBIGUO');
  assert.equal(cliques, 0);
});

test('o token do captcha e o documento não ficam gravados em disco', async () => {
  const { d, disco } = deps();
  await executarPedidoCE(alvo, d);
  const cru = JSON.stringify([...disco.values()]);
  assert.ok(!cru.includes(alvo.captcha_token) && !cru.includes('63112970000107') && !cru.includes('63.112.970'));
});

test('resposta do WS: OK com saldo, erro e lixo', () => {
  assert.deepEqual(lerRespostaWs('OK;207,16'), { ok: true, saldo: 207.16 });
  assert.deepEqual(lerRespostaWs('OK;1.207,16'), { ok: true, saldo: 1207.16 });
  assert.equal(lerRespostaWs('ERRO;Saldo insuficiente').ok, false);
  assert.equal(lerRespostaWs('').ok, false);
  assert.equal(lerRespostaWs('OK').ok, true);
});

test('protocolo da tela', () => {
  assert.equal(lerProtocoloCE('<input id="hdIDPesquisa" value="7654321">'), '7654321');
  assert.equal(lerProtocoloCE('<span id="lblProtocolo">Protocolo: 7654321</span>'), '7654321');
  assert.equal(lerProtocoloCE('<input id="hdIDPesquisa" value="">'), null);
  assert.equal(lerProtocoloCE('<p>x</p>'), null);
});

/** Página de mentira do passo pago: registra a ordem dos eventos. */
const paginaPaga = ({ nome = 'FULANO DE TAL', finalizarDesabilitado = false, resposta = 'OK;207,16', postData = 'actionType=0', clicar } = {}) => {
  const ordem = [];
  return { ordem, page: {
    type: async (s) => ordem.push(`digita ${s}`),
    click: async (s) => { ordem.push(`clica ${s}`); if (clicar) clicar(s); },
    select: async (s, v) => ordem.push(`seleciona ${s}=${v}`),
    evaluate: async () => { ordem.push('token'); return true; },
    waitForNavigation: async () => null,
    on: () => {}, off: () => {},
    $eval: async (s) => (s === '#txtNome' ? nome : finalizarDesabilitado),
    content: async () => '<input id="hdIDPesquisa" value="7654321">',
    waitForResponse: async (pred) => {
      ordem.push('espera o WS');
      const r = { url: () => 'https://ridigital.org.br/CE/WS_CadastraPesquisaCartorio.aspx', text: async () => resposta,
        request: () => ({ method: () => 'POST', postData: () => postData }) };
      if (!pred(r)) throw new Error('timeout');
      return r;
    } } };
};
const opcoes = { pausa: 0, guardar: async () => {} };

test('passo pago: token antes do nome, e a espera do WS já está armada quando o Finalizar é clicado', async () => {
  const p = paginaPaga();
  const r = await protocolarCE(p.page, alvo, opcoes);
  assert.deepEqual([r.protocolo, r.saldo_depois], ['7654321', 207.16]);
  assert.ok(p.ordem.indexOf('token') < p.ordem.indexOf('clica #btnOkCPF'));
  assert.ok(p.ordem.indexOf('espera o WS') < p.ordem.indexOf('clica #btnProsseguirCPFCNPJ'));
  assert.equal(p.ordem.filter((o) => o === 'clica #btnProsseguirCPFCNPJ').length, 1);
});

test('nome que não veio, e Finalizar travado, param ANTES do clique', async () => {
  for (const opts of [{ nome: '' }, { nome: ' - AGUARDE... BUSCANDO NOME - ' }, { finalizarDesabilitado: true }]) {
    const p = paginaPaga(opts);
    await assert.rejects(protocolarCE(p.page, alvo, opcoes), (e) => e.antesDoClique === true);
    assert.ok(!p.ordem.includes('clica #btnProsseguirCPFCNPJ'), JSON.stringify(opts));
  }
});

test('resposta com erro, sem OK ou de cancelamento (actionType -1) não é "antes do clique"', async () => {
  for (const opts of [{ resposta: 'ERRO;x' }, { postData: 'actionType=-1' }]) {
    const p = paginaPaga(opts);
    await assert.rejects(protocolarCE(p.page, alvo, opcoes), (e) => e.antesDoClique !== true);
  }
});
