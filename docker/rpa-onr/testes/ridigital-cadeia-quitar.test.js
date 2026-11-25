import assert from 'node:assert/strict';
import test from 'node:test';

import { executarQuitacao, identidadeQuitacao, telaPosConcluir } from '../src/onr/ridigital/cadeia-quitar.js';

const CHAVE = '0b6f3c1e-8d2a-4f5b-9c7e-1a2b3c4d5e6f';
const corpo = { chave_idempotencia: CHAVE, protocolo: 'P26110644881D', matricula: '1000', valor: 153.96 };
const carrinhoOk = { estado: 'ORCADO', valor: 153.96, creditos: 500, solicitacao: 'S26110671774D' };

function deps({ abrir = carrinhoOk, depois = 346.04, concluir = { html: '<p>Pedido concluído</p>' }, gravado = null } = {}) {
  const disco = new Map(gravado ? [[CHAVE, gravado]] : []);
  const log = { cliques: 0, reservas: 0 };
  return {
    log, disco,
    d: {
      permitir: true,
      ler: async (k) => disco.get(k) ?? null,
      reservar: async (k, v) => { log.reservas++; if (disco.has(k)) return false; disco.set(k, v); return true; },
      gravar: async (k, v) => { disco.set(k, v); },
      abrir: async () => (typeof abrir === 'function' ? abrir() : abrir),
      concluir: async () => {
        log.cliques++;
        assert.equal(disco.get(CHAVE)?.estado, 'AMBIGUO', 'a intenção vai ao disco ANTES do clique');
        if (concluir instanceof Error) throw concluir;
        return concluir;
      },
      creditosDepois: async () => (depois instanceof Error ? Promise.reject(depois) : depois),
    },
  };
}

test('créditos caem exatamente o valor: QUITADO, um clique', async () => {
  const { d, log, disco } = deps();
  const r = await executarQuitacao(corpo, d);
  assert.equal(r.estado, 'QUITADO');
  assert.equal(r.creditos_antes, 500); assert.equal(r.creditos_depois, 346.04);
  assert.equal(log.cliques, 1);
  assert.equal(disco.get(CHAVE).estado, 'QUITADO');
});

test('divergência antes do clique: RECUSADO_SEM_ATO, zero cliques', async () => {
  for (const abrir of [{ ...carrinhoOk, valor: 160 }, () => { throw new Error('LAYOUT_DESCONHECIDO: CARRINHO_DIVERGENTE: 2 itens'); }]) {
    const { d, log, disco } = deps({ abrir });
    const r = await executarQuitacao(corpo, d);
    assert.equal(r.estado, 'RECUSADO_SEM_ATO', JSON.stringify(r));
    assert.equal(log.cliques, 0); assert.equal(disco.size, 0);
  }
});

test('créditos insuficientes ou pedido não orçado: NAO_PRONTO, zero cliques', async () => {
  for (const abrir of [{ ...carrinhoOk, creditos: 124.31 }, { ...carrinhoOk, creditos: null }, { estado: 'DESCONHECIDO', status: '0 linhas' },
    () => { throw new Error('SESSAO_EXPIRADA'); }]) {
    const { d, log } = deps({ abrir });
    const r = await executarQuitacao(corpo, d);
    assert.equal(r.estado, 'NAO_PRONTO', JSON.stringify(r));
    assert.equal(log.cliques, 0);
  }
  const { d } = deps({ abrir: { ...carrinhoOk, creditos: 124.31 } });
  assert.equal((await executarQuitacao(corpo, d)).motivo, 'CREDITOS_INSUFICIENTES');
});

test('PIX, boleto, timeout, queda diferente ou crédito ilegível depois do clique: AMBIGUO', async () => {
  const casos = [
    { concluir: { html: '<p>Escolha a forma de pagamento: PIX</p>' }, depois: 500 },
    { concluir: { html: '<p>Boleto gerado</p>' }, depois: 500 },
    { concluir: new Error('Navigation timeout of 45000 ms exceeded') },
    { depois: 400 },
    { depois: 500 },
    { depois: new Error('listagem caiu') },
    { depois: null },
  ];
  for (const c of casos) {
    const { d, log, disco } = deps(c);
    const r = await executarQuitacao(corpo, d);
    assert.equal(r.estado, 'AMBIGUO', JSON.stringify(c));
    assert.equal(log.cliques, 1);
    assert.equal(disco.get(CHAVE).estado, 'AMBIGUO');
  }
});

test('mesma chave depois de AMBIGUO ou QUITADO: devolve o gravado, zero cliques', async () => {
  for (const estado of ['AMBIGUO', 'QUITADO']) {
    const gravado = { estado, identidade: identidadeQuitacao(corpo.protocolo, corpo.valor), protocolo: corpo.protocolo, valor: 153.96 };
    const { d, log } = deps({ gravado });
    const r = await executarQuitacao(corpo, d);
    assert.equal(r.estado, estado); assert.equal(log.cliques, 0); assert.equal(log.reservas, 0);
  }
});

test('mesma chave com outro protocolo ou valor: CHAVE_DIVERGENTE', async () => {
  const { d } = deps();
  await executarQuitacao(corpo, d);
  assert.equal((await executarQuitacao({ ...corpo, valor: 10 }, d)).estado, 'CHAVE_DIVERGENTE');
});

test('outra chave para o mesmo protocolo já reservado: AMBIGUO sem clique', async () => {
  const { d, log } = deps();
  d.reservar = async () => false;
  const r = await executarQuitacao(corpo, d);
  assert.equal(r.estado, 'AMBIGUO'); assert.equal(log.cliques, 0);
});

test('portão desligado e corpo inválido não abrem o carrinho', async () => {
  const { d } = deps({ abrir: () => { throw new Error('não podia abrir'); } });
  assert.equal((await executarQuitacao(corpo, { ...d, permitir: false })).estado, 'PROTOCOLO_DESLIGADO');
  for (const c of [{ ...corpo, valor: 0 }, { ...corpo, valor: -1 }, { ...corpo, protocolo: 'S1' }, { ...corpo, chave_idempotencia: 'x' }]) {
    assert.equal((await executarQuitacao(c, d)).estado, 'PEDIDO_INVALIDO');
  }
});

test('tela pós-Concluir: forma de pagamento é reconhecida como tal', () => {
  assert.equal(telaPosConcluir('<p>Selecione a Forma de Pagamento</p><input id="rbPix">'), 'FORMA_DE_PAGAMENTO');
  assert.equal(telaPosConcluir('<a id="lboxBoletoArisp"></a><p>Pedido concluído</p>'), 'OUTRA');
  assert.equal(telaPosConcluir('<p>Gerar boleto bancário</p>'), 'FORMA_DE_PAGAMENTO');
});

test('guardas da rota: abandonada, autorização vencida na fila ou sessão quebrada não clicam', async () => {
  const { quitarComGuardas } = await import('../src/onr/ridigital/cadeia-quitar.js');
  let quitou = 0;
  const base = { abandonada: () => false, autorizar: async () => ({ ok: true }), restaurar: async () => {}, quitar: async () => { quitou++; return { estado: 'QUITADO' }; } };
  assert.equal((await quitarComGuardas({ ...base, abandonada: () => true })).estado, 'NAO_PRONTO');
  assert.equal((await quitarComGuardas({ ...base, autorizar: async () => ({ ok: false, motivo: 'autorização vencida' }) })).estado, 'NAO_AUTORIZADO');
  const s = await quitarComGuardas({ ...base, restaurar: async () => { throw new Error('SESSAO_EXPIRADA'); } });
  assert.equal(s.estado, 'NAO_PRONTO'); assert.match(s.motivo, /SESSAO_EXPIRADA/);
  assert.equal(quitou, 0);
  assert.equal((await quitarComGuardas(base)).estado, 'QUITADO'); assert.equal(quitou, 1);
});
