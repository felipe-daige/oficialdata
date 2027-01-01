import { test } from 'node:test';
import assert from 'node:assert/strict';
import { ESCOLHAS, escopoConfere, responderComplemento } from '../src/tjpa/complemento.js';

// `marcados` é o estado dos botões; `teimosos` não mudam ao clicar.
const tela = ({ marcados = {}, teimosos = [], aberta = 'complemento', botao = {} } = {}) => {
  const cliques = [];
  return {
    cliques,
    evaluate: async (_, arg) => (Array.isArray(arg) ? aberta : marcados[arg] === true),
    click: async (seletor) => {
      const id = seletor.match(/"(.+)"/)[1];
      cliques.push(id);
      if (!teimosos.includes(id)) { marcados[id] = true; }
    },
    evaluateHandle: async () => ({ asElement: () => botao }),
  };
};

test('marca réu, sem arquivados e sem segredo, e devolve o botão sem clicar', async () => {
  const botao = { click: () => assert.fail('não deve clicar') };
  const page = tela({ botao });
  assert.equal(await responderComplemento(page), botao);
  assert.deepEqual(page.cliques, ESCOLHAS);
});

test('não clica no que o site já trouxe marcado', async () => {
  const page = tela({ marcados: Object.fromEntries(ESCOLHAS.map((id) => [id, true])) });
  await responderComplemento(page);
  assert.deepEqual(page.cliques, []);
});

test('para se uma opção não fica marcada, se a tela não abre ou se já há solicitação em andamento', async () => {
  await assert.rejects(responderComplemento(tela({ teimosos: ['tpParticipacaoReu'] })), /não confirmou/);
  await assert.rejects(responderComplemento(tela({ aberta: null }), { esperaMs: 10 }), /não abriu/);
  await assert.rejects(responderComplemento(tela({ aberta: 'duplicidade' })), /em andamento/);
  await assert.rejects(responderComplemento(tela({ botao: null })), /Gerar Certidão/);
});

test('o pedido enviado precisa ter o escopo marcado', () => {
  const certo = { tpParticipacao: 1, arquivado: false, segredo: false };
  assert.equal(escopoConfere(certo), true);
  for (const troca of [{ tpParticipacao: 2 }, { arquivado: true }, { segredo: true }, { segredo: undefined }]) {
    assert.equal(escopoConfere({ ...certo, ...troca }), false);
  }
  assert.equal(escopoConfere(null), false);
});
