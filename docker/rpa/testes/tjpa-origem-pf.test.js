import { test } from 'node:test';
import assert from 'node:assert/strict';
import { conferirOrigemPf } from '../src/tjpa/origem-pf.js';

// Simula só os controles da conferência, com os dois valores iniciais observados no CPF.
const tela = (pais = 'BRASIL') => {
  const valores = { naturalidade: 'Pará', nacionalidade: pais };
  const page = {
    evaluateHandle: async (_, nome) => ({
      asElement: () => ({
        nome,
        evaluate: (ler) => ler({
          isConnected: true,
          getClientRects: () => [{}],
          matches: () => false,
          querySelector: () => ({ innerText: valores[nome], getClientRects: () => [{}] }),
        }),
      }),
    }),
  };

  return { page, valores };
};

for (const estado of ['São Paulo', 'Pará']) {
  test(`seleciona e confere a naturalidade até quando a opção já é ${estado}`, async () => {
    const { page, valores } = tela();
    const escolhas = [];
    await conferirOrigemPf(page, estado, 'BRASIL', async (_, marca, texto, rotulo, { campo, exato }) => {
      escolhas.push([campo.nome, texto, exato]);
      valores[campo.nome] = texto.toUpperCase();
    });
    assert.deepEqual(escolhas, [['naturalidade', estado, true]]);
  });
}

test('interrompe se a seleção falha ou a tela conserva Pará para quem nasceu em outra UF', async () => {
  const { page } = tela();
  await assert.rejects(conferirOrigemPf(page, 'São Paulo', 'BRASIL', async () => {}), /naturalidade/);
  await assert.rejects(conferirOrigemPf(page, 'São Paulo', 'BRASIL', async () => {
    throw new Error('opção ausente');
  }), /opção ausente/);
});

test('confere BRASIL no campo de nacionalidade e recusa divergência ou campo vazio', async () => {
  for (const pais of ['PORTUGAL', '', 'BRASIL (não confirmado)']) {
    const { page } = tela(pais);
    await assert.rejects(conferirOrigemPf(page, 'Pará', 'BRASIL', async () => {}), /nacionalidade/);
  }
});

test('dados ausentes ou país sem suporte interrompem antes de selecionar', async () => {
  for (const [uf, pais] of [['', 'BRASIL'], ['Pará', ''], ['Pará', 'PORTUGAL']]) {
    await assert.rejects(conferirOrigemPf(null, uf, pais, null), /sem suporte/);
  }
});
