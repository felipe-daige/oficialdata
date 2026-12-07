import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

import { URL_LISTAGEM_CE, lerListagemCE, listarCE } from '../src/onr/ridigital/ce-listagem.js';

const vazia = readFileSync(new URL('./fixtures/ridigital-ce-listagem-vazia.html', import.meta.url), 'utf8');

/** A listagem medida, com uma linha montada nas MESMAS colunas (linha real ainda não vista). */
const comLinha = (celulas) => vazia.replace('</tr>\n\t</tbody>', `</tr>\n<tr>${celulas.map((c) => `<td>${c}</td>`).join('')}</tr>\n\t</tbody>`);

test('listagem da qualificada: a página medida sem pedidos não inventa linha', () => {
  assert.deepEqual(lerListagemCE(vazia), []);
  assert.equal(URL_LISTAGEM_CE, 'https://ridigital.org.br/CE/ListagemPesquisasCE.aspx');
});

test('listagem da qualificada: lê pelas colunas do cabeçalho e diz se há resposta para abrir', () => {
  const html = comLinha(['<a href="javascript:verResposta(1)"><img src="lupa.gif"></a>', '123456', '07/12/2026', '19.131.243/0001-97',
    'EMPRESA EXEMPLO LTDA', 'Com Respostas', 'R$ 84,30', '', '']);
  assert.deepEqual(lerListagemCE(html), [{
    protocolo: '123456', data: '07/12/2026', status: 'Com Respostas', valor_total: 84.3, resposta: true,
  }]);
  // Sem ação na primeira coluna, nada para abrir; linha de colunas a menos ou protocolo fora do formato é ignorada.
  assert.equal(lerListagemCE(comLinha(['', '123456', '07/12/2026', '', '', 'Processando', 'R$ 84,30', '', '']))[0].resposta, false);
  assert.deepEqual(lerListagemCE(comLinha(['', '123456', '07/12/2026', 'Processando'])), []);
  assert.deepEqual(lerListagemCE(comLinha(['', 'protocolo?', '07/12/2026', '', '', 'Processando', '', '', ''])), []);
});

function paginaCE({ html = vazia, urlFinal = URL_LISTAGEM_CE } = {}) {
  const chamadas = { goto: [], campo: null, click: [] };
  let url = 'about:blank';
  return {
    chamadas,
    on: () => {},
    off: () => {},
    goto: async (u) => { chamadas.goto.push(u); url = urlFinal; },
    url: () => url,
    evaluate: async (_fn, arg) => { chamadas.campo = arg; },
    click: async (sel) => { chamadas.click.push(sel); },
    waitForNavigation: async () => null,
    content: async () => html,
  };
}

test('listarCE: filtra pelo protocolo e devolve as linhas; sem protocolo, a lista padrão', async () => {
  const p = paginaCE({ html: comLinha(['', '123456', '07/12/2026', '', '', 'Processando', 'R$ 84,30', '', '']) });
  const r = await listarCE(p, { protocolo: '123456' });
  assert.equal(r.estado, 'SUCESSO');
  assert.equal(r.pedidos[0].status, 'Processando');
  assert.deepEqual(p.chamadas.goto, [URL_LISTAGEM_CE]);
  assert.equal(p.chamadas.campo, '123456');
  assert.deepEqual(p.chamadas.click, ['#btnFiltrar2']);

  const q = paginaCE();
  assert.deepEqual(await listarCE(q), { estado: 'SUCESSO', pedidos: [] });
  assert.deepEqual(q.chamadas.click, []);
});

test('listarCE: protocolo inválido não navega; login é sessão caída; tela estranha é falha de layout', async () => {
  const p = paginaCE();
  assert.deepEqual(await listarCE(p, { protocolo: 'abc' }), { estado: 'PEDIDO_INVALIDO' });
  assert.deepEqual(p.chamadas.goto, []);

  await assert.rejects(listarCE(paginaCE({ urlFinal: 'https://ridigital.org.br/Acesso.aspx' })), /sess|login/i);
  await assert.rejects(listarCE(paginaCE({ html: '<html><body>Outra coisa</body></html>' })), /listagem da pesquisa qualificada/);
});
