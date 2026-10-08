import assert from 'node:assert/strict';
import test from 'node:test';

import { STATUS_SIPE, cpfDoToken, finalidadePnb, idDaCobranca, vencimentoDoToken } from '../src/onr/pnb.js';

/**
 * Testes das partes PURAS do cliente do PNB — as que decidem credencial sem tocar em browser.
 * O resto (handoff, fetch) é medido ao vivo contra o portal, de graça, pelas rotas de leitura.
 */
const jwt = (payload) =>
  [
    Buffer.from(JSON.stringify({ alg: 'HS256', typ: 'JWT' })).toString('base64url'),
    Buffer.from(JSON.stringify(payload)).toString('base64url'),
    'assinatura-nao-verificada',
  ].join('.');

test('cpfDoToken lê o `document` do JWT — é o `cpf_usuario` que a listagem exige', () => {
  assert.equal(cpfDoToken(jwt({ document: '52677391899' })), '52677391899');
});

test('cpfDoToken devolve null em token quebrado em vez de estourar', () => {
  assert.equal(cpfDoToken('nao-e-jwt'), null);
  assert.equal(cpfDoToken(jwt({ sem_documento: true })), null);
});

test('vencimentoDoToken converte o `exp` (segundos) para ms', () => {
  assert.equal(vencimentoDoToken(jwt({ exp: 1787175056 })), 1787175056000);
});

test('sem `exp` legível o vencimento é CURTO — melhor recunhar do que usar token morto', () => {
  const prazo = vencimentoDoToken('nao-e-jwt') - Date.now();
  assert.ok(prazo > 0 && prazo <= 10 * 60_000, `prazo fora do esperado: ${prazo}ms`);
});

test('idDaCobranca aceita o id no corpo, em qualquer um dos nomes que o SIPE usa', () => {
    for (const chave of ['id', 'payment_id', 'pagamento_id', 'cobranca_id']) {
        assert.equal(idDaCobranca({ [chave]: 'abc-123' }).pagamentoId, 'abc-123');
    }
});

test('idDaCobranca cai para a URL de checkout quando o corpo não traz id', () => {
    const url = 'https://sipe.onr.org.br/protected?id=01e18b9d-29ee-4b16-b882-3d1b5d2b6a27&x=1';
    assert.equal(idDaCobranca({ url }).pagamentoId, '01e18b9d-29ee-4b16-b882-3d1b5d2b6a27');
});

test('idDaCobranca devolve null em vez de chutar — id errado pagaria outro pedido', () => {
    assert.equal(idDaCobranca({}).pagamentoId, null);
    assert.equal(idDaCobranca({ url: 'https://sipe.onr.org.br/protected' }).pagamentoId, null);
});

test('STATUS_SIPE espelha o enum do app deles — só Efetivado é pagamento feito', () => {
    assert.equal(STATUS_SIPE.EFETIVADO, 'Efetivado');
    assert.equal(STATUS_SIPE.EM_ABERTO, 'Pagamento em aberto');
});

test('finalidade traduz o contrato oficial (1/2/3) para os ids do PNB (6/7/9)', () => {
    assert.equal(finalidadePnb(1), 6);
    assert.equal(finalidadePnb(2), 7);
    assert.equal(finalidadePnb(3), 9);
});

test('finalidade fora do contrato ESTOURA — declaração ao cartório não se chuta', () => {
    assert.throws(() => finalidadePnb(8), /não existe no contrato/);
    assert.throws(() => finalidadePnb(0), /não existe no contrato/);
    assert.throws(() => finalidadePnb(null), /não existe no contrato/);
});

test('idDaCobranca conhece `cobranca_uuid` — o nome REAL, que custou um pedido pendente', () => {
    const res = { cobranca_uuid: '7b34472a-9e69-46b4-98c4-8e68f65ffb92', valor_total: 7.62 };
    assert.equal(idDaCobranca(res).pagamentoId, '7b34472a-9e69-46b4-98c4-8e68f65ffb92');
});
