import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

import { URL_LISTAGEM_EP, lerListagemEP, listarEP } from '../src/onr/ridigital/ep-pedido.js';

const vazia = readFileSync(new URL('./fixtures/ridigital-ep-listagem-vazia.html', import.meta.url), 'utf8');

/** A listagem medida, com uma linha montada nas MESMAS colunas (linha real ainda não vista). */
const comLinha = (celulas) => vazia.replace('</tr>\n\t\t\t</tbody>', `</tr>\n<tr>${celulas.map((c) => `<td>${c}</td>`).join('')}</tr>\n\t\t\t</tbody>`);

test('listagem do e-Protocolo: a página medida sem títulos não inventa linha', () => {
  assert.deepEqual(lerListagemEP(vazia), []);
  assert.equal(URL_LISTAGEM_EP, 'https://ridigital.org.br/eProtocolo/listagem_contratos.aspx?convenio=0&xml=0');
});

test('listagem do e-Protocolo: lê pelas colunas do cabeçalho e só diz se há pagamento, nota ou mensagem', () => {
  const html = comLinha(['<a href="#"><img src="lupa.gif"></a>', 'SC0012345', '06/12/2026', 'Nota de Exigência', '10/12/2026',
    '<input type="image" src="boleto.gif">', '<a href="javascript:abrirNota()"><img src="nota.gif"></a>', '&nbsp;']);
  assert.deepEqual(lerListagemEP(html), [{
    protocolo: 'SC0012345', data_pedido: '06/12/2026', status: 'Nota de Exigência', data_status: '10/12/2026',
    pagamentos: true, nota_exigencia: true, mensagem: false,
  }]);
  // Linha com colunas a menos ou protocolo fora do formato é ignorada, nunca adivinhada.
  assert.deepEqual(lerListagemEP(comLinha(['', 'SC0012345', '06/12/2026', 'Prenotado'])), []);
  assert.deepEqual(lerListagemEP(comLinha(['', 'protocolo?', '06/12/2026', 'Prenotado', '', '', '', ''])), []);
});

function paginaEP({ html = vazia, urlFinal = URL_LISTAGEM_EP } = {}) {
  const chamadas = { goto: [], campos: null, click: [] };
  let url = 'about:blank';
  return {
    chamadas,
    on: () => {},
    off: () => {},
    goto: async (u) => { chamadas.goto.push(u); url = urlFinal; },
    url: () => url,
    evaluate: async (_fn, arg) => { chamadas.campos = arg; },
    click: async (sel) => { chamadas.click.push(sel); },
    waitForNavigation: async () => null,
    content: async () => html,
  };
}

test('listarEP: filtra pelo protocolo desde 2022 e devolve as linhas; sem protocolo, a lista padrão', async () => {
  const p = paginaEP({ html: comLinha(['', 'SC0012345', '06/12/2026', 'Prenotado', '06/12/2026', '', '', '']) });
  const r = await listarEP(p, { protocolo: 'sc0012345' });
  assert.equal(r.estado, 'SUCESSO');
  assert.equal(r.pedidos[0].status, 'Prenotado');
  assert.deepEqual(p.chamadas.goto, [URL_LISTAGEM_EP]);
  assert.deepEqual(p.chamadas.campos, { numero: 'SC0012345', de: '01/01/2022' });
  assert.deepEqual(p.chamadas.click, ['#btnFiltrar']);

  const q = paginaEP();
  assert.deepEqual(await listarEP(q), { estado: 'SUCESSO', pedidos: [] });
  assert.deepEqual(q.chamadas.click, []);
});

test('listarEP: protocolo inválido não navega; login ou Acesso Conveniado é sessão caída; tela estranha é falha de layout', async () => {
  const p = paginaEP();
  assert.deepEqual(await listarEP(p, { protocolo: 'abc' }), { estado: 'PEDIDO_INVALIDO' });
  assert.deepEqual(p.chamadas.goto, []);

  await assert.rejects(listarEP(paginaEP({ urlFinal: 'https://ridigital.org.br/Convenios/DefaultConvenio.aspx' })), /sessão|Conveniado/i);
  await assert.rejects(listarEP(paginaEP({ html: '<html><body>Outra coisa</body></html>' })), /listagem do e-Protocolo/);
});
