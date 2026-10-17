import assert from 'node:assert/strict';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import { lerListaCertidaoCompleta, protocolosDoDia } from '../src/onr/ridigital/certidao-dia.js';

const url = 'https://ridigital.org.br/CertidaoDigital/lstPedidos.aspx';
const filtros = { txtNumero: '', txtProtocoloS: '', txtProtocoloNS: '', dpdMensagens: '0', dpdStatus: '0', ddlTipoCE: 'Todos', ddlStatus: 'Todos' };
const linha = valores => ({ cells: valores.map(textContent => ({ textContent })) });
function documento({ pagina = 1, paginas = 2, itens = 2, filtro = '', linhaVazia = false } = {}) {
  const elementos = Object.fromEntries(Object.entries(filtros).map(([nome, valor]) => {
    const select = /^(dpd|ddl)/.test(nome);
    const atual = nome === 'txtNumero' ? filtro : valor;
    const option = { getAttribute: () => valor };
    return [nome, { tagName: select ? 'SELECT' : 'INPUT', getAttribute: a => a === 'name' ? nome : a === 'value' ? atual : 'text',
      hasAttribute: () => false, querySelector: () => option, querySelectorAll: () => [option] }];
  }));
  Object.assign(elementos, {
    btnFiltrar: { getAttribute: () => ' Filtrar ' },
    lbtnNextPage: { hasAttribute: () => false },
    lblCurrentPage: { textContent: String(pagina) }, lblTotalPages: { textContent: String(paginas) }, lblTotalRegistros: { textContent: `${itens} Itens` },
    Grid: { rows: [linha(['Protocolo', 'Número Registral', 'Data']), ...(linhaVazia ? [] : [linha([`P2610170000${pagina}D`, `20261017-0000-062661-0`, '17/10/2026'])])] },
  });
  const form = { getAttribute: () => './lstPedidos.aspx', querySelectorAll: () => Object.keys(filtros).map(k => elementos[k]) };
  return { getElementById: k => elementos[k] ?? null, querySelector: s => s === '#Form1' ? form : null };
}

async function executar(docs) {
  const chamadas = []; let index = 0;
  const context = { URL, URLSearchParams, AbortSignal, Date,
    DOMParser: class { parseFromString(s) { return docs[Number(s)]; } },
    fetch: async (u, opts) => {
      chamadas.push({ url: u, body: opts.body?.toString() ?? '', method: opts.method ?? 'GET' });
      assert.ok(u === url || u === `${url}/InvalidateMyLastListCache`, 'somente URLs de leitura');
      const i = index++;
      return { ok: true, url: u, text: async () => String(i) };
    },
  };
  const fn = runInNewContext(`(${lerListaCertidaoCompleta.toString()})`, context);
  return { lista: await fn({ url }), chamadas };
}

test('lista limpa filtros persistidos, invalida cache e percorre todas as páginas antes de concluir', async () => {
  const { lista, chamadas } = await executar([documento({ filtro: 'P26100111111D' }), {}, documento(), documento({ pagina: 2 })]);
  assert.deepEqual(Array.from(protocolosDoDia(lista, { cns: '062661', dia: '20261017' })), ['P26101700001D', 'P26101700002D']);
  assert.equal(chamadas.length, 4);
  const filtro = new URLSearchParams(chamadas[2].body);
  for (const [k, v] of Object.entries(filtros)) assert.equal(filtro.get(k), v);
  assert.equal(filtro.get('btnFiltrar'), ' Filtrar ');
  assert.equal(new URLSearchParams(chamadas[3].body).get('lbtnNextPage.x'), '1');
});

test('filtro não aplicado, página repetida, mudança da lista e linha omitida falham alto', async () => {
  for (const depois of [documento({ filtro: 'P26100111111D' }), documento(), documento({ pagina: 2, itens: 3 }), documento({ pagina: 2, linhaVazia: true })]) {
    await assert.rejects(() => executar([documento(), {}, documento(), depois]), /LAYOUT_DESCONHECIDO/);
  }
});
