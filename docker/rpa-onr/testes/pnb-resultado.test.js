import assert from 'node:assert/strict';
import test from 'node:test';

import { PAGINAS_PARALELAS, resultado, sessaoCobre } from '../src/onr/pnb.js';

/**
 * O download do resultado da Pesquisa Prévia — medido no lote 889 (2026-10-08).
 *
 * `itens[]` é uma linha por (cartório, matrícula). CPF comum: ~330 linhas, 4 páginas. Um CNPJ com
 * muitos imóveis levou 470–679 s para baixar, página a página, e o Laravel desistia antes. Aqui se
 * prende o que conserta isso sem mudar o contrato: páginas em paralelo, com teto, na ordem certa.
 */

/** Página falsa: responde cada página do resultado depois de `atrasoMs`, e mede a concorrência. */
const paginaFalsa = ({ totalPaginas, itensPorPagina = 2, atrasoMs = 20 }) => {
  const medida = { emVoo: 0, maximo: 0, pedidas: [] };

  const page = {
    evaluate: async (_fn, args) => {
      const pagina = JSON.parse(JSON.stringify(args.corpo)).pagina;
      medida.pedidas.push(pagina);
      medida.emVoo += 1;
      medida.maximo = Math.max(medida.maximo, medida.emVoo);
      await new Promise((r) => setTimeout(r, atrasoMs));
      medida.emVoo -= 1;

      const itens = Array.from({ length: itensPorPagina }, (_, i) => ({ matricula: `${pagina}-${i}` }));

      return {
        status: 200,
        json: { result: { total_paginas: totalPaginas, total_itens: totalPaginas * itensPorPagina, status_pesquisa: 'Respondido', itens } },
        texto: null,
      };
    },
  };

  return { page, medida };
};

const sessao = { token: 't', perfilId: 'p' };

test('baixa as páginas em paralelo, sem passar do teto', async () => {
  const { page, medida } = paginaFalsa({ totalPaginas: 20 });

  await resultado(page, sessao, 'slug');

  assert.ok(medida.maximo > 1, `deveria paralelizar, mas o máximo em voo foi ${medida.maximo}`);
  assert.ok(medida.maximo <= PAGINAS_PARALELAS, `passou do teto: ${medida.maximo} > ${PAGINAS_PARALELAS}`);
  assert.equal(medida.pedidas.length, 20);
});

test('as linhas saem na ordem das páginas, não na ordem em que chegaram', async () => {
  const { page } = paginaFalsa({ totalPaginas: 7, itensPorPagina: 1 });

  const r = await resultado(page, sessao, 'slug');

  assert.deepEqual(r.itens.map((i) => i.matricula), ['1-0', '2-0', '3-0', '4-0', '5-0', '6-0', '7-0']);
  assert.equal(r.paginas_lidas, 7);
});

test('resultado de uma página só não abre paralelismo', async () => {
  const { page, medida } = paginaFalsa({ totalPaginas: 1 });

  await resultado(page, sessao, 'slug');

  assert.deepEqual(medida.pedidas, [1]);
});

test('sessão que vence antes do fim do download não serve, mesmo com mais de 5 min', () => {
  const agora = Date.now();

  assert.equal(sessaoCobre({ venceEm: agora + 8 * 60_000 }, 20 * 60_000, agora), false);
  assert.equal(sessaoCobre({ venceEm: agora + 30 * 60_000 }, 20 * 60_000, agora), true);
  assert.equal(sessaoCobre(null, 5 * 60_000, agora), false);
});
