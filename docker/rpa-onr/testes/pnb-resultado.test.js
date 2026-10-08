import assert from 'node:assert/strict';
import test from 'node:test';

import { LIMITE_PAGINA_RESULTADO_MS, PAGINAS_PARALELAS, resultado, resultadoSeRespondido, sessaoCobre } from '../src/onr/pnb.js';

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

/**
 * 2026-10-08, pedido 19 (Banco do Brasil, SP): o ONR já tinha respondido (`Respondido` em 578 ms
 * pela sonda), mas cada página de 100 linhas levava mais que os 12 s do `fetch` comum e o download
 * estourava em TIMEOUT a cada minuto. As páginas do resultado têm prazo próprio.
 */
test('as páginas do resultado usam o prazo próprio, maior que o das chamadas comuns', async () => {
  const limites = [];
  const page = {
    evaluate: async (_fn, args) => {
      limites.push(args.limiteMs);
      const pagina = JSON.parse(JSON.stringify(args.corpo)).pagina;
      return { status: 200, json: { result: { total_paginas: 3, status_pesquisa: 'Respondido', itens: [{ matricula: String(pagina) }] } }, texto: null };
    },
  };

  await resultado(page, sessao, 'slug');

  assert.equal(limites.length, 3);
  assert.ok(limites.every((l) => l === LIMITE_PAGINA_RESULTADO_MS), `limites usados: ${limites}`);
  assert.ok(LIMITE_PAGINA_RESULTADO_MS > 12_000);
});

test('resultado ainda em processamento devolve só o status, sem baixar as páginas', async () => {
  const pedidas = [];
  const page = {
    evaluate: async (_fn, args) => {
      const corpo = JSON.parse(JSON.stringify(args.corpo));
      pedidas.push(corpo.total_itens_pagina);
      return { status: 200, json: { result: { total_paginas: 50, status_pesquisa: 'Processando', itens: [] } }, texto: null };
    },
  };

  const r = await resultadoSeRespondido(page, sessao, 'slug');

  assert.equal(r.status, 'Processando');
  assert.equal(r.resultado, null);
  assert.deepEqual(pedidas, [1], 'só a sonda de 1 item deveria ter ido à origem');
});

test('resultado respondido é baixado inteiro depois da sonda', async () => {
  const page = {
    evaluate: async (_fn, args) => {
      const corpo = JSON.parse(JSON.stringify(args.corpo));
      return { status: 200, json: { result: { total_paginas: 2, status_pesquisa: 'Respondido', itens: corpo.total_itens_pagina === 1 ? [] : [{ matricula: String(corpo.pagina) }] } }, texto: null };
    },
  };

  const r = await resultadoSeRespondido(page, sessao, 'slug');

  assert.equal(r.status, 'Respondido');
  assert.deepEqual(r.resultado.itens.map((i) => i.matricula), ['1', '2']);
});

/**
 * Pedido 19 (Banco do Brasil, SP, 2026-10-08): o gateway do PNB desiste da página aos 30 s e devolve
 * `400 "TimeoutError: Timeout awaiting 'request' for 30000ms"`. A sonda de 1 linha sai em 0,6 s — o
 * custo cresce com o tamanho da página. Resultado enorme baixa em páginas menores.
 */
test('gateway do PNB estourando com página grande: cai para páginas menores e baixa tudo', async () => {
  const totalItens = 60;
  const tamanhos = [];
  const page = {
    evaluate: async (_fn, args) => {
      const { pagina, total_itens_pagina: tamanho } = JSON.parse(JSON.stringify(args.corpo));
      tamanhos.push(tamanho);
      if (tamanho > 25) {
        return { status: 400, json: null, texto: "TimeoutError: Timeout awaiting 'request' for 30000ms : http://prd-gateway-api-router-service:1881/v1/pnb" };
      }
      const inicio = (pagina - 1) * tamanho;
      const itens = Array.from({ length: Math.max(0, Math.min(tamanho, totalItens - inicio)) }, (_, i) => ({ matricula: String(inicio + i) }));
      return { status: 200, json: { result: { total_paginas: Math.ceil(totalItens / tamanho), total_itens: totalItens, status_pesquisa: 'Respondido', itens } }, texto: null };
    },
  };

  const r = await resultado(page, sessao, 'slug');

  assert.equal(r.itens.length, totalItens);
  assert.deepEqual(r.itens.map((i) => i.matricula), Array.from({ length: totalItens }, (_, i) => String(i)));
  assert.equal(r.itens_por_pagina, 25);
  assert.ok(tamanhos.includes(100) && !tamanhos.includes(10), `tamanhos pedidos: ${[...new Set(tamanhos)]}`);
});

test('400 que não é estouro do gateway sobe na hora, sem encolher página', async () => {
  const page = {
    evaluate: async () => ({ status: 400, json: { msg: 'slug inválido' }, texto: null }),
  };

  await assert.rejects(() => resultado(page, sessao, 'slug'), /devolveu 400/);
});
