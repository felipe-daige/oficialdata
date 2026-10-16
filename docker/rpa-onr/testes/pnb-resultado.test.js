import assert from 'node:assert/strict';
import test from 'node:test';

import { mkdtemp, utimes } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

import { LIMITE_PAGINA_RESULTADO_MS, PAGINAS_PARALELAS, cacheEmDisco, leiturasOficiais, resultado, resultadoSeRespondido, sessaoCobre } from '../src/onr/pnb.js';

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

test('estatísticas e recibo começam juntos e preservam os campos mesmo chegando fora de ordem', async () => {
  const pendentes = new Map();
  const page = { evaluate: (_fn, args) => new Promise((resolve) => pendentes.set(args.caminho, resolve)) };
  const prefixo = '/v1/pnb/pesquisa_previa/pesquisa/slug';
  const leitura = leiturasOficiais(page, sessao, 'slug');

  assert.equal(pendentes.size, 2, 'as duas leituras devem começar antes de qualquer resposta');
  pendentes.get(`${prefixo}/pagamento/recibo`)({ status: 200, json: { result: { valor: 7.62 } } });
  pendentes.get(`${prefixo}/estatisticas`)({ status: 200, json: { result: { total: 330 } } });

  assert.deepEqual(await leitura, { estatisticas: { total: 330 }, recibo: { valor: 7.62 } });
});

test('falha de uma leitura aguarda a outra terminar antes de liberar a página', async () => {
  const pendentes = new Map();
  const page = { evaluate: (_fn, args) => new Promise((resolve) => pendentes.set(args.caminho, resolve)) };
  const prefixo = '/v1/pnb/pesquisa_previa/pesquisa/slug';
  let terminou = false;
  const leitura = leiturasOficiais(page, sessao, 'slug').finally(() => { terminou = true; });
  const rejeicao = assert.rejects(leitura, /devolveu 500/);

  pendentes.get(`${prefixo}/estatisticas`)({ status: 500, json: { message: 'falha' } });
  await new Promise((resolve) => setImmediate(resolve));
  assert.equal(terminou, false, 'a página precisa continuar aberta para o recibo em voo');
  pendentes.get(`${prefixo}/pagamento/recibo`)({ status: 200, json: { result: { valor: 7.62 } } });
  await rejeicao;
});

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

/**
 * Página falsa com linhas PESADAS: a página estoura o gateway quando cobre uma linha pesada e é maior
 * que o teto daquela linha. Responde paginando de verdade (`inicio = (pagina − 1) × tamanho`).
 */
const paginaComLinhasPesadas = ({ totalItens, pesadas }) => {
  const pedidas = [];
  const page = {
    evaluate: async (_fn, args) => {
      const { pagina, total_itens_pagina: tamanho } = JSON.parse(JSON.stringify(args.corpo));
      pedidas.push({ pagina, tamanho });
      const inicio = (pagina - 1) * tamanho;
      const fim = Math.min(inicio + tamanho, totalItens);
      const estoura = Object.entries(pesadas).some(([linha, teto]) => Number(linha) >= inicio && Number(linha) < fim && tamanho > teto);
      if (estoura) {
        return { status: 400, json: null, texto: "TimeoutError: Timeout awaiting 'request' for 30000ms : http://prd-gateway-api-router-service:1881/v1/pnb" };
      }
      const itens = Array.from({ length: Math.max(0, fim - inicio) }, (_, i) => ({ matricula: String(inicio + i) }));
      return { status: 200, json: { result: { total_paginas: Math.ceil(totalItens / tamanho), total_itens: totalItens, status_pesquisa: 'Respondido', itens } }, texto: null };
    },
  };
  return { page, pedidas };
};

const todasAsLinhas = (n) => Array.from({ length: n }, (_, i) => String(i));

/**
 * Pedido 19 (Banco do Brasil, SP), 2ª medição em 2026-10-08: a página 1 de 100 linhas passava, as
 * páginas do meio estouravam o gateway e ganhavam nova chance no MESMO tamanho — 30 s jogados fora
 * e o download inteiro caía em `400`. O encolhimento só valia para a página 1.
 */
test('página do MEIO pesada: só aquele trecho é refeito em páginas menores, sem repetir o tamanho que estourou', async () => {
  const { page, pedidas } = paginaComLinhasPesadas({ totalItens: 500, pesadas: { 250: 25 } });

  const r = await resultado(page, sessao, 'slug');

  assert.deepEqual(r.itens.map((i) => i.matricula), todasAsLinhas(500));
  assert.equal(pedidas.filter((p) => p.pagina === 3 && p.tamanho === 100).length, 1, 'a página 3 de 100 só pode ser tentada uma vez');
  assert.ok(pedidas.some((p) => p.tamanho === 25), 'o trecho pesado deveria ter descido para 25');
});

test('linha que nem em 25 nem em 5 cabe desce até página de 1 linha e o download fecha inteiro', async () => {
  const { page, pedidas } = paginaComLinhasPesadas({ totalItens: 230, pesadas: { 152: 1 } });

  const r = await resultado(page, sessao, 'slug');

  assert.deepEqual(r.itens.map((i) => i.matricula), todasAsLinhas(230));
  assert.ok(pedidas.some((p) => p.tamanho === 1 && p.pagina === 153), 'a linha 152 deveria sair sozinha numa página de 1');
  assert.ok(pedidas.filter((p) => p.tamanho === 1).length <= 5, 'só o bloco de 5 da linha pesada vira páginas de 1');
});

test('página pesada no meio não pede página além do fim do resultado', async () => {
  const { page, pedidas } = paginaComLinhasPesadas({ totalItens: 210, pesadas: { 205: 5 } });

  const r = await resultado(page, sessao, 'slug');

  assert.deepEqual(r.itens.map((i) => i.matricula), todasAsLinhas(210));
  assert.ok(pedidas.every((p) => (p.pagina - 1) * p.tamanho < 210), `pediu além do fim: ${JSON.stringify(pedidas)}`);
});

/**
 * Pedido 19 (BB/SP), 3ª medição em 2026-10-08: uma linha perto da 700 estoura os 30 s do gateway
 * SOZINHA, numa página de 1. Derrubar o download inteiro por ela jogava fora milhares de linhas lidas,
 * estornava o cliente e perdia o emolumento. A linha volta para o fim da fila (o ONR pode terminar de
 * montá-la nesse meio-tempo) e, se ainda assim não vier, o resultado sai com ela declarada como não
 * lida — `total_itens` da origem maior que as linhas entregues, que o Laravel mostra como LEITURA
 * INCOMPLETA.
 */
test('linha que estoura até sozinha não derruba o download: sai declarada como não lida', async () => {
  const { page } = paginaComLinhasPesadas({ totalItens: 120, pesadas: { 7: 0 } });

  const r = await resultado(page, sessao, 'slug');

  assert.deepEqual(r.itens.map((i) => i.matricula), todasAsLinhas(120).filter((l) => l !== '7'));
  assert.equal(r.total_itens, 120, 'o total é o da ORIGEM, para a leitura parcial ser detectada');
  assert.deepEqual(r.linhas_nao_lidas, [7]);
});

test('a linha que estourou é tentada de novo só no FIM, depois do resto do resultado', async () => {
  const ordem = [];
  let falhasDa7 = 0;
  const page = {
    evaluate: async (_fn, args) => {
      const { pagina, total_itens_pagina: tamanho } = JSON.parse(JSON.stringify(args.corpo));
      const inicio = (pagina - 1) * tamanho;
      const fim = Math.min(inicio + tamanho, 120);
      ordem.push(`${inicio}:${tamanho}`);
      if (inicio <= 7 && 7 < fim && (tamanho > 1 || falhasDa7++ === 0)) {
        return { status: 400, json: null, texto: "TimeoutError: Timeout awaiting 'request' for 30000ms" };
      }
      const itens = Array.from({ length: Math.max(0, fim - inicio) }, (_, i) => ({ matricula: String(inicio + i) }));
      return { status: 200, json: { result: { total_paginas: Math.ceil(120 / tamanho), total_itens: 120, status_pesquisa: 'Respondido', itens } }, texto: null };
    },
  };

  const r = await resultado(page, sessao, 'slug');

  assert.deepEqual(r.itens.map((i) => i.matricula), todasAsLinhas(120), 'na segunda chance, no fim, a linha veio');
  assert.deepEqual(r.linhas_nao_lidas, []);
  assert.equal(ordem.at(-1), '7:1', `a segunda chance da linha 7 deveria ser o último pedido: ${ordem}`);
});

test('muitas linhas que não vêm nem sozinhas: o erro sobe, nada é entregue pela metade', async () => {
  const pesadas = Object.fromEntries([3, 9, 14, 22, 31, 40].map((l) => [l, 0]));
  const { page } = paginaComLinhasPesadas({ totalItens: 120, pesadas });

  await assert.rejects(() => resultado(page, sessao, 'slug'), /devolveu 400/);
});

test('origem sem `total_itens` e página 1 dividida: o tamanho sai de `total_paginas`, sem laço infinito', async () => {
  const totalItens = 60;
  const page = {
    evaluate: async (_fn, args) => {
      const { pagina, total_itens_pagina: tamanho } = JSON.parse(JSON.stringify(args.corpo));
      if (tamanho > 25) {
        return { status: 400, json: null, texto: "TimeoutError: Timeout awaiting 'request' for 30000ms" };
      }
      const inicio = (pagina - 1) * tamanho;
      const itens = Array.from({ length: Math.max(0, Math.min(tamanho, totalItens - inicio)) }, (_, i) => ({ matricula: String(inicio + i) }));
      return { status: 200, json: { result: { total_paginas: Math.ceil(totalItens / tamanho), status_pesquisa: 'Respondido', itens } }, texto: null };
    },
  };

  const r = await resultado(page, sessao, 'slug');

  assert.deepEqual(r.itens.map((i) => i.matricula), todasAsLinhas(totalItens));
});

/**
 * Pedido 19 (BB/SP), 2026-10-08: mais de 2.800 linhas e mais de 9 min de download. O Laravel desiste
 * aos 9 min, o robô termina sozinho — e o que ele baixou se perdia. A próxima busca (30 min depois)
 * recomeçava do zero e estourava de novo. O que foi baixado fica em disco, por pedido.
 */
const cacheEmMemoria = () => {
  const box = { estado: null, gravacoes: 0 };
  return {
    box,
    ler: async () => (box.estado === null ? null : JSON.parse(JSON.stringify(box.estado))),
    gravar: async (estado) => {
      box.estado = JSON.parse(JSON.stringify(estado));
      box.gravacoes += 1;
    },
  };
};

test('resultado completo fica no cache: a segunda chamada não vai à origem', async () => {
  const { page, pedidas } = paginaComLinhasPesadas({ totalItens: 250, pesadas: {} });
  const cache = cacheEmMemoria();

  const primeiro = await resultado(page, sessao, 'slug', { cache });
  const antes = pedidas.length;
  const segundo = await resultado(page, sessao, 'slug', { cache });

  assert.equal(pedidas.length, antes, 'a segunda chamada não podia pedir nada à origem');
  assert.deepEqual(segundo.itens, primeiro.itens);
});

test('download que caiu no meio retoma de onde parou, sem pedir de novo nem duplicar linha', async () => {
  const cache = cacheEmMemoria();
  const pesadas = Object.fromEntries([203, 209, 214, 222, 231, 240].map((l) => [l, 0]));
  const caiu = paginaComLinhasPesadas({ totalItens: 300, pesadas });
  await assert.rejects(() => resultado(caiu.page, sessao, 'slug', { cache }), /devolveu 400/);

  const { page, pedidas } = paginaComLinhasPesadas({ totalItens: 300, pesadas: {} });
  const r = await resultado(page, sessao, 'slug', { cache });

  assert.deepEqual(r.itens.map((i) => i.matricula), todasAsLinhas(300));
  const linhasPedidas = pedidas.flatMap((p) => Array.from({ length: p.tamanho }, (_, i) => (p.pagina - 1) * p.tamanho + i));
  assert.ok(linhasPedidas.every((l) => l >= 200 && l < 300), `retomada pediu linha já baixada: ${JSON.stringify(pedidas)}`);
});

test('resultado parcial não vira definitivo: a próxima chamada só tenta as linhas que faltaram', async () => {
  const cache = cacheEmMemoria();
  const parcial = await resultado(paginaComLinhasPesadas({ totalItens: 120, pesadas: { 7: 0 } }).page, sessao, 'slug', { cache });
  assert.deepEqual(parcial.linhas_nao_lidas, [7]);

  const { page, pedidas } = paginaComLinhasPesadas({ totalItens: 120, pesadas: {} });
  const r = await resultado(page, sessao, 'slug', { cache });

  assert.deepEqual(r.itens.map((i) => i.matricula), todasAsLinhas(120));
  assert.deepEqual(r.linhas_nao_lidas, []);
  assert.deepEqual(pedidas, [{ pagina: 8, tamanho: 1 }], `só a linha 7 deveria ir à origem: ${JSON.stringify(pedidas)}`);
});

test('cache em disco: grava, relê, ignora vencido e não aceita slug com caminho', async () => {
  const dir = await mkdtemp(join(tmpdir(), 'onr-cache-'));
  const cache = cacheEmDisco('a7369091-e360', dir);

  assert.equal(await cache.ler(), null);
  await cache.gravar({ final: { itens: [{ matricula: '1' }] } });
  assert.deepEqual((await cache.ler()).final.itens, [{ matricula: '1' }]);

  const velho = (Date.now() - 8 * 24 * 3600 * 1000) / 1000;
  await utimes(join(dir, 'a7369091-e360.json'), velho, velho);
  assert.equal(await cache.ler(), null, 'cache de mais de 7 dias não vale');

  assert.equal(cacheEmDisco('../../etc/passwd', dir).arquivo, join(dir, 'etcpasswd.json'));
  assert.equal(cacheEmDisco('', dir), null);
});

/**
 * Pedido 19 (BB/SP), 4ª medição em 2026-10-08: 200.631 linhas. Em 44 min o robô leu 11.087 — o
 * resultado inteiro levaria ~13 h, com a fila da conta presa o tempo todo (nenhuma outra Pesquisa
 * Prévia andava). Cada chamada tem prazo: esgotado, devolve o que leu com o total da origem e solta
 * a fila; o progresso fica no cache para a chamada seguinte continuar.
 */
test('prazo da chamada esgotado: devolve o que leu, com o total da origem, sem segurar a fila', async () => {
  const { page, medida } = paginaFalsa({ totalPaginas: 200, itensPorPagina: 100, atrasoMs: 15 });
  const cache = cacheEmMemoria();
  const inicio = Date.now();

  const r = await resultado(page, sessao, 'slug', { cache, prazoMs: 120 });

  assert.ok(Date.now() - inicio < 1_000, `segurou a fila por ${Date.now() - inicio} ms`);
  assert.equal(r.incompleto, true);
  assert.equal(r.total_itens, 20_000, 'o total é o da origem');
  assert.ok(r.itens.length > 0 && r.itens.length < 20_000, `leu ${r.itens.length}`);
  assert.ok(medida.pedidas.length < 200);
  assert.equal(cache.box.estado.final, undefined, 'parcial por prazo não pode virar definitivo');

  const segunda = await resultado(page, sessao, 'slug', { cache, prazoMs: 60_000 });
  assert.equal(segunda.incompleto, false);
  assert.equal(segunda.itens.length, 20_000);
  assert.equal(new Set(medida.pedidas).size, 200, 'a segunda chamada continuou de onde parou');
});
